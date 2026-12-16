<?php

namespace App\Support;

use App\Models\AcademicPeriod;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;

/**
 * Seluruh pertemuan satu periode lintas prodi. Pertemuan nyata (terjadwal, dipindah, pengganti) didahulukan; kelas yang
 * pertemuannya belum dibuat memakai pola slot mingguan. Hanya membaca.
 */
class AcademicTimetable
{
    /** @return array<int,array<string,mixed>> urut tanggal dan jam, tiap baris memuat daftar bentrok */
    public static function build(AcademicPeriod $period): array
    {
        $classes = ClassOffering::with(['course', 'lecturer', 'studyProgram', 'schedules.room'])->where('period_id', $period->id)->get();
        $meetings = ClassMeeting::with('room')->whereIn('class_id', $classes->pluck('id'))->get()->groupBy('class_id');
        $hasRange = $period->class_start_at !== null && $period->class_end_at !== null;
        $off = $hasRange ? LearningSchedule::offDates($period) : [];

        $items = [];
        foreach ($classes as $c) {
            $rows = $meetings->get($c->id, collect())->keyBy('number');
            $base = [
                'classId' => $c->id, 'className' => $c->name, 'courseCode' => $c->course?->code, 'courseName' => $c->course?->name,
                'programId' => $c->study_program_id, 'programCode' => $c->studyProgram?->code,
                'lecturerId' => $c->lecturer_id, 'lecturerName' => $c->lecturer?->name,
            ];
            foreach ($rows as $m) {
                // Baris lama tanpa ruang memakai ruang slot pada hari dan jam yang sama.
                $room = $m->room ?? $c->schedules->first(fn ($s) => $s->day === $m->meeting_date->dayOfWeekIso && $s->start_minute === $m->start_minute)?->room;
                $items[] = $base + [
                    'number' => $m->number, 'date' => $m->meeting_date->format('Y-m-d'),
                    'startTime' => ClassSchedule::clock($m->start_minute), 'endTime' => ClassSchedule::clock($m->end_minute),
                    'roomId' => $room?->id, 'roomCode' => $room?->code, 'examType' => $m->exam_type,
                    'cancelled' => $m->cancelled_at !== null, 'movedFromDate' => $m->original_date?->format('Y-m-d'),
                ];
            }
            // Kelas yang sudah punya pertemuan terjadwal: nomor tanpa baris memang tidak ada.
            if (! $hasRange || $rows->contains('is_planned', true)) {
                continue;
            }
            $pattern = array_slice(LearningSchedule::occurrences($period, $c->schedules, $off), 0, ClassMeeting::MAX_PER_CLASS);
            foreach ($pattern as $i => [$date, , $slot]) {
                if ($rows->has($i + 1)) {
                    continue;
                }
                $items[] = $base + [
                    'number' => $i + 1, 'date' => $date,
                    'startTime' => ClassSchedule::clock($slot->start_minute), 'endTime' => ClassSchedule::clock($slot->end_minute),
                    'roomId' => $slot->room_id, 'roomCode' => $slot->room?->code, 'examType' => null,
                    'cancelled' => false, 'movedFromDate' => null,
                ];
            }
        }
        usort($items, fn ($a, $b) => [$a['date'], $a['startTime'], $a['courseCode'], $a['className']] <=> [$b['date'], $b['startTime'], $b['courseCode'], $b['className']]);

        return self::markClashes($items);
    }

    /** Bentrok: tanggal sama, waktu beririsan, kelas berbeda, dan ruang atau dosen sama. */
    private static function markClashes(array $items): array
    {
        $byDate = [];
        foreach ($items as $i => $item) {
            $items[$i]['clashes'] = [];
            if (! $item['cancelled']) {
                $byDate[$item['date']][] = $i;
            }
        }
        foreach ($byDate as $ids) {
            foreach ($ids as $x => $i) {
                foreach (array_slice($ids, $x + 1) as $j) {
                    [$a, $b] = [$items[$i], $items[$j]];
                    if ($a['classId'] === $b['classId'] || $a['startTime'] >= $b['endTime'] || $b['startTime'] >= $a['endTime']) {
                        continue;
                    }
                    $types = array_keys(array_filter([
                        'ruang' => $a['roomId'] !== null && $a['roomId'] === $b['roomId'],
                        'dosen' => $a['lecturerId'] !== null && $a['lecturerId'] === $b['lecturerId'],
                    ]));
                    if ($types !== []) {
                        $items[$i]['clashes'][] = ['types' => $types, 'courseCode' => $b['courseCode'], 'className' => $b['className']];
                        $items[$j]['clashes'][] = ['types' => $types, 'courseCode' => $a['courseCode'], 'className' => $a['className']];
                    }
                }
            }
        }

        return $items;
    }
}
