<?php

namespace App\Support;

/**
 * Skala nilai dan batas kelulusan. Satu tempat supaya KHS, prasyarat KRS, dan koreksi memakai angka yang sama.
 * Skala ini asumsi umum perguruan tinggi (A, AB, B, BC, C, D, E) dan perlu disetujui tim.
 */
class GradeScale
{
    /** Minimal nilai angka untuk tiap huruf, dari tertinggi. [batas bawah, huruf, bobot]. */
    private const BANDS = [
        [85, 'A', 4.0], [80, 'AB', 3.5], [70, 'B', 3.0], [65, 'BC', 2.5], [56, 'C', 2.0], [40, 'D', 1.0], [0, 'E', 0.0],
    ];

    /** Bobot minimal agar mata kuliah dianggap lulus (huruf D). */
    public const PASS_POINTS = 1.0;

    /** @return array{0: string, 1: float} [huruf, bobot] */
    public static function for(float $score): array
    {
        foreach (self::BANDS as [$min, $letter, $points]) {
            if ($score >= $min) {
                return [$letter, $points];
            }
        }

        return ['E', 0.0];
    }

    /**
     * Nilai akhir dari komponen: jumlah (nilai x bobot) / 100, dibulatkan dua desimal.
     *
     * @param  iterable<array{score: float|int|string, weight: int}>  $parts
     */
    public static function final(iterable $parts): float
    {
        $sum = 0.0;
        foreach ($parts as $p) {
            $sum += (float) $p['score'] * (int) $p['weight'];
        }

        return round($sum / 100, 2);
    }
}
