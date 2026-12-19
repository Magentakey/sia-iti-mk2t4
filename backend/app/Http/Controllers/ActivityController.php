<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\FinalProject;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Aktivitas dan prestasi mahasiswa serta SKPI. Mahasiswa mengajukan; Staf Akademik atau Staf Prodi (prodi mahasiswa)
 * memvalidasi. Poin dihitung server dari kategori dan tingkat (config/activities.php) saat disetujui, bukan dari
 * kiriman siapa pun (T-01, E-02). Aktivitas yang sudah disetujui terkunci.
 */
class ActivityController extends Controller
{
    public function mine(Request $request): JsonResponse
    {
        $rows = StudentActivity::where('student_id', $request->user()->id)->orderByDesc('activity_date')->orderByDesc('id')->limit(200)->get();

        return ApiResponse::success([
            'categories' => array_map(fn ($c) => $c['label'], config('activities.categories')),
            'levels' => array_keys(config('activities.levels')),
            'minPoints' => SkkmRule::minFor($request->user(), (int) config('activities.min_points')),
            'requiredCategories' => collect(config('activities.categories'))->filter(fn ($c) => $c['required'] ?? false)
                ->map(fn ($c, $key) => ['category' => $key, 'label' => $c['label'], 'done' => $rows->where('status', 'disetujui')->where('category', $key)->isNotEmpty()])
                ->values()->all(),
            'totalPoints' => (int) $rows->where('status', 'disetujui')->sum('points'),
            'items' => $rows->map(fn ($a) => self::item($a))->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $this->validated($request);
        $a = StudentActivity::create($input + ['student_id' => $request->user()->id, 'status' => 'diajukan', 'points' => 0]);
        Audit::record('activity.create', actor: $request->user(), request: $request, objectType: 'student_activity', objectId: $a->id, new: ['category' => $a->category, 'level' => $a->level]);

        return ApiResponse::success(self::item($a), 'Aktivitas diajukan untuk divalidasi.', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $input = $this->validated($request);
        $a = $this->own($request->user(), $id);
        $a->update($input + ['status' => 'diajukan', 'points' => 0, 'note' => null, 'decided_by' => null, 'decided_at' => null]);
        Audit::record('activity.update', actor: $request->user(), request: $request, objectType: 'student_activity', objectId: $a->id);

        return ApiResponse::success(self::item($a->refresh()), 'Aktivitas diperbarui dan diajukan ulang.');
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $a = $this->own($request->user(), $id);
        DB::transaction(function () use ($a) {
            $a->delete();
            EvidenceFile::forget($a->file_path);
        });
        Audit::record('activity.delete', actor: $request->user(), request: $request, objectType: 'student_activity', objectId: $id);

        return ApiResponse::success(null, 'Aktivitas dihapus.');
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + ['status' => ['sometimes', Rule::in(['diajukan', 'disetujui', 'ditolak'])]]);
        $user = $request->user();
        $query = StudentActivity::query()->with('student:id,name,identity_number')
            ->when($user->role === Role::StafProdi, fn ($q) => $user->study_program_id === null ? $q->whereRaw('1 = 0') : $q->whereIn('student_id', User::query()->select('id')->where('study_program_id', $user->study_program_id)))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('q'), fn ($q, $t) => $q->whereIn('student_id', Listing::search(User::query()->select('id'), ['name', 'identity_number'], $t)));
        $page = $query->orderByRaw("CASE status WHEN 'diajukan' THEN 0 ELSE 1 END")->orderByDesc('created_at')->orderByDesc('id')->paginate(Listing::perPage($request));

        return Listing::respond($page, fn ($a) => self::item($a, true));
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
            $points = $ok ? self::pointsFor($a->category, $a->level) : 0;
            $a->update(['status' => $ok ? 'disetujui' : 'ditolak', 'points' => $points, 'note' => $input['note'] ?? null, 'decided_by' => $request->user()->id, 'decided_at' => now()]);
            Audit::record('activity.decision', actor: $request->user(), request: $request, objectType: 'student_activity', objectId: $a->id,
                old: ['status' => 'diajukan'], new: ['status' => $a->status, 'points' => $points], reason: $input['note'] ?? null);

            return $a;
        });

        Notifier::safely(fn () => Notifier::send($a->student_id, 'aktivitas', 'Aktivitas Anda divalidasi',
            $a->status === 'disetujui' ? "\"{$a->title}\" disetujui ({$a->points} poin)." : "\"{$a->title}\" ditolak: {$a->note}", '/aktivitas'));

        return ApiResponse::success(self::item($a->load('student:id,name,identity_number'), true), 'Keputusan tersimpan.');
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

        return ApiResponse::success(self::item($a->load('student:id,name,identity_number'), true), 'Persetujuan dibatalkan.');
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
        $rows = StudentActivity::where('student_id', $student->id)->where('status', 'disetujui')->orderBy('category')->orderByDesc('activity_date')->get();
        $groups = [];
        foreach ($rows->groupBy('category') as $cat => $list) {
            $groups[] = ['category' => $cat, 'label' => config("activities.categories.$cat.label"), 'points' => (int) $list->sum('points'), 'items' => $list->map(fn ($a) => self::item($a))->all()];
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

    public static function pointsFor(string $category, string $level): int
    {
        return (int) (config("activities.categories.$category.base") * config("activities.levels.$level"));
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'category' => ['required', Rule::in(array_keys(config('activities.categories')))],
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'level' => ['required', Rule::in(array_keys(config('activities.levels')))],
            'role_name' => ['required', 'string', 'min:2', 'max:60'],
            'activity_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:2000-01-01'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);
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

    public static function item(StudentActivity $a, bool $staff = false): array
    {
        $row = [
            'id' => $a->id, 'category' => $a->category, 'categoryLabel' => config("activities.categories.{$a->category}.label"), 'title' => $a->title, 'level' => $a->level,
            'roleName' => $a->role_name, 'activityDate' => $a->activity_date?->format('Y-m-d'), 'description' => $a->description,
            'points' => (int) $a->points, 'status' => $a->status, 'note' => $a->note, 'decidedAt' => $a->decided_at?->toIso8601String(), 'file' => EvidenceFile::meta($a),
        ];

        return $staff ? $row + ['studentId' => $a->student_id, 'studentName' => $a->student?->name, 'studentIdentity' => $a->student?->identity_number] : $row;
    }
}
