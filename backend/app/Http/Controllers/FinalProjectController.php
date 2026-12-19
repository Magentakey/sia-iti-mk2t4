<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\FinalProject;
use App\Models\FinalProjectNote;
use App\Models\FinalProjectStaff;
use App\Models\SkkmRule;
use App\Models\User;
use App\Support\AcademicRelations;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\EvidenceFile;
use App\Support\GradeScale;
use App\Support\Listing;
use App\Support\Notifier;
use App\Support\ProgramScope;
use App\Support\Transcript;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Tugas akhir. Mahasiswa mengajukan proposal (syarat SKS lulus minimal, config/graduation.php).
 * Staf Prodi menyetujui dan menunjuk pembimbing, lalu menjadwalkan sidang dan menunjuk penguji, dan mencatat hasil.
 * Dosen pembimbing menulis catatan bimbingan; penguji dan pembimbing hanya membaca TA yang ditugaskan padanya.
 * Alur: diajukan -> (ditolak | disetujui) -> sidang_terjadwal -> (lulus | tidak_lulus).
 * Mahasiswa yang tidak lulus sidang dapat dijadwalkan ulang oleh Staf Prodi (kembali ke sidang_terjadwal).
 */
class FinalProjectController extends Controller
{
    private const ROLES = ['pembimbing_1', 'pembimbing_2', 'penguji_1', 'penguji_2'];

    public function mine(Request $request): JsonResponse
    {
        $p = FinalProject::where('student_id', $request->user()->id)->first();

        return ApiResponse::success([
            'minCredits' => (int) config('graduation.final_project_min_credits'),
            'minPoints' => SkkmRule::minFor($request->user(), (int) config('skkm.default_min_points')),
            'points' => ActivityController::totalPoints($request->user()->id),
            'passedCredits' => Transcript::for($request->user())['passedCredits'],
            'project' => $p ? self::detail($p, true) : null,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate(['title' => ['required', 'string', 'min:10', 'max:250'], 'abstract' => ['required', 'string', 'min:30', 'max:2000']]);
        $user = $request->user();

        $p = DB::transaction(function () use ($user, $input, $request) {
            User::whereKey($user->id)->lockForUpdate()->first();
            $existing = FinalProject::where('student_id', $user->id)->first();
            if ($existing !== null && $existing->status !== 'ditolak') {
                throw new HttpResponseException(ApiResponse::error('Anda sudah punya pengajuan tugas akhir.', 409, 'already_exists'));
            }
            $min = (int) config('graduation.final_project_min_credits');
            if (Transcript::for($user)['passedCredits'] < $min) {
                throw new HttpResponseException(ApiResponse::error("SKS lulus minimal $min untuk mengajukan tugas akhir.", 409, 'not_eligible'));
            }
            $minPoints = SkkmRule::minFor($user, (int) config('skkm.default_min_points'));
            $points = ActivityController::totalPoints($user->id);
            if ($points < $minPoints) {
                throw new HttpResponseException(ApiResponse::error("Poin SKKM minimal $minPoints untuk mengajukan tugas akhir (poin Anda $points, kurang ".($minPoints - $points).').', 409, 'skkm_not_enough'));
            }
            $values = $input + ['status' => 'diajukan', 'note' => null, 'decided_by' => null, 'decided_at' => null];
            $p = $existing ? tap($existing)->update($values) : FinalProject::create($values + ['student_id' => $user->id]);
            Audit::record('final.create', actor: $user, request: $request, objectType: 'final_project', objectId: $p->id);

            return $p;
        });

        return ApiResponse::success(self::detail($p, true), 'Proposal diajukan.', 201);
    }

    public function addNote(Request $request, string $id): JsonResponse
    {
        $input = $request->validate(['body' => ['required', 'string', 'min:2', 'max:1500']]);
        $user = $request->user();
        $p = FinalProject::findOrFail($id);
        $isOwner = $user->role === Role::Mahasiswa && $p->student_id === $user->id;
        $isAdvisor = $user->role === Role::Dosen && $this->staffRole($p, $user) !== null;
        if (! $isOwner && ! $isAdvisor) {
            throw new ModelNotFoundException;
        }
        if (! in_array($p->status, ['disetujui', 'sidang_terjadwal'], true)) {
            return ApiResponse::error('Catatan bimbingan baru bisa ditulis setelah proposal disetujui dan sebelum hasil sidang.', 409, 'invalid_state');
        }
        if ($isAdvisor && ! str_starts_with($this->staffRole($p, $user), 'pembimbing')) {
            return ApiResponse::error('Hanya pembimbing yang menulis catatan bimbingan.', 403, 'forbidden');
        }
        $n = FinalProjectNote::create(['project_id' => $p->id, 'author_id' => $user->id, 'body' => $input['body']]);
        if ($isAdvisor) {
            Notifier::safely(fn () => Notifier::send($p->student_id, 'tugas_akhir', 'Catatan bimbingan baru', 'Pembimbing menulis catatan bimbingan.', '/tugas-akhir'));
        }

        return ApiResponse::success(self::note($n), 'Catatan tersimpan.', 201);
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + ['status' => ['sometimes', Rule::in(['diajukan', 'ditolak', 'disetujui', 'sidang_terjadwal', 'lulus', 'tidak_lulus'])]]);
        $user = $request->user();
        $query = FinalProject::query()
            ->when($user->role === Role::Dosen, fn ($q) => $q->whereIn('id', FinalProjectStaff::query()->select('project_id')->where('lecturer_id', $user->id)))
            ->when($user->role === Role::StafProdi, fn ($q) => $user->study_program_id === null ? $q->whereRaw('1 = 0') : $q->whereIn('student_id', User::query()->select('id')->where('study_program_id', $user->study_program_id)))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('q'), fn ($q, $t) => $q->whereIn('student_id', Listing::search(User::query()->select('id'), ['name', 'identity_number'], $t)));
        $page = $query->orderByRaw("CASE status WHEN 'diajukan' THEN 0 ELSE 1 END")->orderByDesc('created_at')->orderByDesc('id')->paginate(Listing::perPage($request));

        return Listing::respond($page, fn ($p) => self::summary($p));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $p = FinalProject::findOrFail($id);
        $this->assertCanView($request->user(), $p);

        return ApiResponse::success(self::detail($p, false) + self::summary($p));
    }

    public function decision(Request $request, string $id): JsonResponse
    {
        $input = $request->validate([
            'decision' => ['required', Rule::in(['setuju', 'tolak'])],
            'supervisor_1' => ['nullable', 'ulid'], 'supervisor_2' => ['nullable', 'ulid'], 'note' => ['nullable', 'string', 'max:500'],
        ]);
        if ($input['decision'] === 'tolak' && trim((string) ($input['note'] ?? '')) === '') {
            throw ValidationException::withMessages(['note' => 'Alasan penolakan wajib diisi.']);
        }
        $sup = [];
        if ($input['decision'] === 'setuju') {
            $s1 = AcademicRelations::assertLecturer(isset($input['supervisor_1']) ? User::find($input['supervisor_1']) : null, 'supervisor_1');
            $sup = ['pembimbing_1' => $s1->id];
            if (! empty($input['supervisor_2'])) {
                $s2 = AcademicRelations::assertLecturer(User::find($input['supervisor_2']), 'supervisor_2');
                if ($s2->id === $s1->id) {
                    throw ValidationException::withMessages(['supervisor_2' => 'Pembimbing 2 harus berbeda dari pembimbing 1.']);
                }
                $sup['pembimbing_2'] = $s2->id;
            }
        }

        $p = DB::transaction(function () use ($request, $id, $input, $sup) {
            $p = FinalProject::whereKey($id)->lockForUpdate()->firstOrFail();
            ProgramScope::hideUnlessManageable($request->user(), User::whereKey($p->student_id)->value('study_program_id'));
            if ($p->status !== 'diajukan') {
                throw new HttpResponseException(ApiResponse::error("Tugas akhir berstatus {$p->status}, tidak menunggu keputusan.", 409, 'invalid_state'));
            }
            $ok = $input['decision'] === 'setuju';
            $p->update(['status' => $ok ? 'disetujui' : 'ditolak', 'note' => $input['note'] ?? null, 'decided_by' => $request->user()->id, 'decided_at' => now()]);
            foreach ($sup as $role => $lecturerId) {
                FinalProjectStaff::create(['project_id' => $p->id, 'lecturer_id' => $lecturerId, 'role' => $role]);
            }
            Audit::record('final.decision', actor: $request->user(), request: $request, objectType: 'final_project', objectId: $p->id, old: ['status' => 'diajukan'], new: ['status' => $p->status, 'staff' => $sup], reason: $input['note'] ?? null);

            return $p;
        });
        Notifier::safely(fn () => Notifier::send($p->student_id, 'tugas_akhir', 'Proposal tugas akhir diputuskan', $p->status === 'disetujui' ? 'Proposal disetujui, pembimbing telah ditunjuk.' : "Proposal ditolak: {$p->note}", '/tugas-akhir'));

        return ApiResponse::success(self::detail($p, false) + self::summary($p), 'Keputusan tersimpan.');
    }

    /** Jadwalkan sidang dan tunjuk penguji (juga dipakai untuk menjadwalkan ulang setelah tidak lulus). */
    public function schedule(Request $request, string $id): JsonResponse
    {
        $input = $request->validate([
            'defense_at' => ['required', 'date_format:Y-m-d H:i', 'after:now'],
            'defense_room' => ['required', 'string', 'max:60'],
            'examiner_1' => ['required', 'ulid'], 'examiner_2' => ['nullable', 'ulid'],
        ]);
        $e1 = AcademicRelations::assertLecturer(User::find($input['examiner_1']), 'examiner_1');
        $e2 = empty($input['examiner_2']) ? null : AcademicRelations::assertLecturer(User::find($input['examiner_2']), 'examiner_2');
        if ($e2 && $e2->id === $e1->id) {
            throw ValidationException::withMessages(['examiner_2' => 'Penguji 2 harus berbeda dari penguji 1.']);
        }

        $p = DB::transaction(function () use ($request, $id, $input, $e1, $e2) {
            $p = FinalProject::whereKey($id)->lockForUpdate()->firstOrFail();
            ProgramScope::hideUnlessManageable($request->user(), User::whereKey($p->student_id)->value('study_program_id'));
            if (! in_array($p->status, ['disetujui', 'sidang_terjadwal', 'tidak_lulus'], true)) {
                throw new HttpResponseException(ApiResponse::error('Sidang hanya bisa dijadwalkan untuk tugas akhir yang disetujui.', 409, 'invalid_state'));
            }
            $staffIds = FinalProjectStaff::where('project_id', $p->id)->where('role', 'like', 'pembimbing%')->pluck('lecturer_id')->all();
            foreach (array_filter([$e1, $e2]) as $e) {
                if (in_array($e->id, $staffIds, true)) {
                    throw ValidationException::withMessages(['examiner_1' => 'Penguji tidak boleh pembimbing mahasiswa yang sama.']);
                }
            }
            FinalProjectStaff::where('project_id', $p->id)->where('role', 'like', 'penguji%')->delete();
            FinalProjectStaff::create(['project_id' => $p->id, 'lecturer_id' => $e1->id, 'role' => 'penguji_1']);
            if ($e2) {
                FinalProjectStaff::create(['project_id' => $p->id, 'lecturer_id' => $e2->id, 'role' => 'penguji_2']);
            }
            $p->update(['status' => 'sidang_terjadwal', 'defense_at' => $input['defense_at'], 'defense_room' => $input['defense_room'], 'final_score' => null, 'final_letter' => null]);
            Audit::record('final.schedule', actor: $request->user(), request: $request, objectType: 'final_project', objectId: $p->id, new: ['defense_at' => $input['defense_at'], 'room' => $input['defense_room']]);

            return $p;
        });
        Notifier::safely(fn () => Notifier::send($p->student_id, 'tugas_akhir', 'Sidang dijadwalkan', "Sidang pada {$input['defense_at']} di {$input['defense_room']}.", '/tugas-akhir'));

        return ApiResponse::success(self::detail($p, false) + self::summary($p), 'Sidang dijadwalkan.');
    }

    /** Catat hasil sidang. Nilai akhir dan huruf dihitung/dipetakan server; lulus bila bobot mencapai batas lulus. */
    public function result(Request $request, string $id): JsonResponse
    {
        $input = $request->validate(['score' => ['required', 'numeric', 'between:0,100'], 'note' => ['nullable', 'string', 'max:500']]);

        $p = DB::transaction(function () use ($request, $id, $input) {
            $p = FinalProject::whereKey($id)->lockForUpdate()->firstOrFail();
            ProgramScope::hideUnlessManageable($request->user(), User::whereKey($p->student_id)->value('study_program_id'));
            if ($p->status !== 'sidang_terjadwal') {
                throw new HttpResponseException(ApiResponse::error('Hasil hanya bisa dicatat untuk sidang yang terjadwal.', 409, 'invalid_state'));
            }
            if ($p->defense_at->isFuture()) {
                throw new HttpResponseException(ApiResponse::error('Sidang belum dilaksanakan.', 409, 'not_started'));
            }
            [$letter, $points] = GradeScale::for((float) $input['score']);
            $pass = $points >= GradeScale::PASS_POINTS;
            $p->update(['status' => $pass ? 'lulus' : 'tidak_lulus', 'final_score' => $input['score'], 'final_letter' => $letter, 'note' => $input['note'] ?? null, 'decided_by' => $request->user()->id, 'decided_at' => now()]);
            Audit::record('final.result', actor: $request->user(), request: $request, objectType: 'final_project', objectId: $p->id, new: ['status' => $p->status, 'letter' => $letter]);

            return $p;
        });
        Notifier::safely(fn () => Notifier::send($p->student_id, 'tugas_akhir', 'Hasil sidang tugas akhir', $p->status === 'lulus' ? "Anda dinyatakan lulus sidang (nilai {$p->final_letter})." : 'Anda belum lulus sidang. Staf Prodi akan menjadwalkan ulang.', '/tugas-akhir'));

        return ApiResponse::success(self::detail($p, false) + self::summary($p), 'Hasil sidang tersimpan.');
    }

    private function staffRole(FinalProject $p, User $user): ?string
    {
        return FinalProjectStaff::where('project_id', $p->id)->where('lecturer_id', $user->id)->value('role');
    }

    private function assertCanView(User $user, FinalProject $p): void
    {
        $ok = match ($user->role) {
            Role::Dosen => $this->staffRole($p, $user) !== null,
            Role::StafProdi => ProgramScope::canManage($user, User::whereKey($p->student_id)->value('study_program_id')),
            default => true,
        };
        if (! $ok) {
            throw new ModelNotFoundException;
        }
    }

    public static function summary(FinalProject $p): array
    {
        $s = User::whereKey($p->student_id)->first(['name', 'identity_number']);

        return [
            'id' => $p->id, 'studentId' => $p->student_id, 'studentName' => $s?->name, 'studentIdentity' => $s?->identity_number,
            'title' => $p->title, 'status' => $p->status, 'defenseAt' => $p->defense_at?->toIso8601String(),
        ];
    }

    public static function detail(FinalProject $p, bool $forStudent): array
    {
        $staff = FinalProjectStaff::where('project_id', $p->id)->get()->map(fn ($r) => ['role' => $r->role, 'lecturerId' => $r->lecturer_id, 'lecturerName' => User::whereKey($r->lecturer_id)->value('name')])->sortBy('role')->values()->all();
        $notes = FinalProjectNote::where('project_id', $p->id)->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get()->map(fn ($n) => self::note($n))->all();

        return [
            'id' => $p->id, 'title' => $p->title, 'abstract' => $p->abstract, 'status' => $p->status, 'note' => $p->note,
            'defenseAt' => $p->defense_at?->toIso8601String(), 'defenseRoom' => $p->defense_room, 'file' => EvidenceFile::meta($p),
            'finalScore' => $p->final_score, 'finalLetter' => $p->final_letter, 'staff' => $staff, 'notes' => $notes,
        ];
    }

    private static function note(FinalProjectNote $n): array
    {
        return ['id' => $n->id, 'authorId' => $n->author_id, 'authorName' => User::whereKey($n->author_id)->value('name'), 'body' => $n->body, 'createdAt' => $n->created_at?->toIso8601String()];
    }
}
