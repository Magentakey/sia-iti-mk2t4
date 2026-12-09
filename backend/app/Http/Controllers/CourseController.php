<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\Listing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CourseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules());

        $page = Listing::search(Course::with('prerequisites'), ['code', 'name'], $request->query('q'))
            ->orderBy('code')
            ->paginate(Listing::perPage($request));

        return Listing::respond($page, fn (Course $c) => $this->item($c));
    }

    public function show(string $id): JsonResponse
    {
        return ApiResponse::success($this->item(Course::with('prerequisites')->findOrFail($id)));
    }

    public function store(Request $request): JsonResponse
    {
        $input = $this->validated($request);
        $course = DB::transaction(function () use ($input) {
            $course = Course::create(['code' => $input['code'], 'name' => $input['name'], 'credits' => $input['credits']]);
            $course->prerequisites()->sync($input['prerequisiteIds'] ?? []);

            return $course;
        });

        Audit::record('course.create', actor: $request->user(), request: $request, objectType: 'course', objectId: $course->id, new: $input);

        return ApiResponse::success($this->item($course->load('prerequisites')), 'Mata kuliah ditambahkan.', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $course = Course::with('prerequisites')->findOrFail($id);
        $input = $this->validated($request, $course);

        $old = $this->item($course);

        DB::transaction(function () use ($course, $input) {
            $course->update(array_intersect_key($input, array_flip(['code', 'name', 'credits'])));

            if (array_key_exists('prerequisiteIds', $input)) {
                $course->prerequisites()->sync($input['prerequisiteIds']);
            }
        });

        $course->load('prerequisites');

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
            'prerequisiteIds' => ['sometimes', 'array', 'max:10'],
            'prerequisiteIds.*' => ['string', 'ulid', 'distinct', Rule::exists('courses', 'id')],
        ]);

        if ($current && ! empty($input['prerequisiteIds']) && $this->makesCycle($current->id, $input['prerequisiteIds'])) {
            throw ValidationException::withMessages(['prerequisiteIds' => 'Prasyarat tidak boleh membentuk lingkaran, termasuk mata kuliah itu sendiri.']);
        }

        return $input;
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
            'prerequisiteIds' => $c->prerequisites->pluck('id')->sort()->values()->all(),
        ];
    }
}
