<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\ClassGrade;
use App\Models\GradeCorrection;
use App\Models\StudyProgram;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\GradeScale;
use App\Support\Listing;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Koreksi nilai setelah kunci (BR-11, R-02, E-02): Staf Akademik mengajukan dengan alasan, Kaprodi prodi kelas
 * memutuskan. Dosen pengampu kelas tidak bisa memutuskan koreksi nilai kelasnya sendiri.
 */
class GradeCorrectionController extends Controller
{
    private const STATUSES = ['diajukan', 'disetujui', 'ditolak'];

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'classId' => ['required', 'string', 'ulid'],
            'studentId' => ['required', 'string', 'ulid'],
            'newScore' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $grade = ClassGrade::where('class_id', $input['classId'])->where('student_id', $input['studentId'])->first();
        if ($grade === null) {
            throw ValidationException::withMessages(['studentId' => 'Nilai akhir mahasiswa pada kelas ini belum ada (kelas belum dikunci atau bukan peserta).']);
        }
        if (round((float) $input['newScore'], 2) === round((float) $grade->final_score, 2)) {
            throw ValidationException::withMessages(['newScore' => 'Nilai baru sama dengan nilai sekarang.']);
        }

        try {
            $correction = DB::transaction(function () use ($request, $input, $grade) {
                $c = GradeCorrection::create([
                    'class_grade_id' => $grade->id, 'requested_by' => $request->user()->id, 'reason' => trim($input['reason']),
                    'old_final_score' => $grade->final_score, 'new_final_score' => $input['newScore'],
                ])->refresh();
                Audit::record(
                    'grade.correction.request', actor: $request->user(), request: $request, objectType: 'grade_correction', objectId: $c->id,
                    new: ['classId' => $grade->class_id, 'studentId' => $grade->student_id, 'old' => (float) $grade->final_score, 'new' => (float) $input['newScore']],
                    reason: trim($input['reason']),
                );

                return $c;
            });
        } catch (UniqueConstraintViolationException) {
            return ApiResponse::error('Sudah ada koreksi yang menunggu keputusan untuk nilai ini.', 409, 'correction_pending');
        }

        return ApiResponse::success($this->item($correction->load($this->with()), $request->user()), 'Koreksi diajukan ke Kaprodi.', 201);
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + [
            'status' => ['sometimes', 'string', 'in:'.implode(',', self::STATUSES)],
            'needsAction' => ['sometimes', 'boolean'],
        ]);
        $user = $request->user();

        $query = GradeCorrection::with($this->with())->latest('created_at');
        if ($user->role === Role::Dosen) {
            // Dosen melihat koreksi untuk prodi yang ia pimpin saja.
            $query->whereHas('classGrade.classOffering', fn ($q) => $q->whereIn('study_program_id', StudyProgram::where('head_id', $user->id)->select('id')));
        }
        $query->when($request->query('status'), fn ($q, $v) => $q->where('status', $v));
        if ($request->boolean('needsAction')) {
            $query->where('status', 'diajukan')->whereDoesntHave('classGrade.classOffering', fn ($q) => $q->where('lecturer_id', $user->id));
            if ($user->role !== Role::Dosen) {
                $query->whereRaw('1 = 0');
            }
        }

        $page = $query->paginate(Listing::perPage($request));

        return Listing::respond($page, fn (GradeCorrection $c) => $this->item($c, $user));
    }

    public function decision(Request $request, string $id): JsonResponse
    {
        $input = $request->validate([
            'decision' => ['required', 'string', 'in:setuju,tolak'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        $note = isset($input['note']) ? trim($input['note']) : null;
        if ($input['decision'] === 'tolak' && ($note === null || $note === '')) {
            throw ValidationException::withMessages(['note' => 'Alasan penolakan wajib diisi.']);
        }

        return DB::transaction(function () use ($request, $id, $input, $note) {
            $correction = GradeCorrection::whereKey($id)->lockForUpdate()->firstOrFail();
            $grade = ClassGrade::whereKey($correction->class_grade_id)->lockForUpdate()->firstOrFail();
            $class = $grade->classOffering;

            // Hanya Kaprodi prodi kelas; yang lain dijawab 404.
            if (! StudyProgram::where('id', $class->study_program_id)->where('head_id', $request->user()->id)->exists()) {
                abort(404);
            }
            if ($class->lecturer_id === $request->user()->id) {
                return ApiResponse::error('Pengampu kelas tidak dapat memutuskan koreksi nilai kelasnya sendiri.', 403, 'forbidden');
            }
            if ($correction->status !== 'diajukan') {
                return ApiResponse::error('Koreksi sudah diputuskan.', 409, 'invalid_status');
            }

            $approve = $input['decision'] === 'setuju';
            if ($approve) {
                [$letter, $points] = GradeScale::for((float) $correction->new_final_score);
                $grade->update(['final_score' => $correction->new_final_score, 'letter' => $letter, 'points' => $points]);
            }
            $correction->update([
                'status' => $approve ? 'disetujui' : 'ditolak', 'decided_by' => $request->user()->id,
                'decided_at' => now(), 'decision_note' => $note ?: null,
            ]);

            Audit::record(
                'grade.correction.decision', actor: $request->user(), request: $request, objectType: 'grade_correction', objectId: $correction->id,
                old: ['status' => 'diajukan', 'finalScore' => (float) $correction->old_final_score],
                new: ['status' => $correction->status, 'finalScore' => $approve ? (float) $correction->new_final_score : (float) $correction->old_final_score],
                reason: $note ?: null,
            );

            return ApiResponse::success($this->item($correction->refresh()->load($this->with()), $request->user()), $approve ? 'Koreksi disetujui.' : 'Koreksi ditolak.');
        });
    }

    private function with(): array
    {
        return ['classGrade.classOffering.course', 'classGrade.student', 'requester', 'decider'];
    }

    private function item(GradeCorrection $c, $viewer): array
    {
        $g = $c->classGrade;
        $class = $g->classOffering;
        $isHead = $viewer->role === Role::Dosen && StudyProgram::where('id', $class->study_program_id)->where('head_id', $viewer->id)->exists();

        return [
            'id' => $c->id,
            'status' => $c->status,
            'classId' => $class->id,
            'courseCode' => $class->course?->code,
            'courseName' => $class->course?->name,
            'className' => $class->name,
            'studyProgramId' => $class->study_program_id,
            'studentId' => $g->student_id,
            'studentName' => $g->student?->name,
            'studentIdentity' => $g->student?->identity_number,
            'oldFinalScore' => (float) $c->old_final_score,
            'oldLetter' => GradeScale::for((float) $c->old_final_score)[0],
            'newFinalScore' => (float) $c->new_final_score,
            'newLetter' => GradeScale::for((float) $c->new_final_score)[0],
            'reason' => $c->reason,
            'requestedByName' => $c->requester?->name,
            'createdAt' => $c->created_at?->toIso8601String(),
            'decidedByName' => $c->decider?->name,
            'decidedAt' => $c->decided_at?->toIso8601String(),
            'decisionNote' => $c->decision_note,
            'canDecide' => $c->status === 'diajukan' && $isHead && $class->lecturer_id !== $viewer->id,
        ];
    }
}
