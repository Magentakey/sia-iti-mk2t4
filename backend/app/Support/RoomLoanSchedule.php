<?php

namespace App\Support;

use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\ExamSession;
use App\Models\Room;
use App\Models\RoomLoan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Menerapkan pinjaman ruang ke jadwal: saat disetujui, pertemuan kelas yang belum dimulai dan tanggalnya tercakup
 * dipindah ke ruang pinjaman (yang bentrok, kapasitas kurang, atau jenis tidak cocok dilewati); saat dicabut, yang
 * dipindah otomatis dikembalikan ke ruang asalnya. Mahasiswa dan dosen diberi tahu lewat MeetingChange.
 */
class RoomLoanSchedule
{
    /** @return array{moved: int, skipped: int} */
    public static function apply(RoomLoan $loan, User $actor): array
    {
        $class = ClassOffering::with('course')->findOrFail($loan->class_id);
        $room = Room::findOrFail($loan->room_id);
        $applied = [];
        $skipped = 0;

        foreach (self::upcoming($loan->class_id) as $m) {
            if ($m->room_id === $room->id || ! $loan->coversDate($m->meeting_date->format('Y-m-d'))) {
                continue;
            }
            if (! self::fits($room, $class, $m)) {
                $skipped++;

                continue;
            }
            $applied[] = ['meetingId' => $m->id, 'fromRoomId' => $m->room_id];
            self::move($m, $class, $room->id, $actor);
        }
        $loan->update(['applied' => $applied === [] ? null : $applied]);

        return ['moved' => count($applied), 'skipped' => $skipped];
    }

    /** @return array{reverted: int, stuck: int} stuck = tetap di ruang pinjaman, perlu diatur manual */
    public static function revert(RoomLoan $loan, User $actor): array
    {
        $class = ClassOffering::with('course')->findOrFail($loan->class_id);
        $upcoming = self::upcoming($loan->class_id)->keyBy('id');
        $reverted = 0;
        $stuck = 0;
        foreach ($loan->applied ?? [] as $a) {
            $m = $upcoming->get($a['meetingId']);
            if ($m === null || $m->room_id !== $loan->room_id) {
                continue; // sudah lewat, dimulai, dibatalkan, atau sudah dipindah orang lain
            }
            $back = $a['fromRoomId'] ? Room::find($a['fromRoomId']) : null;
            if ($a['fromRoomId'] !== null && ($back === null || ! self::fits($back, $class, $m))) {
                $stuck++;

                continue;
            }
            self::move($m, $class, $a['fromRoomId'], $actor);
            $reverted++;
        }
        $loan->update(['applied' => null]);

        return ['reverted' => $reverted, 'stuck' => $stuck];
    }

    /** Pertemuan kelas yang belum dimulai, tidak dibatalkan, dan belum lewat. */
    private static function upcoming(string $classId)
    {
        $now = ClassMeeting::now();

        return ClassMeeting::where('class_id', $classId)->whereNull('cancelled_at')->whereNull('opened_at')->whereNull('closed_at')
            ->whereDate('meeting_date', '>=', $now->format('Y-m-d'))->orderBy('meeting_date')->orderBy('start_minute')->get()
            ->filter(fn (ClassMeeting $m) => $m->meeting_date->format('Y-m-d') > $now->format('Y-m-d') || $m->start_minute > $now->hour * 60 + $now->minute)
            ->values();
    }

    private static function move(ClassMeeting $m, ClassOffering $class, ?string $roomId, User $actor): void
    {
        $date = $m->meeting_date->format('Y-m-d');
        $oldCode = $m->room_id ? Room::whereKey($m->room_id)->value('code') : null;
        $from = "{$date} ".ClassSchedule::clock($m->start_minute).'-'.ClassSchedule::clock($m->end_minute).' ('.($oldCode ? "ruang {$oldCode}" : 'tanpa ruang').')';
        $m->forceFill(['room_id' => $roomId])->save();
        MeetingChange::rescheduled($m, $class, $from, $actor);
    }

    private static function fits(Room $room, ClassOffering $class, ClassMeeting $m): bool
    {
        if ($room->status !== 'aktif' || $room->capacity < $class->quota || ScheduleRules::roomTypeMismatch($room, $class->course) !== null) {
            return false;
        }
        $date = $m->meeting_date->format('Y-m-d');
        $overlap = fn (Builder $q, string $table) => $q->where("{$table}.start_minute", '<', $m->end_minute)->where("{$table}.end_minute", '>', $m->start_minute);

        $meeting = $overlap(ClassMeeting::query()->where('room_id', $room->id)->whereDate('meeting_date', $date)->whereNull('cancelled_at')->where('id', '!=', $m->id), 'class_meetings')->exists();
        $exam = $overlap(ExamSession::query()->where('room_id', $room->id)->whereDate('exam_date', $date), 'exam_sessions')->exists();
        $slot = $overlap(ClassSchedule::query()
            ->join('class_offerings as c', 'c.id', '=', 'class_schedules.class_id')
            ->where('c.period_id', $class->period_id)->where('c.id', '!=', $class->id)->where('class_schedules.room_id', $room->id)
            ->where('class_schedules.day', CarbonImmutable::parse($date, ClassMeeting::tz())->dayOfWeekIso)
            ->whereNotIn('c.id', ClassMeeting::where('is_planned', true)->select('class_id')), 'class_schedules')->exists();

        return ! ($meeting || $exam || $slot);
    }
}
