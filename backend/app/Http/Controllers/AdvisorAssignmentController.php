<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AdvisorAssignment;
use App\Models\User;
use App\Support\AcademicRelations;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\Listing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Penugasan Dosen PA. Staf Prodi hanya melihat dan mengubah mahasiswa prodinya sendiri (I-02);
 * Staf Akademik dan Admin lintas prodi. Penugasan tidak dihapus, hanya diakhiri (riwayat).
 */
class AdvisorAssignmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + [
            'status' => ['sometimes', Rule::in(['aktif', 'selesai', 'semua'])],
            'studentId' => ['sometimes', 'string'],
            'lecturerId' => ['sometimes', 'string'],
        ]);

        $query = $this->scoped($request)->with(['student', 'lecturer'])->orderByDesc('started_at')->orderByDesc('id');

        match ($request->query('status', 'aktif')) {
            'aktif' => $query->whereNull('ended_at'),
            'selesai' => $query->whereNotNull('ended_at'),
            default => null,
        };
        foreach (['studentId' => 'student_id', 'lecturerId' => 'lecturer_id'] as $param => $column) {
            if ($request->query($param)) {
                $query->where($column, $request->query($param));
            }
        }
        if ($term = $request->query('q')) {
            $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';
            $query->where(fn (Builder $q) => $q
                ->whereHas('student', fn (Builder $s) => $s->whereRaw("LOWER(name) LIKE ? ESCAPE '\\'", [$like]))
                ->orWhereHas('lecturer', fn (Builder $l) => $l->whereRaw("LOWER(name) LIKE ? ESCAPE '\\'", [$like])));
        }

        return Listing::respond($query->paginate(Listing::perPage($request)), fn (AdvisorAssignment $a) => $this->item($a));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'studentId' => ['required', 'string'],
            'lecturerId' => ['required', 'string'],
        ]);

        $student = User::find($data['studentId']);
        // Mahasiswa di luar prodi Staf Prodi dijawab sama seperti tidak ada (tidak membocorkan keberadaannya).
        if (! $student || $student->role !== Role::Mahasiswa || $student->status !== 'aktif' || ! $this->inScope($request, $student)) {
            throw ValidationException::withMessages(['studentId' => 'Mahasiswa aktif tidak ditemukan.']);
        }

        $lecturer = AcademicRelations::assertLecturer(User::find($data['lecturerId']), 'lecturerId');
        if ($lecturer->study_program_id !== $student->study_program_id) {
            throw ValidationException::withMessages(['lecturerId' => 'Dosen PA harus dari program studi yang sama dengan mahasiswa.']);
        }

        [$assignment, $previousLecturerId] = DB::transaction(function () use ($request, $student, $lecturer) {
            AcademicRelations::lock($lecturer);
            AcademicRelations::assertCanAdvise($lecturer);

            $current = AdvisorAssignment::where('student_id', $student->id)->whereNull('ended_at')->lockForUpdate()->first();
            if ($current?->lecturer_id === $lecturer->id) {
                throw ValidationException::withMessages(['lecturerId' => 'Dosen ini sudah menjadi Dosen PA mahasiswa tersebut.']);
            }
            $current?->update(['ended_at' => now()]);

            $new = AdvisorAssignment::create([
                'student_id' => $student->id,
                'lecturer_id' => $lecturer->id,
                'assigned_by' => $request->user()->id,
                'started_at' => now(),
            ]);

            return [$new, $current?->lecturer_id];
        });

        Audit::record('advisor.assign', actor: $request->user(), request: $request, objectType: 'advisor_assignment', objectId: $assignment->id,
            old: ['lecturerId' => $previousLecturerId], new: ['studentId' => $student->id, 'lecturerId' => $lecturer->id]);

        return ApiResponse::success($this->item($assignment->load(['student', 'lecturer'])), 'Dosen PA ditetapkan.', 201);
    }

    public function end(Request $request, string $id): JsonResponse
    {
        $assignment = $this->scoped($request)->findOrFail($id);

        if ($assignment->ended_at !== null) {
            return ApiResponse::error('Penugasan sudah berakhir.', 409, 'conflict');
        }

        $assignment->update(['ended_at' => now()]);

        Audit::record('advisor.end', actor: $request->user(), request: $request, objectType: 'advisor_assignment', objectId: $assignment->id,
            old: ['lecturerId' => $assignment->lecturer_id], new: ['endedAt' => $assignment->ended_at->toIso8601String()]);

        return ApiResponse::success($this->item($assignment->load(['student', 'lecturer'])), 'Penugasan Dosen PA diakhiri.');
    }

    /** Staf Prodi dibatasi ke mahasiswa prodinya sendiri; role lain yang berizin melihat semua. */
    private function scoped(Request $request): Builder
    {
        $query = AdvisorAssignment::query();
        $user = $request->user();

        if ($user->role === Role::StafProdi) {
            $query->whereHas('student', fn (Builder $s) => $s->where('study_program_id', $user->study_program_id));
        }

        return $query;
    }

    private function inScope(Request $request, User $student): bool
    {
        $user = $request->user();

        return $user->role !== Role::StafProdi || ($user->study_program_id !== null && $user->study_program_id === $student->study_program_id);
    }

    private function item(AdvisorAssignment $a): array
    {
        return [
            'id' => $a->id,
            'studentId' => $a->student_id,
            'studentName' => $a->student?->name,
            'studentIdentityNumber' => $a->student?->identity_number,
            'lecturerId' => $a->lecturer_id,
            'lecturerName' => $a->lecturer?->name,
            'startedAt' => $a->started_at?->toIso8601String(),
            'endedAt' => $a->ended_at?->toIso8601String(),
        ];
    }
}
