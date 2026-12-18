<?php

namespace App\Http\Controllers;

use App\Models\ClassOffering;
use App\Models\Course;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\Listing;
use App\Support\ProgramScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CourseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + ['studyProgramId' => ['sometimes', 'string', 'ulid']]);

        // studyProgramId: mata kuliah prodi itu ditambah mata kuliah umum (yang boleh dipakai prodi tersebut).
        $query = Course::with(['prerequisites', 'studyProgram'])->when($request->query('studyProgramId'), fn ($q, $v) => $q
            ->where(fn ($w) => $w->where('study_program_id', $v)->orWhereNull('study_program_id')));

        $page = Listing::search($query, ['code', 'name'], $request->query('q'))
            ->orderBy('code')
            ->paginate(Listing::perPage($request));

        return Listing::respond($page, fn (Course $c) => $this->item($c));
    }

    public function show(string $id): JsonResponse
    {
        return ApiResponse::success($this->item(Course::with(['prerequisites', 'studyProgram'])->findOrFail($id)));
    }

    public function store(Request $request): JsonResponse
    {
        $input = $this->validated($request);
        $programId = ProgramScope::forCreate($request->user(), array_key_exists('studyProgramId', $input), $input['studyProgramId'] ?? null);
        $input['studyProgramId'] = $programId;

        $course = DB::transaction(function () use ($input, $programId) {
            $course = Course::create(['code' => $input['code'], 'name' => $input['name'], 'credits' => $input['credits'], 'room_type' => $input['roomType'] ?? 'teori', 'study_program_id' => $programId]);
            $course->prerequisites()->sync($input['prerequisiteIds'] ?? []);

            return $course;
        });

        Audit::record('course.create', actor: $request->user(), request: $request, objectType: 'course', objectId: $course->id, new: $input);

        return ApiResponse::success($this->item($course->load(['prerequisites', 'studyProgram'])), 'Mata kuliah ditambahkan.', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $course = Course::with(['prerequisites', 'studyProgram'])->findOrFail($id);
        // Staf Prodi hanya mengubah mata kuliah prodinya; selain itu dijawab 404.
        ProgramScope::hideUnlessManageable($request->user(), $course->study_program_id);

        $input = $this->validated($request, $course);

        $changesProgram = array_key_exists('studyProgramId', $input) && $input['studyProgramId'] !== $course->study_program_id;
        if ($changesProgram) {
            // Memindahkan prodi pemilik hanya oleh lintas prodi, dan tidak boleh bila sudah dipakai prodi lain.
            if (ProgramScope::isProdiStaff($request->user())) {
                throw new AuthorizationException;
            }
            $this->assertNotUsedByOtherProgram($course, $input['studyProgramId']);
        }

        $old = $this->item($course);

        DB::transaction(function () use ($course, $input, $changesProgram) {
            $course->update(array_intersect_key($input, array_flip(['code', 'name', 'credits'])) + (isset($input['roomType']) ? ['room_type' => $input['roomType']] : []));

            if ($changesProgram) {
                $course->update(['study_program_id' => $input['studyProgramId']]);
            }

            if (array_key_exists('prerequisiteIds', $input)) {
                $course->prerequisites()->sync($input['prerequisiteIds']);
            }
        });

        $course->load(['prerequisites', 'studyProgram']);

        Audit::record('course.update', actor: $request->user(), request: $request, objectType: 'course', objectId: $course->id, old: $old, new: $this->item($course));

        return ApiResponse::success($this->item($course), 'Mata kuliah diperbarui.');
    }

    private function validated(Request $request, ?Course $current = null): array
    {
        $required = $current ? 'sometimes' : 'required';

        $input = $request->validate([
            'code' => [$required, 'string', 'regex:/^[A-Za-z0-9._-]{1,20}$/', Rule::unique('courses', 'code')->ignore($current?->id)],
            'name' => [$required, 'string', 'max:150'],
            'credits' => [$required, 'integer', 'min:1', 'max:8'],
            'roomType' => ['sometimes', Rule::in(['teori', 'lab'])],
            'studyProgramId' => ['sometimes', 'nullable', 'string', 'ulid', Rule::exists('study_programs', 'id')],
            'prerequisiteIds' => ['sometimes', 'array', 'max:10'],
            'prerequisiteIds.*' => ['string', 'ulid', 'distinct', Rule::exists('courses', 'id')],
        ]);

        if ($current && ! empty($input['prerequisiteIds']) && $this->makesCycle($current->id, $input['prerequisiteIds'])) {
            throw ValidationException::withMessages(['prerequisiteIds' => 'Prasyarat tidak boleh membentuk lingkaran, termasuk mata kuliah itu sendiri.']);
        }

        return $input;
    }

    /** Mata kuliah yang sudah punya kelas atau kurikulum prodi lain tidak boleh dipindah ke prodi yang berbeda. */
    private function assertNotUsedByOtherProgram(Course $course, ?string $newProgramId): void
    {
        if ($newProgramId === null) {
            return;
        }

        $inOtherClass = ClassOffering::where('course_id', $course->id)->where('study_program_id', '!=', $newProgramId)->exists();
        $inOtherCurriculum = DB::table('curriculum_courses')
            ->join('curricula', 'curricula.id', '=', 'curriculum_courses.curriculum_id')
            ->where('curriculum_courses.course_id', $course->id)
            ->where('curricula.study_program_id', '!=', $newProgramId)
            ->exists();

        if ($inOtherClass || $inOtherCurriculum) {
            throw ValidationException::withMessages(['studyProgramId' => 'Mata kuliah sudah dipakai oleh program studi lain.']);
        }
    }

    /** Apakah menjadikan $prerequisiteIds prasyarat dari $courseId membentuk siklus (termasuk diri sendiri). */
    private function makesCycle(string $courseId, array $prerequisiteIds): bool
    {
        $graph = DB::table('course_prerequisites')->get()->groupBy('course_id')
            ->map(fn ($rows) => $rows->pluck('prerequisite_id')->all())->all();

        $queue = $prerequisiteIds;
        $seen = [];

        while ($queue) {
            $node = array_pop($queue);

            if ($node === $courseId) {
                return true;
            }
            if (isset($seen[$node])) {
                continue;
            }

            $seen[$node] = true;
            array_push($queue, ...($graph[$node] ?? []));
        }

        return false;
    }

    private function item(Course $c): array
    {
        return [
            'id' => $c->id,
            'code' => $c->code,
            'name' => $c->name,
            'credits' => $c->credits,
            'roomType' => $c->room_type ?? 'teori',
            'studyProgramId' => $c->study_program_id,
            'studyProgramCode' => $c->studyProgram?->code,
            'prerequisiteIds' => $c->prerequisites->pluck('id')->sort()->values()->all(),
        ];
    }
}
