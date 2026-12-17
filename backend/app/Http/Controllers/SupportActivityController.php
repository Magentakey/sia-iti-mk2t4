<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\SupportActivity;
use App\Models\User;
use App\Support\AcademicRelations;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\EvidenceFile;
use App\Support\Listing;
use App\Support\Notifier;
use App\Support\ProgramScope;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Kegiatan pendukung (KKN, KP, PKL, PKM). Mahasiswa mengajukan; Staf Prodi (prodi mahasiswa) atau Staf Akademik
 * memutuskan dan menunjuk Dosen pembimbing. Dosen pembimbing hanya membaca kegiatan bimbingannya.
 * Alur: diajukan -> disetujui | ditolak; disetujui -> selesai. Satu kegiatan berjalan per jenis (indeks unik parsial).
 */
class SupportActivityController extends Controller
{
    public function mine(Request $request): JsonResponse
    {
        $rows = SupportActivity::where('student_id', $request->user()->id)->orderByDesc('created_at')->orderByDesc('id')->get();

        return ApiResponse::success($rows->map(fn ($a) => self::item($a))->all());
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'type' => ['required', Rule::in(['kkn', 'kp', 'pkl', 'pkm'])],
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'institution' => ['required', 'string', 'min:2', 'max:150'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);

        $a = DB::transaction(function () use ($request, $input) {
            User::whereKey($request->user()->id)->lockForUpdate()->first();   // serialkan pengajuan satu mahasiswa
            if (SupportActivity::where('student_id', $request->user()->id)->where('type', $input['type'])->whereIn('status', ['diajukan', 'disetujui'])->exists()) {
                throw new HttpResponseException(ApiResponse::error('Masih ada kegiatan '.strtoupper($input['type']).' yang berjalan atau menunggu keputusan.', 409, 'already_open'));
            }
            $a = SupportActivity::create($input + ['student_id' => $request->user()->id, 'status' => 'diajukan']);
            Audit::record('support.create', actor: $request->user(), request: $request, objectType: 'support_activity', objectId: $a->id, new: ['type' => $a->type]);

            return $a;
        });

        return ApiResponse::success(self::item($a), 'Pengajuan dikirim.', 201);
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $a = SupportActivity::where('student_id', $request->user()->id)->findOrFail($id);
        if ($a->status !== 'diajukan') {
            return ApiResponse::error('Hanya pengajuan yang menunggu keputusan yang bisa dibatalkan.', 409, 'invalid_state');
        }
        DB::transaction(function () use ($a) {
            $a->delete();
            EvidenceFile::forget($a->file_path);
        });
        Audit::record('support.cancel', actor: $request->user(), request: $request, objectType: 'support_activity', objectId: $id);

        return ApiResponse::success(null, 'Pengajuan dibatalkan.');
    }

    /** Staf: semua (Staf Prodi hanya prodinya). Dosen: hanya yang dibimbingnya. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + ['status' => ['sometimes', Rule::in(['diajukan', 'disetujui', 'selesai', 'ditolak'])], 'type' => ['sometimes', Rule::in(['kkn', 'kp', 'pkl', 'pkm'])]]);
        $user = $request->user();
        $query = SupportActivity::query()->with(['student:id,name,identity_number', 'supervisor:id,name'])
            ->when($user->role === Role::Dosen, fn ($q) => $q->where('supervisor_id', $user->id))
            ->when($user->role === Role::StafProdi, fn ($q) => $user->study_program_id === null ? $q->whereRaw('1 = 0') : $q->whereIn('student_id', User::query()->select('id')->where('study_program_id', $user->study_program_id)))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('type'), fn ($q, $t) => $q->where('type', $t))
            ->when($request->query('q'), fn ($q, $t) => $q->whereIn('student_id', Listing::search(User::query()->select('id'), ['name', 'identity_number'], $t)));
        $page = $query->orderByRaw("CASE status WHEN 'diajukan' THEN 0 ELSE 1 END")->orderByDesc('created_at')->orderByDesc('id')->paginate(Listing::perPage($request));

        return Listing::respond($page, fn ($a) => self::item($a, true));
    }

    public function decision(Request $request, string $id): JsonResponse
    {
        $input = $request->validate([
            'decision' => ['required', Rule::in(['setuju', 'tolak'])],
            'supervisor_id' => ['nullable', 'ulid'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        if ($input['decision'] === 'tolak' && trim((string) ($input['note'] ?? '')) === '') {
            throw ValidationException::withMessages(['note' => 'Alasan penolakan wajib diisi.']);
        }
        if ($input['decision'] === 'setuju') {
            AcademicRelations::assertLecturer(isset($input['supervisor_id']) ? User::find($input['supervisor_id']) : null, 'supervisor_id');
        }

        $a = DB::transaction(function () use ($request, $id, $input) {
            $a = SupportActivity::whereKey($id)->lockForUpdate()->firstOrFail();
            ProgramScope::hideUnlessManageable($request->user(), User::whereKey($a->student_id)->value('study_program_id'));
            if ($a->status !== 'diajukan') {
                throw new HttpResponseException(ApiResponse::error("Kegiatan berstatus {$a->status}, tidak menunggu keputusan.", 409, 'invalid_state'));
            }
            $ok = $input['decision'] === 'setuju';
            $a->update(['status' => $ok ? 'disetujui' : 'ditolak', 'supervisor_id' => $ok ? $input['supervisor_id'] : null, 'note' => $input['note'] ?? null, 'decided_by' => $request->user()->id, 'decided_at' => now()]);
            Audit::record('support.decision', actor: $request->user(), request: $request, objectType: 'support_activity', objectId: $a->id, old: ['status' => 'diajukan'], new: ['status' => $a->status, 'supervisor_id' => $a->supervisor_id], reason: $input['note'] ?? null);

            return $a;
        });

        $label = strtoupper($a->type);
        Notifier::safely(fn () => Notifier::send($a->student_id, 'kegiatan', "Pengajuan $label diputuskan", $a->status === 'disetujui' ? "Pengajuan $label \"{$a->title}\" disetujui." : "Pengajuan $label ditolak: {$a->note}", '/kegiatan'));

        return ApiResponse::success(self::item($a->load(['student:id,name,identity_number', 'supervisor:id,name']), true), 'Keputusan tersimpan.');
    }

    /** Batalkan persetujuan yang keliru (hanya status disetujui, belum selesai): kembali ke diajukan atau ditolak. Alasan wajib. */
    public function revoke(Request $request, string $id): JsonResponse
    {
        $input = $request->validate(['action' => ['required', Rule::in(['kembalikan', 'tolak'])], 'note' => ['required', 'string', 'min:3', 'max:500']]);

        $a = DB::transaction(function () use ($request, $id, $input) {
            $a = SupportActivity::whereKey($id)->lockForUpdate()->firstOrFail();
            ProgramScope::hideUnlessManageable($request->user(), User::whereKey($a->student_id)->value('study_program_id'));
            if ($a->status !== 'disetujui') {
                throw new HttpResponseException(ApiResponse::error("Kegiatan berstatus {$a->status}, hanya yang disetujui (belum selesai) yang bisa dibatalkan.", 409, 'invalid_state'));
            }
            $back = $input['action'] === 'kembalikan';
            $old = ['status' => 'disetujui', 'supervisor_id' => $a->supervisor_id];
            $a->update(['status' => $back ? 'diajukan' : 'ditolak', 'supervisor_id' => null, 'note' => $back ? null : $input['note'], 'decided_by' => $back ? null : $request->user()->id, 'decided_at' => $back ? null : now()]);
            Audit::record('support.revoke', actor: $request->user(), request: $request, objectType: 'support_activity', objectId: $a->id, old: $old, new: ['status' => $a->status], reason: $input['note']);

            return $a;
        });

        $label = strtoupper($a->type);
        Notifier::safely(fn () => Notifier::send($a->student_id, 'kegiatan', "Persetujuan $label dibatalkan", "Persetujuan \"{$a->title}\" dibatalkan: {$input['note']}".($a->status === 'diajukan' ? ' Pengajuan akan diputuskan ulang.' : ''), '/kegiatan'));

        return ApiResponse::success(self::item($a->load(['student:id,name,identity_number', 'supervisor:id,name']), true), 'Persetujuan dibatalkan.');
    }

    public function complete(Request $request, string $id): JsonResponse
    {
        $a = DB::transaction(function () use ($request, $id) {
            $a = SupportActivity::whereKey($id)->lockForUpdate()->firstOrFail();
            ProgramScope::hideUnlessManageable($request->user(), User::whereKey($a->student_id)->value('study_program_id'));
            if ($a->status !== 'disetujui') {
                throw new HttpResponseException(ApiResponse::error('Hanya kegiatan yang disetujui yang bisa diselesaikan.', 409, 'invalid_state'));
            }
            if ($a->start_date->isFuture()) {
                throw new HttpResponseException(ApiResponse::error('Kegiatan belum dimulai.', 409, 'not_started'));
            }
            $a->update(['status' => 'selesai']);
            Audit::record('support.complete', actor: $request->user(), request: $request, objectType: 'support_activity', objectId: $a->id, old: ['status' => 'disetujui'], new: ['status' => 'selesai']);

            return $a;
        });
        Notifier::safely(fn () => Notifier::send($a->student_id, 'kegiatan', 'Kegiatan dinyatakan selesai', '"'.$a->title.'" dinyatakan selesai.', '/kegiatan'));

        return ApiResponse::success(self::item($a->load(['student:id,name,identity_number', 'supervisor:id,name']), true), 'Kegiatan diselesaikan.');
    }

    public static function item(SupportActivity $a, bool $staff = false): array
    {
        $row = [
            'id' => $a->id, 'type' => $a->type, 'title' => $a->title, 'institution' => $a->institution,
            'startDate' => $a->start_date?->format('Y-m-d'), 'endDate' => $a->end_date?->format('Y-m-d'),
            'status' => $a->status, 'note' => $a->note, 'file' => EvidenceFile::meta($a), 'supervisorName' => $a->supervisor?->name ?? ($a->supervisor_id ? User::whereKey($a->supervisor_id)->value('name') : null),
        ];

        return $staff ? $row + ['studentId' => $a->student_id, 'studentName' => $a->student?->name, 'studentIdentity' => $a->student?->identity_number] : $row;
    }
}
