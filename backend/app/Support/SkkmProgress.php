<?php

namespace App\Support;

use App\Models\SkkmRule;
use App\Models\StudentActivity;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Progres poin SKKM banyak mahasiswa sekaligus (v1.76.0): poin disetujui, jumlah pengajuan menunggu, minimal menurut
 * aturan Staf PKA, dan sisanya. Aturan dan poin dimuat sekali supaya rekap tidak melakukan query per mahasiswa.
 */
class SkkmProgress
{
    /**
     * @param  Collection<int, User>  $students
     * @return array<string, array{points:int, pending:int, minPoints:int, remaining:int, met:bool}> dikunci id mahasiswa
     */
    public static function for(Collection $students): array
    {
        $ids = $students->pluck('id')->all();
        $points = StudentActivity::whereIn('student_id', $ids)->where('status', 'disetujui')->groupBy('student_id')
            ->selectRaw('student_id, SUM(points) AS total')->pluck('total', 'student_id');
        $pending = StudentActivity::whereIn('student_id', $ids)->where('status', 'diajukan')->groupBy('student_id')
            ->selectRaw('student_id, COUNT(*) AS total')->pluck('total', 'student_id');
        $rules = SkkmRule::query()->get();
        $fallback = (int) config('activities.min_points');

        $out = [];
        foreach ($students as $s) {
            $min = SkkmRule::pick($rules, $s)?->min_points ?? $fallback;
            $total = (int) ($points[$s->id] ?? 0);
            $out[$s->id] = [
                'points' => $total, 'pending' => (int) ($pending[$s->id] ?? 0), 'minPoints' => $min,
                'remaining' => max(0, $min - $total), 'met' => $total >= $min,
            ];
        }

        return $out;
    }
}
