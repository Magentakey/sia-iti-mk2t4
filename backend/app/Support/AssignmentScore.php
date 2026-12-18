<?php

namespace App\Support;

use App\Models\AssignmentSubmission;
use App\Models\ClassAssignment;
use App\Models\ClassOffering;

/**
 * Nilai tugas per Mahasiswa: jumlah (nilai x bobot) / jumlah bobot. Tugas berbobot 0 diabaikan.
 * Tidak mengumpulkan dan sudah tertutup dihitung 0. Belum dinilai atau masih terbuka belum dihitung (sementara).
 */
class AssignmentScore
{
    /** @return list<array{studentId: string, score: float|null, provisional: bool}> */
    public static function forClass(ClassOffering $class): array
    {
        $tasks = ClassAssignment::where('class_id', $class->id)->get();
        $subs = AssignmentSubmission::whereIn('assignment_id', $tasks->pluck('id'))->get()
            ->keyBy(fn ($s) => "{$s->assignment_id}:{$s->student_id}");

        return AttendanceStats::participantIds($class)->map(function (string $studentId) use ($tasks, $subs) {
            $sum = 0;
            $weights = 0;
            $provisional = false;
            foreach ($tasks as $task) {
                if ($task->weight === 0) {
                    continue; // bobot 0: tidak masuk nilai komponen tugas dan tidak membuatnya sementara
                }
                $s = $subs->get("{$task->id}:{$studentId}");
                $closed = ! $task->allow_late && now()->gt($task->due_at);
                if ($s?->graded_at) {
                    $score = $s->score;
                } elseif (! $s && $closed) {
                    $score = 0;
                } else {
                    $provisional = true;

                    continue;
                }
                $sum += $score * $task->weight;
                $weights += $task->weight;
            }

            return ['studentId' => $studentId, 'score' => $weights ? round($sum / $weights, 2) : null, 'provisional' => $provisional];
        })->values()->all();
    }
}
