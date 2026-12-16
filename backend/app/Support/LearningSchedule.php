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
     * Tandai pertemuan yang waktunya beririsan dengan kelas lain pada daftar yang sama (jadwal satu mahasiswa).
     *
     * @param  array<int,array<string,mixed>>  $entries
     * @return array<int,array<string,mixed>>
     */
    public static function markConflicts(array $entries): array
    {
        $byDate = collect($entries)->where('cancelled', false)->groupBy('date');

        return array_map(fn (array $e) => $e + [
            'conflictWith' => $e['cancelled'] ? [] : $byDate[$e['date']]
                ->filter(fn ($o) => $o['classId'] !== $e['classId'] && $o['startTime'] < $e['endTime'] && $o['endTime'] > $e['startTime'])
                ->pluck('courseCode')->unique()->values()->all(),
        ], $entries);
    }

    /**
     * Semua kemunculan slot dalam rentang perkuliahan (libur dilewati), urut waktu.
     *
     * @return array<int,array{0:string,1:int,2:ClassSchedule}>
     */
    public static function occurrences(AcademicPeriod $period, iterable $slots, ?array $off = null): array
    {
        $end = $period->class_end_at->copy()->startOfDay();
        $off ??= self::offDates($period);
        $occurrences = [];
        for ($d = $period->class_start_at->copy()->startOfDay(); $d->lte($end); $d->addDay()) {
            if (isset($off[$d->toDateString()])) {
                continue;
            }
            foreach ($slots as $s) {
                if ($s->day === $d->dayOfWeekIso) {
                    $occurrences[] = [$d->toDateString(), $s->start_minute, $s];
                }
            }
        }
        usort($occurrences, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return $occurrences;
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
        $planned = ClassMeeting::with('room')->whereIn('class_id', $classes->pluck('id'))->where('is_planned', true)->get()
            ->keyBy(fn (ClassMeeting $m) => $m->class_id.'|'.$m->number);

        $entries = [];
        foreach ($classes as $c) {
            $occurrences = self::occurrences($period, $c->schedules);
            foreach (array_slice($occurrences, 0, ClassMeeting::MAX_PER_CLASS) as $i => [$date, , $s]) {
                $entries[] = [
                    'classId' => $c->id, 'number' => $i + 1, 'date' => $date,
                    'startTime' => ClassSchedule::clock($s->start_minute), 'endTime' => ClassSchedule::clock($s->end_minute),
                    'roomCode' => $s->room?->code, 'courseCode' => $c->course?->code, 'courseName' => $c->course?->name,
                    'className' => $c->name, 'lecturerName' => $c->lecturer?->name, 'krsStatus' => $krsStatus[$c->id] ?? null,
                    'examType' => null, 'cancelled' => false, 'movedFromDate' => null,
                ];
                // Pertemuan terjadwal menang atas pola mingguan: tanggal, jam, dan ruang bisa sudah dipindah.
                if ($m = $planned->get($c->id.'|'.($i + 1))) {
                    $last = array_key_last($entries);
                    $entries[$last] = array_merge($entries[$last], [
                        'date' => $m->meeting_date->format('Y-m-d'),
                        'startTime' => ClassSchedule::clock($m->start_minute), 'endTime' => ClassSchedule::clock($m->end_minute),
                        'roomCode' => $m->room?->code, 'examType' => $m->exam_type, 'cancelled' => $m->cancelled_at !== null,
                        'movedFromDate' => $m->original_date?->format('Y-m-d'),
                    ]);
                }
            }
        }
        usort($entries, fn ($a, $b) => [$a['date'], $a['startTime']] <=> [$b['date'], $b['startTime']]);

        return $entries;
    }
}
