<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Kelas yang menjadi kewajiban EDOM mahasiswa: hanya kelas di KRS periode aktif yang sudah disetujui penuh.
 * Dipakai bersama oleh halaman EDOM, penahanan nilai (Transcript), beranda, dan kelayakan surat.
 */
class EvaluationRules
{
    /** @return array<int, string> id kelas; kosong bila KRS periode aktif belum disetujui atau tidak ada periode aktif */
    public static function classIds(string $studentId): array
    {
        return DB::table('krs_items as i')
            ->join('krs', 'krs.id', '=', 'i.krs_id')
            ->join('academic_periods as p', 'p.id', '=', 'krs.period_id')
            ->where('krs.student_id', $studentId)
            ->where('krs.status', 'disetujui')
            ->where('p.status', 'aktif')
            ->pluck('i.class_id')->all();
    }

    /** Status KRS mahasiswa pada periode aktif; null bila belum ada. */
    public static function krsStatus(string $studentId): ?string
    {
        return self::currentKrs($studentId)->value('krs.status');
    }

    /** Apakah kelas ada di KRS periode aktif, apa pun statusnya. */
    public static function inCurrentKrs(string $studentId, string $classId): bool
    {
        return self::currentKrs($studentId)->join('krs_items as i', 'i.krs_id', '=', 'krs.id')->where('i.class_id', $classId)->exists();
    }

    private static function currentKrs(string $studentId): Builder
    {
        return DB::table('krs')->join('academic_periods as p', 'p.id', '=', 'krs.period_id')
            ->where('krs.student_id', $studentId)->where('p.status', 'aktif');
    }
}
