<?php

namespace App\Support;

use App\Models\AcademicEvent;
use App\Models\AcademicPeriod;
use App\Models\ClassMeeting;
use App\Models\ClassSchedule;
use Illuminate\Support\Collection;

/**
 * Jadwal pembelajaran: rencana pertemuan 1 sampai 16 per kelas, dihitung dari slot mingguan, rentang perkuliahan
 * periode, dan kalender akademik (libur dan cuti bersama dilewati tanpa menghabiskan nomor). Dipakai API jadwal,
 * detail pertemuan, komentar, dan pengingat.
 */
class LearningSchedule
{
    /** @return array<string,bool> tanggal (Y-m-d) yang tidak ada perkuliahan pada rentang perkuliahan periode */
    public static function offDates(AcademicPeriod $period): array
    {
        $start = $period->class_start_at->copy()->startOfDay();
        $end = $period->class_end_at->copy()->startOfDay();
        $off = [];
        foreach (AcademicEvent::whereIn('kind', AcademicEvent::NO_CLASS)->where('end_date', '>=', $start->toDateString())->where('start_date', '<=', $end->toDateString())->get() as $e) {
            for ($d = $e->start_date->copy(); $d->lte($e->end_date); $d->addDay()) {
                $off[$d->toDateString()] = true;
            }
        }

        return $off;
    }

    /**
     * @param  Collection  $classes  ClassOffering dengan course, lecturer, schedules.room dimuat
     * @param  array<string,string>  $krsStatus  classId => status KRS (opsional, untuk Mahasiswa)
     * @return array<int,array<string,mixed>> pertemuan terurut tanggal lalu jam
     */
    public static function entries(Collection $classes, AcademicPeriod $period, array $krsStatus = []): array
    {
        if ($period->class_start_at === null || $period->class_end_at === null) {
            return [];
        }
        $start = $period->class_start_at->copy()->startOfDay();
        $end = $period->class_end_at->copy()->startOfDay();
        $off = self::offDates($period);

        $entries = [];
        foreach ($classes as $c) {
            $occurrences = [];
            for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
                if (isset($off[$d->toDateString()])) {
                    continue;
                }
                foreach ($c->schedules as $s) {
                    if ($s->day === $d->dayOfWeekIso) {
                        $occurrences[] = [$d->toDateString(), $s->start_minute, $s];
                    }
                }
            }
            usort($occurrences, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
            foreach (array_slice($occurrences, 0, ClassMeeting::MAX_PER_CLASS) as $i => [$date, , $s]) {
                $entries[] = [
                    'classId' => $c->id, 'number' => $i + 1, 'date' => $date,
                    'startTime' => ClassSchedule::clock($s->start_minute), 'endTime' => ClassSchedule::clock($s->end_minute),
                    'roomCode' => $s->room?->code, 'courseCode' => $c->course?->code, 'courseName' => $c->course?->name,
                    'className' => $c->name, 'lecturerName' => $c->lecturer?->name, 'krsStatus' => $krsStatus[$c->id] ?? null,
                ];
            }
        }
        usort($entries, fn ($a, $b) => [$a['date'], $a['startTime']] <=> [$b['date'], $b['startTime']]);

        return $entries;
    }
}
