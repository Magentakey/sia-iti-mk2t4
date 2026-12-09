<?php

namespace App\Http\Controllers;

use App\Models\StudyProgram;
use App\Models\User;
use App\Support\AcademicRelations;
use App\Support\ApiResponse;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Penetapan Kaprodi. Hanya lewat endpoint ini, tidak lewat PATCH program studi (E-02, BR-16). */
class StudyProgramHeadController extends Controller
{
    public function update(Request $request, string $id): JsonResponse
    {
        $program = StudyProgram::findOrFail($id);
        $data = $request->validate(['lecturerId' => ['present', 'nullable', 'string']]);
        $oldHead = $program->head_id;

        DB::transaction(function () use ($program, $data) {
            if ($data['lecturerId'] === null) {
                $program->forceFill(['head_id' => null])->save();

                return;
            }

            $lecturer = AcademicRelations::assertLecturer(User::find($data['lecturerId']), 'lecturerId');
            AcademicRelations::lock($lecturer);
            AcademicRelations::assertCanBeHead($lecturer, $program);

            $program->forceFill(['head_id' => $lecturer->id])->save();
        });

        Audit::record('study_program.head_set', actor: $request->user(), request: $request, objectType: 'study_program', objectId: $program->id, old: ['headId' => $oldHead], new: ['headId' => $program->head_id]);

        return ApiResponse::success(StudyProgramController::itemOf($program->load('head')), 'Kaprodi diperbarui.');
    }
}
