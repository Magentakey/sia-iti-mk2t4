<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AdvisorAssignment;
use App\Models\BillingWaiver;
use App\Models\FinalProject;
use App\Models\GraduationRequest;
use App\Models\Invoice;
use App\Models\SkkmRule;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\BillingRules;
use App\Support\InactiveStudentKrs;
use App\Support\Listing;
use App\Support\Notifier;
use App\Support\Sessions;
use App\Support\Transcript;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Yudisium. Syarat dihitung server dari data akademik (bukan kiriman mahasiswa) dan dicek ulang saat Staf Akademik
 * memutuskan. Persetujuan mengubah status akun menjadi nonaktif (tidak bisa login lagi; kelulusan tercatat di pengajuan ini), mengakhiri penugasan Dosen PA
 * dan mencabut sesi.
 */
class GraduationController extends Controller
{
    public function mine(Request $request): JsonResponse
    {
        $user = $request->user();
        $r = GraduationRequest::where('student_id', $user->id)->orderByDesc('created_at')->orderByDesc('id')->first();

        return ApiResponse::success(['requirements' => self::requirements($user), 'request' => $r ? self::item($r) : null]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $r = DB::transaction(function () use ($user, $request) {
            User::whereKey($user->id)->lockForUpdate()->first();
            if (GraduationRequest::where('student_id', $user->id)->whereIn('status', ['diajukan', 'disetujui'])->exists()) {
                throw new HttpResponseException(ApiResponse::error('Pengajuan yudisium sudah ada.', 409, 'already_open'));
            }
            $req = self::requirements($user);
            if (! $req['eligible']) {
                throw new HttpResponseException(ApiResponse::error('Syarat yudisium belum terpenuhi.', 409, 'not_eligible'));
            }
            $r = GraduationRequest::create(['student_id' => $user->id, 'status' => 'diajukan', 'snapshot' => $req]);
            Audit::record('graduation.create', actor: $user, request: $request, objectType: 'graduation_request', objectId: $r->id);

            return $r;
        });
        Notifier::safely(fn () => Notifier::send(User::query()->where('role', Role::StafAkademik->value)->where('status', 'aktif')->pluck('id'), 'yudisium', 'Pengajuan yudisium baru', "{$user->name} mengajukan yudisium.", '/akademik/yudisium'));

        return ApiResponse::success(self::item($r), 'Pengajuan yudisium dikirim.', 201);
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + ['status' => ['sometimes', Rule::in(['diajukan', 'disetujui', 'ditolak'])]]);
        $user = $request->user();
        $query = GraduationRequest::query()
            ->when($user->role === Role::StafProdi, fn ($q) => $user->study_program_id === null ? $q->whereRaw('1 = 0') : $q->whereIn('student_id', User::query()->select('id')->where('study_program_id', $user->study_program_id)))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('q'), fn ($q, $t) => $q->whereIn('student_id', Listing::search(User::query()->select('id'), ['name', 'identity_number'], $t)));
        $page = $query->orderByRaw("CASE status WHEN 'diajukan' THEN 0 ELSE 1 END")->orderByDesc('created_at')->orderByDesc('id')->paginate(Listing::perPage($request));

        return Listing::respond($page, fn ($r) => self::item($r, true));
    }

    public function decision(Request $request, string $id): JsonResponse
    {
        $input = $request->validate(['decision' => ['required', Rule::in(['setuju', 'tolak'])], 'note' => ['nullable', 'string', 'max:500']]);
        if ($input['decision'] === 'tolak' && trim((string) ($input['note'] ?? '')) === '') {
            throw ValidationException::withMessages(['note' => 'Alasan penolakan wajib diisi.']);
        }

        $r = DB::transaction(function () use ($request, $id, $input) {
            $r = GraduationRequest::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($r->status !== 'diajukan') {
                throw new HttpResponseException(ApiResponse::error("Pengajuan berstatus {$r->status}, tidak menunggu keputusan.", 409, 'invalid_state'));
            }
            $student = User::whereKey($r->student_id)->lockForUpdate()->firstOrFail();
            $ok = $input['decision'] === 'setuju';
            if ($ok) {
                $req = self::requirements($student);
                if (! $req['eligible']) {
                    throw new HttpResponseException(ApiResponse::error('Syarat yudisium sudah tidak terpenuhi (data akademik berubah).', 409, 'not_eligible'));
                }
                $r->snapshot = $req;
                $student->forceFill(['status' => 'nonaktif'])->save();
                AdvisorAssignment::where('student_id', $student->id)->whereNull('ended_at')->update(['ended_at' => now()]);
                InactiveStudentKrs::withdrawFor($student, $request->user(), $request);
                Sessions::revokeAll($student);
            }
            $r->update(['status' => $ok ? 'disetujui' : 'ditolak', 'note' => $input['note'] ?? null, 'decided_by' => $request->user()->id, 'decided_at' => now(), 'snapshot' => $r->snapshot]);
            Audit::record('graduation.decision', actor: $request->user(), request: $request, objectType: 'graduation_request', objectId: $r->id, old: ['status' => 'diajukan'], new: ['status' => $r->status], reason: $input['note'] ?? null);

            return $r;
        });
        Notifier::safely(fn () => Notifier::send($r->student_id, 'yudisium', 'Yudisium diputuskan', $r->status === 'disetujui' ? 'Selamat, Anda dinyatakan lulus yudisium.' : "Yudisium ditolak: {$r->note}", '/yudisium'));

        return ApiResponse::success(self::item($r, true), 'Keputusan tersimpan.');
    }

    /** Syarat dan statusnya. `eligible` benar hanya jika semua terpenuhi. */
    public static function requirements(User $student): array
    {
        $t = Transcript::for($student);
        $credits = (int) $t['passedCredits'];
        $gpa = Transcript::gpa($student->id);
        $minCredits = (int) config('graduation.min_credits');
        $minGpa = (float) config('graduation.min_gpa');
        $final = FinalProject::where('student_id', $student->id)->value('status');
        $minPoints = SkkmRule::minFor($student, (int) config('activities.min_points'));
        $points = ActivityController::totalPoints($student->id);

        $unpaid = Invoice::where('student_id', $student->id)->where('status', Invoice::TERBIT)->get()->filter(
            fn ($i) => BillingRules::state($i->total, BillingRules::paid($i->id)) !== 'lunas'
                && ! BillingWaiver::where('student_id', $student->id)->where('period_id', $i->period_id)->exists()
        )->count();

        $checks = [
            ['key' => 'credits', 'label' => "SKS lulus minimal $minCredits", 'value' => $credits, 'ok' => $credits >= $minCredits],
            ['key' => 'gpa', 'label' => 'IPK minimal '.number_format($minGpa, 2), 'value' => $gpa, 'ok' => $gpa !== null && $gpa >= $minGpa],
            ['key' => 'final', 'label' => 'Tugas akhir dinyatakan lulus', 'value' => $final, 'ok' => $final === 'lulus'],
            ['key' => 'points', 'label' => "Poin SKKM minimal $minPoints", 'value' => $points, 'ok' => $points >= $minPoints],
            ['key' => 'billing', 'label' => 'Tidak ada tagihan belum lunas', 'value' => $unpaid, 'ok' => $unpaid === 0],
        ];

        return ['checks' => $checks, 'eligible' => ! in_array(false, array_column($checks, 'ok'), true) && $student->status === 'aktif'];
    }

    public static function item(GraduationRequest $r, bool $staff = false): array
    {
        $row = ['id' => $r->id, 'status' => $r->status, 'note' => $r->note, 'requirements' => $r->snapshot, 'createdAt' => $r->created_at?->toIso8601String(), 'decidedAt' => $r->decided_at?->toIso8601String()];
        if ($staff) {
            $s = User::whereKey($r->student_id)->first(['name', 'identity_number']);
            $row += ['studentId' => $r->student_id, 'studentName' => $s?->name, 'studentIdentity' => $s?->identity_number];
        }

        return $row;
    }
}
