<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\ActivityEvidence;
use App\Models\FinalProject;
use App\Models\SkkmKind;
use App\Models\SkkmRule;
use App\Models\StudentActivity;
use App\Models\StudyProgram;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\EvidenceFile;
use App\Support\Listing;
use App\Support\Notifier;
use App\Support\ProgramScope;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * SKKM (aktivitas dan prestasi mahasiswa) serta SKPI. Mahasiswa mengajukan dan menunjuk dosen terkait; dosen itu hanya
 * mengonfirmasi (tidak memberi poin); Staf PKA memutuskan. Staf Akademik dan Staf Prodi (prodinya) hanya membaca.
 * Poin dihitung server dari katalog jenis (skkm_kinds) dan tingkat saat disetujui lalu disimpan tetap, bukan dari
 * kiriman siapa pun (T-01, E-02). Aktivitas yang sudah disetujui terkunci.
 */
class ActivityController extends Controller
{
    public function mine(Request $request): JsonResponse
    {
        $rows = StudentActivity::with(['lecturer:id,name', 'evidences'])->where('student_id', $request->user()->id)->orderByDesc('activity_date')->orderByDesc('id')->limit(200)->get();
        $catalog = SkkmKind::catalog();
        $active = $catalog->where('active', true);
        $approved = $rows->where('status', 'disetujui');
        $total = (int) $approved->sum('points');
        $min = SkkmRule::minFor($request->user(), (int) config('activities.min_points'));

        return ApiResponse::success([
            'categories' => $active->map(fn ($k) => $k->label)->all(),
            'kinds' => $active->map(fn ($k, $key) => [
                'key' => $key, 'label' => $k->label, 'basePoints' => $k->base_points, 'lecturerRequired' => $k->lecturer_required,
                'maxPoints' => $k->max_points, 'required' => $k->required, 'earned' => (int) $approved->where('category', $key)->sum('points'),
            ])->values()->all(),
            'levels' => array_keys(config('activities.levels')),
            'levelMultipliers' => config('activities.levels'),
            'minPoints' => $min,
            'remainingPoints' => max(0, $min - $total),
            'percent' => $min > 0 ? min(100, intdiv($total * 100, $min)) : 100,
            'pendingCount' => $rows->where('status', 'diajukan')->count(),
            'pendingPoints' => $this->pendingEstimate($rows, $catalog),
            'requiredCategories' => $active->where('required', true)
                ->map(fn ($k, $key) => ['category' => $key, 'label' => $k->label, 'done' => $approved->where('category', $key)->isNotEmpty()])
                ->values()->all(),
            'totalPoints' => $total,
            'items' => $rows->map(fn ($a) => self::item($a, false, $catalog))->all(),
        ]);
    }

    /** Perkiraan poin pengajuan yang masih menunggu: dasar x tingkat per jenis, dibatasi sisa batas total jenisnya. */
    private function pendingEstimate(Collection $rows, Collection $catalog): int
    {
        $sum = 0;
        foreach ($rows->where('status', 'diajukan')->groupBy('category') as $key => $list) {
            $kind = $catalog->get($key);
            if ($kind === null) {
                continue;
            }
            $raw = (int) $list->sum(fn ($a) => SkkmKind::rawPoints($kind, $a->level));
            $earned = (int) $rows->where('status', 'disetujui')->where('category', $key)->sum('points');
            $sum += $kind->max_points === null ? $raw : max(0, min($raw, $kind->max_points - $earned));
        }

        return $sum;
    }

    /** Dosen yang bisa ditunjuk sebagai dosen terkait (pendamping lomba, pembimbing kegiatan). */
    public function lecturers(): JsonResponse
    {
        return ApiResponse::success(User::where('role', Role::Dosen->value)->where('status', 'aktif')->orderBy('name')->get(['id', 'name'])
            ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all());
    }

    public function store(Request $request): JsonResponse
    {
        $input = $this->validated($request);
        $a = StudentActivity::create($input + ['student_id' => $request->user()->id, 'status' => 'diajukan', 'points' => 0, 'lecturer_status' => $input['lecturer_id'] ? 'menunggu' : null]);
        Audit::record('activity.create', actor: $request->user(), request: $request, objectType: 'student_activity', objectId: $a->id, new: ['category' => $a->category, 'level' => $a->level, 'lecturer_id' => $a->lecturer_id]);
        $this->askLecturer($a, $request->user());

        return ApiResponse::success(self::item($a), 'Aktivitas diajukan untuk divalidasi.', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $a = $this->own($request->user(), $id);
        $input = $this->validated($request, $a->id);
        $a->update($input + ['status' => 'diajukan', 'points' => 0, 'note' => null, 'decided_by' => null, 'decided_at' => null,
            'lecturer_status' => $input['lecturer_id'] ? 'menunggu' : null, 'lecturer_note' => null, 'lecturer_decided_at' => null]);
        Audit::record('activity.update', actor: $request->user(), request: $request, objectType: 'student_activity', objectId: $a->id);
        $this->askLecturer($a, $request->user());

        return ApiResponse::success(self::item($a->refresh()), 'Aktivitas diperbarui dan diajukan ulang.');
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $a = $this->own($request->user(), $id);
        $paths = ActivityEvidence::where('activity_id', $a->id)->pluck('file_path');
        DB::transaction(function () use ($a, $paths) {
            $a->delete();
            foreach ($paths as $path) {
                EvidenceFile::forget($path);
            }
        });
        Audit::record('activity.delete', actor: $request->user(), request: $request, objectType: 'student_activity', objectId: $id);

        return ApiResponse::success(null, 'Aktivitas dihapus.');
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + ['status' => ['sometimes', Rule::in(['diajukan', 'disetujui', 'ditolak'])]]);
        $user = $request->user();
        $query = StudentActivity::query()->with(['student:id,name,identity_number', 'lecturer:id,name', 'evidences'])
            ->when($user->role === Role::StafProdi, fn ($q) => $user->study_program_id === null ? $q->whereRaw('1 = 0') : $q->whereIn('student_id', User::query()->select('id')->where('study_program_id', $user->study_program_id)))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('q'), fn ($q, $t) => $q->whereIn('student_id', Listing::search(User::query()->select('id'), ['name', 'identity_number'], $t)));
        $page = $query->orderByRaw("CASE status WHEN 'diajukan' THEN 0 ELSE 1 END")->orderByDesc('created_at')->orderByDesc('id')->paginate(Listing::perPage($request));

        $catalog = SkkmKind::catalog();

        return Listing::respond($page, fn ($a) => self::item($a, true, $catalog));
    }

    /** Kegiatan yang menunjuk dosen ini sebagai dosen terkait; yang menunggu konfirmasi di atas. */
    public function assigned(Request $request): JsonResponse
    {
        $catalog = SkkmKind::catalog();
        $rows = StudentActivity::with(['student:id,name,identity_number', 'lecturer:id,name', 'evidences'])->where('lecturer_id', $request->user()->id)
            ->orderByRaw("CASE WHEN status = 'diajukan' AND lecturer_status = 'menunggu' THEN 0 ELSE 1 END")->orderByDesc('created_at')->orderByDesc('id')->limit(200)->get();

        return ApiResponse::success($rows->map(fn ($a) => self::item($a, true, $catalog))->all());
    }

    /** Dosen terkait mengonfirmasi atau menolak (catatan wajib). Tidak memberi poin; keputusan akhir tetap Staf PKA. */
    public function confirm(Request $request, string $id): JsonResponse
    {
        $input = $request->validate(['decision' => ['required', Rule::in(['setuju', 'tolak'])], 'note' => ['nullable', 'string', 'max:500']]);
        if ($input['decision'] === 'tolak' && trim((string) ($input['note'] ?? '')) === '') {
            throw ValidationException::withMessages(['note' => 'Alasan penolakan wajib diisi.']);
        }

        $a = DB::transaction(function () use ($request, $id, $input) {
            $a = StudentActivity::where('lecturer_id', $request->user()->id)->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($a->status !== 'diajukan' || $a->lecturer_status !== 'menunggu') {
                throw new HttpResponseException(ApiResponse::error('Kegiatan ini tidak menunggu konfirmasi Anda.', 409, 'invalid_state'));
            }
            $ok = $input['decision'] === 'setuju';
            if ($ok) {
                $this->requireEvidence($a);
            }
            $a->update(['lecturer_status' => $ok ? 'dikonfirmasi' : 'ditolak', 'lecturer_note' => $input['note'] ?? null, 'lecturer_decided_at' => now()]);
            Audit::record('activity.confirm', actor: $request->user(), request: $request, objectType: 'student_activity', objectId: $a->id,
                old: ['lecturer_status' => 'menunggu'], new: ['lecturer_status' => $a->lecturer_status], reason: $input['note'] ?? null);

            return $a;
        });

        Notifier::safely(fn () => Notifier::send($a->student_id, 'aktivitas', 'Dosen terkait menanggapi kegiatan Anda',
            $a->lecturer_status === 'dikonfirmasi' ? "\"{$a->title}\" dikonfirmasi dosen." : "\"{$a->title}\" ditolak dosen: {$a->lecturer_note}. Perbaiki lalu ajukan ulang.", '/aktivitas'));

        return ApiResponse::success(self::item($a->load(['student:id,name,identity_number', 'lecturer:id,name']), true), 'Tanggapan tersimpan.');
    }

    public function decision(Request $request, string $id): JsonResponse
    {
        $input = $request->validate(['decision' => ['required', Rule::in(['setuju', 'tolak'])], 'note' => ['nullable', 'string', 'max:500']]);
        if ($input['decision'] === 'tolak' && trim((string) ($input['note'] ?? '')) === '') {
            throw ValidationException::withMessages(['note' => 'Alasan penolakan wajib diisi.']);
        }

        $a = DB::transaction(function () use ($request, $id, $input) {
            $a = StudentActivity::whereKey($id)->lockForUpdate()->firstOrFail();
            ProgramScope::hideUnlessManageable($request->user(), User::whereKey($a->student_id)->value('study_program_id'));
            if ($a->status !== 'diajukan') {
                throw new HttpResponseException(ApiResponse::error("Aktivitas berstatus {$a->status}, tidak menunggu keputusan.", 409, 'invalid_state'));
            }
            $ok = $input['decision'] === 'setuju';
            $kind = SkkmKind::where('key', $a->category)->first();
            if ($ok) {
                $this->requireEvidence($a);
            }
            if ($ok && $kind?->lecturer_required && $a->lecturer_status !== 'dikonfirmasi') {
                throw new HttpResponseException(ApiResponse::error('Jenis kegiatan ini butuh konfirmasi dosen terkait dulu.', 409, 'lecturer_pending'));
            }
            $earned = (int) StudentActivity::where('student_id', $a->student_id)->where('category', $a->category)->where('status', 'disetujui')->whereKeyNot($a->id)->sum('points');
            $points = $ok && $kind ? SkkmKind::pointsFor($kind, $a->level, $earned) : 0;
            $a->update(['status' => $ok ? 'disetujui' : 'ditolak', 'points' => $points, 'note' => $input['note'] ?? null, 'decided_by' => $request->user()->id, 'decided_at' => now()]);
            Audit::record('activity.decision', actor: $request->user(), request: $request, objectType: 'student_activity', objectId: $a->id,
                old: ['status' => 'diajukan'], new: ['status' => $a->status, 'points' => $points], reason: $input['note'] ?? null);

            return $a;
        });

        Notifier::safely(fn () => Notifier::send($a->student_id, 'aktivitas', 'Aktivitas Anda divalidasi',
            $a->status === 'disetujui' ? "\"{$a->title}\" disetujui ({$a->points} poin)." : "\"{$a->title}\" ditolak: {$a->note}", '/aktivitas'));

        return ApiResponse::success(self::item($a->load(['student:id,name,identity_number', 'lecturer:id,name']), true), 'Keputusan tersimpan.');
    }

    /**
     * Batalkan persetujuan yang keliru: kembalikan ke diajukan (poin direset, dinilai ulang) atau tolak. Alasan wajib
     * dan tercatat di audit; berkas bukti terbuka lagi untuk diubah mahasiswa.
     */
    public function revoke(Request $request, string $id): JsonResponse
    {
        $input = $request->validate(['action' => ['required', Rule::in(['kembalikan', 'tolak'])], 'note' => ['required', 'string', 'min:3', 'max:500']]);

        $a = DB::transaction(function () use ($request, $id, $input) {
            $a = StudentActivity::whereKey($id)->lockForUpdate()->firstOrFail();
            ProgramScope::hideUnlessManageable($request->user(), User::whereKey($a->student_id)->value('study_program_id'));
            if ($a->status !== 'disetujui') {
                throw new HttpResponseException(ApiResponse::error("Aktivitas berstatus {$a->status}, hanya yang disetujui yang bisa dibatalkan.", 409, 'invalid_state'));
            }
            $back = $input['action'] === 'kembalikan';
            $old = ['status' => 'disetujui', 'points' => (int) $a->points];
            $a->update(['status' => $back ? 'diajukan' : 'ditolak', 'points' => 0, 'note' => $back ? null : $input['note'], 'decided_by' => $back ? null : $request->user()->id, 'decided_at' => $back ? null : now()]);
            Audit::record('activity.revoke', actor: $request->user(), request: $request, objectType: 'student_activity', objectId: $a->id, old: $old, new: ['status' => $a->status, 'points' => 0], reason: $input['note']);

            return $a;
        });

        Notifier::safely(fn () => Notifier::send($a->student_id, 'aktivitas', 'Persetujuan aktivitas dibatalkan',
            "Persetujuan \"{$a->title}\" dibatalkan: {$input['note']}".($a->status === 'diajukan' ? ' Aktivitas akan divalidasi ulang.' : ''), '/aktivitas'));

        return ApiResponse::success(self::item($a->load(['student:id,name,identity_number', 'lecturer:id,name']), true), 'Persetujuan dibatalkan.');
    }

    public function skpiMine(Request $request): JsonResponse
    {
        return ApiResponse::success(self::skpi($request->user()));
    }

    public function skpiOf(Request $request, string $id): JsonResponse
    {
        $student = User::where('role', Role::Mahasiswa->value)->findOrFail($id);
        ProgramScope::hideUnlessManageable($request->user(), $student->study_program_id);

        return ApiResponse::success(self::skpi($student));
    }

    public static function skpi(User $student): array
    {
        $rows = StudentActivity::with(['lecturer:id,name', 'evidences'])->where('student_id', $student->id)->where('status', 'disetujui')->orderBy('category')->orderByDesc('activity_date')->get();
        $catalog = SkkmKind::catalog();
        $groups = [];
        foreach ($rows->groupBy('category') as $cat => $list) {
            $groups[] = ['category' => $cat, 'label' => $catalog->get($cat)?->label ?? $cat, 'points' => (int) $list->sum('points'), 'items' => $list->map(fn ($a) => self::item($a, false, $catalog))->all()];
        }
        $final = FinalProject::where('student_id', $student->id)->where('status', 'lulus')->first();

        return [
            'student' => ['name' => $student->name, 'identity' => $student->identity_number, 'program' => StudyProgram::whereKey($student->study_program_id)->value('name'), 'entryYear' => $student->entry_year],
            'totalPoints' => (int) $rows->sum('points'), 'minPoints' => SkkmRule::minFor($student, (int) config('activities.min_points')),
            'finalProjectTitle' => $final?->title, 'groups' => $groups,
        ];
    }

    public static function totalPoints(string $studentId): int
    {
        return (int) StudentActivity::where('student_id', $studentId)->where('status', 'disetujui')->sum('points');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?string $ignoreId = null): array
    {
        $user = $request->user();
        $kinds = SkkmKind::where('active', true)->get()->keyBy('key');
        $input = $request->validate([
            'category' => ['required', Rule::in($kinds->keys()->all())],
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'level' => ['required', Rule::in(array_keys(config('activities.levels')))],
            'role_name' => ['required', 'string', 'min:2', 'max:60'],
            'activity_date' => array_merge(['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:2000-01-01'], $user->entry_year ? ["after_or_equal:{$user->entry_year}-01-01"] : []),
            'description' => ['nullable', 'string', 'max:500'],
            'lecturer_id' => [Rule::requiredIf(fn () => (bool) $kinds->get((string) $request->input('category'))?->lecturer_required), 'nullable', 'string', Rule::exists('users', 'id')->where('role', Role::Dosen->value)->where('status', 'aktif')],
        ], [
            'activity_date.after_or_equal' => 'Tanggal kegiatan tidak boleh sebelum tahun angkatan Anda.',
            'lecturer_id.required' => 'Jenis kegiatan ini wajib memilih dosen terkait.',
            'lecturer_id.exists' => 'Dosen terkait tidak ditemukan.',
        ]);
        $input['lecturer_id'] = $input['lecturer_id'] ?? null;

        if ($this->isDuplicate($user, $input, $ignoreId)) {
            throw ValidationException::withMessages(['title' => 'Kegiatan serupa (jenis, tanggal, dan judul mirip) sudah Anda ajukan.']);
        }

        return $input;
    }

    /** Jenis dan tanggal sama dengan judul mirip (setelah huruf besar, spasi, dan tanda baca diabaikan) pada pengajuan yang belum ditolak. */
    private function isDuplicate(User $user, array $input, ?string $ignoreId): bool
    {
        $norm = fn (string $t) => (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($t));
        $new = $norm($input['title']);

        return StudentActivity::where('student_id', $user->id)->where('category', $input['category'])->whereDate('activity_date', $input['activity_date'])
            ->where('status', '!=', 'ditolak')->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->pluck('title')
            ->contains(function (string $t) use ($norm, $new) {
                $old = $norm($t);
                similar_text($old, $new, $pct);

                return $old === $new || $pct >= 85;
            });
    }

    /** Pengajuan tanpa satu pun berkas bukti tidak bisa disetujui atau dikonfirmasi dosen. */
    private function requireEvidence(StudentActivity $a): void
    {
        if (! ActivityEvidence::where('activity_id', $a->id)->exists()) {
            throw new HttpResponseException(ApiResponse::error('Pengajuan belum punya berkas bukti (minimal satu).', 409, 'evidence_required'));
        }
    }

    /** Beri tahu dosen terkait bahwa ada kegiatan yang menunggu konfirmasinya. */
    private function askLecturer(StudentActivity $a, User $student): void
    {
        if ($a->lecturer_id) {
            Notifier::safely(fn () => Notifier::send($a->lecturer_id, 'aktivitas', 'Konfirmasi kegiatan mahasiswa', "{$student->name} menunjuk Anda sebagai dosen terkait \"{$a->title}\".", '/aktivitas-dosen'));
        }
    }

    /** Milik sendiri dan belum disetujui; milik orang lain 404. */
    private function own(User $user, string $id): StudentActivity
    {
        $a = StudentActivity::where('student_id', $user->id)->findOrFail($id);
        if ($a->status === 'disetujui') {
            throw new HttpResponseException(ApiResponse::error('Aktivitas yang sudah disetujui tidak bisa diubah atau dihapus.', 409, 'locked'));
        }

        return $a;
    }

    public static function item(StudentActivity $a, bool $staff = false, ?Collection $catalog = null): array
    {
        $catalog ??= SkkmKind::catalog();
        $kind = $catalog->get($a->category);
        $row = [
            'id' => $a->id, 'category' => $a->category, 'categoryLabel' => $kind?->label ?? $a->category, 'title' => $a->title, 'level' => $a->level,
            'roleName' => $a->role_name, 'activityDate' => $a->activity_date?->format('Y-m-d'), 'description' => $a->description,
            'points' => (int) $a->points, 'status' => $a->status, 'note' => $a->note, 'decidedAt' => $a->decided_at?->toIso8601String(),
            'files' => $a->loadMissing('evidences')->evidences->map(fn ($e) => ActivityEvidenceController::meta($e))->all(),
            'lecturerId' => $a->lecturer_id, 'lecturerName' => $a->lecturer_id ? $a->loadMissing('lecturer:id,name')->lecturer?->name : null,
            'lecturerStatus' => $a->lecturer_status, 'lecturerNote' => $a->lecturer_note, 'lecturerRequired' => (bool) $kind?->lecturer_required,
        ];

        return $staff ? $row + ['studentId' => $a->student_id, 'studentName' => $a->student?->name, 'studentIdentity' => $a->student?->identity_number] : $row;
    }
}
