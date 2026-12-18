<?php

namespace App\Support;

use App\Models\ClassGrade;
use App\Models\GradeComponent;
use App\Models\GradeDeferral;
use App\Models\GradeScore;

/** Hitung dan terbitkan nilai akhir satu mahasiswa dari nilai mentahnya (komponen kosong dihitung 0). */
class GradeFinalizer
{
    /** @return array{0: float, 1: string, 2: float} [nilai akhir, huruf, bobot] */
    public static function compute(string $classId, string $studentId): array
    {
        $components = GradeComponent::where('class_id', $classId)->get();
        $scores = GradeScore::whereIn('component_id', $components->pluck('id'))->where('student_id', $studentId)->pluck('score', 'component_id');
        $final = GradeScale::final($components->map(fn ($c) => ['score' => $scores[$c->id] ?? 0, 'weight' => $c->weight]));
        [$letter, $points] = GradeScale::for($final);

        return [$final, $letter, $points];
    }

    /** Buat nilai akhir untuk mahasiswa bernilai tunda dan tutup nilai tunda-nya. $outcome: selesai | kedaluwarsa. */
    public static function finalize(string $classId, string $studentId, string $outcome): ClassGrade
    {
        [$final, $letter, $points] = self::compute($classId, $studentId);
        $grade = ClassGrade::create(['class_id' => $classId, 'student_id' => $studentId, 'final_score' => $final, 'letter' => $letter, 'points' => $points]);
        GradeDeferral::where('class_id', $classId)->where('student_id', $studentId)->whereNull('resolved_at')
            ->update(['resolved_at' => now(), 'outcome' => $outcome]);

        return $grade;
    }
}
