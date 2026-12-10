<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Curriculum;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\Listing;
use App\Support\ProgramScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Kurikulum per prodi: daftar mata kuliah per semester dengan jenis wajib atau pilihan.
 * Staf Akademik, Admin, dan Pimpinan membaca semua prodi. Staf Prodi, Dosen, dan Mahasiswa hanya membaca prodinya
 * sendiri (daftar disaring, detail prodi lain dijawab 404). Tulis oleh Staf Akademik (lintas prodi) dan Staf Prodi
 * (prodinya sendiri, di luar itu 404). Kurikulum arsip terkunci.
 */
class CurriculumController extends Controller
{
    private const STATUSES = ['draf', 'aktif', 'arsip'];

    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + [
            'studyProgramId' => ['sometimes', 'string', 'ulid'],
            'status' => ['sometimes', Rule::in(self::STATUSES)],
        ]);

        $query = ProgramScope::limitToOwn($request->user(), Curriculum::query())
            ->withCount('courses')
            ->when($request->query('studyProgramId'), fn ($q, $v) => $q->where('study_program_id', $v))
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v));

        $page = Listing::search($query, ['name'], $request->query('q'))
            ->orderBy('study_program_id')->orderByDesc('year')->orderBy('id')
            ->paginate(Listing::perPage($request));

        $credits = $this->creditTotals($page->getCollection()->pluck('id')->all());

        return Listing::respond($page, fn (Curriculum $c) => $this->item($c) + [
            'courseCount' => $c->courses_count,
            'totalCredits' => $credits[$c->id] ?? 0,
        ]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $curriculum = Curriculum::findOrFail($id);
        ProgramScope::hideUnlessReadable($request->user(), $curriculum->study_program_id);

        return ApiResponse::success($this->detail($curriculum));
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'studyProgramId' => ['sometimes', 'nullable', 'string', 'ulid', Rule::exists('study_programs', 'id')],
            'name' => ['required', 'string', 'max:100'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
        ]);

        $programId = ProgramScope::forCreate($request->user(), array_key_exists('studyProgramId', $input), $input['studyProgramId'] ?? null);
        if ($programId === null) {
            throw ValidationException::withMessages(['studyProgramId' => 'Program studi wajib diisi.']);
        }
        $this->assertYearFree($programId, $input['year']);

        $curriculum = Curriculum::create(['study_program_id' => $programId, 'name' => $input['name'], 'year' => $input['year'], 'status' => 'draf']);

        Audit::record('curriculum.create', actor: $request->user(), request: $request, objectType: 'curriculum', objectId: $curriculum->id, new: $this->item($curriculum));

        return ApiResponse::success($this->detail($curriculum), 'Kurikulum dibuat.', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $curriculum = Curriculum::findOrFail($id);
        ProgramScope::hideUnlessManageable($request->user(), $curriculum->study_program_id);

        if ($curriculum->status === 'arsip') {
            return ApiResponse::error('Kurikulum arsip tidak dapat diubah.', 409, 'curriculum_archived');
        }

        $input = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'year' => ['sometimes', 'integer', 'min:2000', 'max:2100'],
            'status' => ['sometimes', Rule::in(self::STATUSES)],
        ]);

        if (isset($input['year']) && $input['year'] !== $curriculum->year) {
            $this->assertYearFree($curriculum->study_program_id, $input['year'], $curriculum->id);
        }

        if (isset($input['status']) && $input['status'] !== $curriculum->status) {
            // Alur status: draf -> aktif -> arsip. Aktif tidak kembali ke draf; kurikulum kosong tidak diaktifkan.
            if ($curriculum->status === 'aktif' && $input['status'] === 'draf') {
                throw ValidationException::withMessages(['status' => 'Kurikulum aktif tidak dapat dikembalikan ke draf.']);
            }
            if ($input['status'] === 'aktif' && ! $curriculum->courses()->exists()) {
                throw ValidationException::withMessages(['status' => 'Kurikulum tanpa mata kuliah tidak dapat diaktifkan.']);
            }
        }

        $old = $this->item($curriculum);
        $curriculum->update($input);

        Audit::record('curriculum.update', actor: $request->user(), request: $request, objectType: 'curriculum', objectId: $curriculum->id, old: $old, new: $this->item($curriculum));

        return ApiResponse::success($this->detail($curriculum), 'Kurikulum diperbarui.');
    }

    /** Mengganti seluruh susunan mata kuliah sekaligus (atomik), supaya tidak ada keadaan setengah jadi. */
    public function syncCourses(Request $request, string $id): JsonResponse
    {
        $curriculum = Curriculum::findOrFail($id);
        ProgramScope::hideUnlessManageable($request->user(), $curriculum->study_program_id);

        if ($curriculum->status === 'arsip') {
            return ApiResponse::error('Kurikulum arsip tidak dapat diubah.', 409, 'curriculum_archived');
        }

        $input = $request->validate([
            'courses' => ['present', 'array', 'max:150'],
            'courses.*.courseId' => ['required', 'string', 'ulid', 'distinct', Rule::exists('courses', 'id')],
            'courses.*.semester' => ['required', 'integer', 'min:1', 'max:14'],
            'courses.*.type' => ['required', Rule::in(['wajib', 'pilihan'])],
        ]);

        if ($curriculum->status === 'aktif' && $input['courses'] === []) {
            throw ValidationException::withMessages(['courses' => 'Kurikulum aktif tidak boleh dikosongkan.']);
        }

        $this->assertCoursesValid($curriculum, $input['courses']);

        $old = $this->coursesOf($curriculum);

        DB::transaction(function () use ($curriculum, $input) {
            $curriculum->courses()->sync(collect($input['courses'])->mapWithKeys(
                fn (array $row) => [$row['courseId'] => ['semester' => $row['semester'], 'type' => $row['type']]]
            )->all());
        });

        $curriculum->unsetRelation('courses');

        Audit::record('curriculum.courses.update', actor: $request->user(), request: $request, objectType: 'curriculum', objectId: $curriculum->id, old: ['courses' => $old], new: ['courses' => $this->coursesOf($curriculum)]);

        return ApiResponse::success($this->detail($curriculum), 'Susunan kurikulum diperbarui.');
    }

    /**
     * Aturan isi kurikulum: mata kuliah harus milik prodi kurikulum atau umum, dan prasyarat yang ikut
     * berada di kurikulum ini harus ditempuh di semester yang lebih awal.
     */
    private function assertCoursesValid(Curriculum $curriculum, array $rows): void
    {
        $ids = array_column($rows, 'courseId');
        $owners = Course::whereIn('id', $ids)->pluck('study_program_id', 'id');
        $errors = [];

        foreach ($rows as $i => $row) {
            $owner = $owners[$row['courseId']] ?? null;
            if ($owner !== null && $owner !== $curriculum->study_program_id) {
                $errors["courses.{$i}.courseId"] = 'Mata kuliah ini milik program studi lain.';
            }
        }

        $semesterOf = array_column($rows, 'semester', 'courseId');
        $prerequisites = DB::table('course_prerequisites')->whereIn('course_id', $ids)->whereIn('prerequisite_id', $ids)->get();
        $position = array_flip($ids);

        foreach ($prerequisites as $edge) {
            if ($semesterOf[$edge->prerequisite_id] >= $semesterOf[$edge->course_id]) {
                $errors["courses.{$position[$edge->course_id]}.semester"] = 'Prasyarat harus ditempuh di semester yang lebih awal.';
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function assertYearFree(string $programId, int $year, ?string $ignoreId = null): void
    {
        $taken = Curriculum::where('study_program_id', $programId)->where('year', $year)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists();

        if ($taken) {
            throw ValidationException::withMessages(['year' => 'Prodi ini sudah punya kurikulum untuk tahun tersebut.']);
        }
    }

    /** @param  array<int, string>  $ids */
    private function creditTotals(array $ids): array
    {
        return DB::table('curriculum_courses')
            ->join('courses', 'courses.id', '=', 'curriculum_courses.course_id')
            ->whereIn('curriculum_courses.curriculum_id', $ids)
            ->groupBy('curriculum_courses.curriculum_id')
            ->selectRaw('curriculum_courses.curriculum_id as id, SUM(courses.credits) as total')
            ->pluck('total', 'id')->map(fn ($v) => (int) $v)->all();
    }

    private function coursesOf(Curriculum $curriculum): array
    {
        return $curriculum->courses()->orderBy('curriculum_courses.semester')->orderBy('courses.code')->get()
            ->map(fn (Course $c) => [
                'courseId' => $c->id,
                'code' => $c->code,
                'name' => $c->name,
                'credits' => $c->credits,
                'semester' => $c->pivot->semester,
                'type' => $c->pivot->type,
            ])->values()->all();
    }

    private function detail(Curriculum $curriculum): array
    {
        $courses = $this->coursesOf($curriculum);

        return $this->item($curriculum->refresh()) + [
            'courseCount' => count($courses),
            'totalCredits' => array_sum(array_column($courses, 'credits')),
            'courses' => $courses,
        ];
    }

    private function item(Curriculum $c): array
    {
        return [
            'id' => $c->id,
            'studyProgramId' => $c->study_program_id,
            'name' => $c->name,
            'year' => $c->year,
            'status' => $c->status,
        ];
    }
}
