<?php

namespace App\Http\Controllers;

use App\Models\StudyProgram;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\Listing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StudyProgramController extends Controller
{
    private const FIELDS = ['code', 'name'];

    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules());

        $page = Listing::search(StudyProgram::query()->with('head'), ['code', 'name'], $request->query('q'))
            ->orderBy('code')
            ->paginate(Listing::perPage($request));

        return Listing::respond($page, fn (StudyProgram $p) => $this->item($p));
    }

    public function show(string $id): JsonResponse
    {
        return ApiResponse::success($this->item(StudyProgram::with('head')->findOrFail($id)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $program = StudyProgram::create($data);

        Audit::record('study_program.create', actor: $request->user(), request: $request, objectType: 'study_program', objectId: $program->id, new: $data);

        return ApiResponse::success($this->item($program), 'Program studi ditambahkan.', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $program = StudyProgram::findOrFail($id);
        $data = $this->validated($request, $program);
        $old = $program->only(self::FIELDS);

        $program->update($data);

        Audit::record('study_program.update', actor: $request->user(), request: $request, objectType: 'study_program', objectId: $program->id, old: $old, new: $program->only(self::FIELDS));

        return ApiResponse::success($this->item($program), 'Program studi diperbarui.');
    }

    private function validated(Request $request, ?StudyProgram $current = null): array
    {
        $required = $current ? 'sometimes' : 'required';

        return $request->validate([
            'code' => [$required, 'string', 'regex:/^[A-Za-z0-9_-]{1,20}$/', Rule::unique('study_programs', 'code')->ignore($current?->id)],
            'name' => [$required, 'string', 'max:150'],
        ]);
    }

    public static function itemOf(StudyProgram $p): array
    {
        return (new self)->item($p);
    }

    private function item(StudyProgram $p): array
    {
        return ['id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'headId' => $p->head_id, 'headName' => $p->head?->name];
    }
}
