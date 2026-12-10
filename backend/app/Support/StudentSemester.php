<?php

namespace App\Support;

use App\Models\AcademicPeriod;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Semester berjalan mahasiswa pada sebuah periode, dari angkatan (tahun masuk) dan periode. Angkatan 2024 pada
 * 2026/2027 ganjil: (2026-2024)*2+1 = 5. Tanpa angkatan hasilnya null dan batas semester tidak diterapkan
 * (server tidak bisa menebak). Batas semester mata kuliah diambil dari kurikulum aktif prodi mahasiswa.
 */
class StudentSemester
{
    public static function for(User $student, AcademicPeriod $period): ?int
    {
        if ($student->entry_year === null || ! preg_match('/^(\d{4})\//', (string) $period->academic_year, $m)) {
            return null;
        }
        $n = ((int) $m[1] - (int) $student->entry_year) * 2 + ($period->semester === 'genap' ? 2 : 1);

        return max(1, $n);
    }

    /** @return array<string, int> course_id => semester terendah menurut kurikulum aktif prodi */
    public static function minSemesters(?string $studyProgramId): array
    {
        if ($studyProgramId === null) {
            return [];
        }

        return DB::table('curriculum_courses as cc')
            ->join('curricula as c', 'c.id', '=', 'cc.curriculum_id')
            ->where('c.study_program_id', $studyProgramId)->where('c.status', 'aktif')
            ->groupBy('cc.course_id')->selectRaw('cc.course_id, MIN(cc.semester) as semester')
            ->pluck('semester', 'course_id')->map(fn ($v) => (int) $v)->all();
    }
}
