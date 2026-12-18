<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Attendance;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\ExamExemption;
use App\Models\ExamSession;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\AttendanceStats;
use App\Support\Audit;
use App\Support\ExamNotice;
use App\Support\ProgramScope;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Daftar peserta ujian per kelas beserta keterangan presensi, dan izin ikut bagi yang presensinya kurang. Semua peserta
 * tampil; yang di bawah batas diblokir secara default tetapi bisa diizinkan Dosen pengampu, Staf Prodi (prodinya), atau
 * Staf Akademik. Presensi dihitung dari pertemuan yang sudah selesai saja (UTS tidak menghitung pertemuan 9 sampai 16).
 */
class ExamExemptionController extends Controller
{
    public function participants(Request $request, string $id, string $kind): JsonResponse
    {
        $this->kind($kind);
        $class = ClassOffering::with('course')->findOrFail($id);
        $user = $request->user();
        if ($user->role === Role::Dosen) {
            $proctor = ExamSession::where('class_id', $class->id)->where('kind', $kind)->where('proctor_id', $user->id)->exists();
            abort_unless($class->lecturer_id === $user->id || $proctor, 404);
        } else {
            ProgramScope::hideUnlessManageable($user, $class->study_program_id);
        }

        $ids = AttendanceStats::participantIds($class);
        $stats = AttendanceStats::summarize(ClassMeeting::where('class_id', $class->id)->get(), $ids->all());
        $exemptions = ExamExemption::with('grantor')->where('class_id', $class->id)->where('kind', $kind)->get()->keyBy('student_id');
        $rows = User::whereIn('id', $ids)->orderBy('name')->get(['id', 'name', 'identity_number'])
            ->map(fn (User $u) => $this->row($u, $stats[$u->id], $exemptions->get($u->id)))->values();

        return ApiResponse::success([
            'classId' => $class->id, 'courseCode' => $class->course?->code, 'courseName' => $class->course?->name, 'className' => $class->name,
            'kind' => $kind, 'minPercent' => Attendance::MIN_PERCENT,
            'canGrant' => $this->mayGrant($user, $class),
            'belowCount' => $rows->whereIn('status', ['kurang', 'dispensasi'])->count(),
            'blockedCount' => $rows->where('status', 'kurang')->count(),
            'participants' => $rows,
        ]);
    }

    public function grant(Request $request, string $id, string $kind, string $studentId): JsonResponse
    {
        $this->kind($kind);
        $input = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);

        return DB::transaction(function () use ($request, $id, $kind, $studentId, $input) {
            $class = $this->manageable($request, $id);
            if ($class->period?->status === 'selesai') {
                return ApiResponse::error('Periode sudah selesai, izin ujian tidak bisa diubah.', 409, 'period_closed');
            }
            $stat = $this->statFor($class, $studentId);
            if ($stat['percent'] === null || $stat['percent'] >= Attendance::MIN_PERCENT) {
                throw ValidationException::withMessages(['studentId' => 'Mahasiswa memenuhi syarat presensi, tidak perlu izin khusus.']);
            }

            $existing = ExamExemption::where(['class_id' => $class->id, 'student_id' => $studentId, 'kind' => $kind])->lockForUpdate()->first();
            if ($existing !== null && $existing->reason === $input['reason']) {
                return ApiResponse::success(null, 'Tidak ada perubahan.');
            }
            $ex = $existing ?? new ExamExemption(['class_id' => $class->id, 'student_id' => $studentId, 'kind' => $kind]);
            $ex->fill(['reason' => $input['reason'], 'granted_by' => $request->user()->id])->save();
            if ($existing === null) {
                ExamNotice::exemption($class, $kind, $studentId, true);
            }
            Audit::record(
                'exam.exemption.set', actor: $request->user(), request: $request, objectType: 'exam_exemption', objectId: $ex->id,
                old: $existing ? ['reason' => $existing->reason] : null,
                new: ['reason' => $ex->reason, 'classId' => $class->id, 'studentId' => $studentId, 'kind' => $kind, 'percent' => $stat['percent']],
            );

            return ApiResponse::success(null, 'Mahasiswa diizinkan mengikuti ujian.', $existing === null ? 201 : 200);
        });
    }

    public function revoke(Request $request, string $id, string $kind, string $studentId): JsonResponse
    {
        $this->kind($kind);

        return DB::transaction(function () use ($request, $id, $kind, $studentId) {
            $class = $this->manageable($request, $id);
            if ($class->period?->status === 'selesai') {
                return ApiResponse::error('Periode sudah selesai, izin ujian tidak bisa diubah.', 409, 'period_closed');
            }
            $ex = ExamExemption::where(['class_id' => $class->id, 'student_id' => $studentId, 'kind' => $kind])->lockForUpdate()->firstOrFail();
            $ex->delete();
            ExamNotice::exemption($class, $kind, $studentId, false);
            Audit::record(
                'exam.exemption.delete', actor: $request->user(), request: $request, objectType: 'exam_exemption', objectId: $ex->id,
                old: ['reason' => $ex->reason, 'classId' => $class->id, 'studentId' => $studentId, 'kind' => $kind],
            );

            return ApiResponse::success(null, 'Izin dicabut, mahasiswa kembali diblokir sesuai presensinya.');
        });
    }

    private function kind(string $kind): void
    {
        abort_unless(in_array($kind, ExamSession::KINDS, true), 404);
    }

    /** Dosen pengampu, Staf Prodi (prodinya), atau Staf Akademik; di luar itu dijawab 404. */
    private function mayGrant(User $user, ClassOffering $class): bool
    {
        return match ($user->role) {
            Role::Dosen => $class->lecturer_id === $user->id,
            Role::StafAkademik => true,
            Role::StafProdi => ProgramScope::canManage($user, $class->study_program_id),
            default => false,
        };
    }

    private function manageable(Request $request, string $id): ClassOffering
    {
        $class = ClassOffering::with(['course', 'period'])->whereKey($id)->lockForUpdate()->firstOrFail();
        if (! $this->mayGrant($request->user(), $class)) {
            throw new ModelNotFoundException;
        }

        return $class;
    }

    /** Rekap satu peserta; bukan peserta kelas dijawab 404. */
    private function statFor(ClassOffering $class, string $studentId): array
    {
        abort_unless(AttendanceStats::participantIds($class)->contains($studentId), 404);

        return AttendanceStats::summarize(ClassMeeting::where('class_id', $class->id)->get(), [$studentId])[$studentId];
    }

    private function row(User $u, array $stat, ?ExamExemption $ex): array
    {
        $below = $stat['percent'] !== null && $stat['percent'] < Attendance::MIN_PERCENT;
        $status = match (true) {
            $stat['percent'] === null => 'belum_dinilai',
            ! $below => 'memenuhi',
            $ex !== null => 'dispensasi',
            default => 'kurang',
        };

        return [
            'studentId' => $u->id, 'name' => $u->name, 'identity' => $u->identity_number,
            'hadir' => $stat['hadir'], 'izin' => $stat['izin'], 'sakit' => $stat['sakit'], 'alpa' => $stat['alpa'],
            'meetingsCounted' => $stat['total'], 'attendancePercent' => $stat['percent'],
            'belowMinimum' => $below, 'exempt' => $ex !== null, 'allowed' => ! $below || $ex !== null, 'status' => $status,
            'exemption' => $ex === null ? null : ['reason' => $ex->reason, 'grantedBy' => $ex->grantor?->name, 'grantedAt' => $ex->updated_at?->toIso8601String()],
        ];
    }
}
