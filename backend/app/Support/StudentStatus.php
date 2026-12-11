<?php

namespace App\Support;

use App\Models\AcademicPeriod;
use App\Models\StudentStatusRequest;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;

/** Status semester mahasiswa dari pengajuan cuti yang sudah disetujui Dekan. Dihitung dari data, tidak disimpan ganda. */
class StudentStatus
{
    public static function onLeave(User|string $student, AcademicPeriod|string $period): bool
    {
        return StudentStatusRequest::where('student_id', $student instanceof User ? $student->id : $student)
            ->where('period_id', $period instanceof AcademicPeriod ? $period->id : $period)
            ->where('type', 'cuti')->where('status', 'disetujui')->exists();
    }

    public static function leaveCount(string $studentId): int
    {
        return StudentStatusRequest::where('student_id', $studentId)->where('type', 'cuti')->where('status', 'disetujui')->count();
    }

    /** KRS ditolak server selama mahasiswa cuti pada periode itu. */
    public static function assertNotOnLeave(User $student, AcademicPeriod $period): void
    {
        if (self::onLeave($student, $period)) {
            throw new HttpResponseException(ApiResponse::error('Anda sedang cuti akademik pada periode ini, KRS tidak bisa diisi atau diajukan.', 409, 'on_leave'));
        }
    }
}
