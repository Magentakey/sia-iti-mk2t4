<?php

namespace App\Support;

use App\Models\AcademicPeriod;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\ExamSession;
use App\Models\Room;
use App\Models\RoomRequest;
use Carbon\CarbonImmutable;

/**
 * Mencari bentrok ruang dan dosen pada satu tanggal dan jam, lengkap dengan siapa yang bentrok dan periode jamnya,
 * supaya pesan kesalahan bisa menunjukkan "bentrok dengan siapa dan kapan". Sumber: pertemuan nyata, jadwal mingguan
 * kelas yang belum punya pertemuan terjadwal, sesi ujian, dan kegiatan yang disetujui (peminjaman ruang oleh mahasiswa
 * atau dosen). Ujian dan kegiatan hanya dihitung untuk ruang.
 */
class ScheduleConflict
{
    /** @return array{room: ?string, lecturer: ?string} pesan bentrok pertama per jenis, null bila bebas */
    public static function find(ClassOffering $class, string $date, int $start, int $end, ?string $roomId, ?string $exceptMeetingId = null): array
    {
        $result = ['room' => null, 'lecturer' => null];
        $roomCode = $roomId ? Room::whereKey($roomId)->value('code') : null;

        foreach (self::entries($class, $date, $start, $end, $exceptMeetingId) as $e) {
            if ($class->lecturer_id === ($e['owner'] ?? null)) {
                continue;   // kegiatan yang diajukan dosen kelas ini sendiri untuk memakai ruangnya
            }
            if ($result['lecturer'] === null && $e['lecturer'] !== null && $e['lecturer'] === $class->lecturer_id) {
                $result['lecturer'] = 'Dosen bentrok dengan '.self::label($e, $date).'.';
            }
            if ($result['room'] === null && $roomId !== null && $e['room'] === $roomId) {
                $result['room'] = 'Ruang '.($roomCode ?? '').' bentrok dengan '.self::label($e, $date).'.';
            }
        }

        return $result;
    }

    /** Pesan bila ruang sudah terpakai pada tanggal dan jam itu (tanpa kelas pembanding), null bila bebas. */
    public static function roomBusy(string $roomId, string $date, int $start, int $end, ?string $exceptRequestId = null): ?string
    {
        foreach (self::entries(null, $date, $start, $end, null, $exceptRequestId) as $e) {
            if ($e['room'] === $roomId) {
                return 'Ruang '.Room::whereKey($roomId)->value('code').' bentrok dengan '.self::label($e, $date).'.';
            }
        }

        return null;
    }

    private static function label(array $e, string $date): string
    {
        return $e['who'].' pada '.CarbonImmutable::parse($date)->format('d/m/Y').' '.ClassSchedule::clock($e['start']).'-'.ClassSchedule::clock($e['end']);
    }

    /** @return array<int,array{who:string,start:int,end:int,room:?string,lecturer:?string}> */
    private static function entries(?ClassOffering $class, string $date, int $start, int $end, ?string $exceptMeetingId, ?string $exceptRequestId = null): array
    {
        $out = [];

        $meetings = ClassMeeting::query()
            ->join('class_offerings as c', 'c.id', '=', 'class_meetings.class_id')
            ->join('courses as k', 'k.id', '=', 'c.course_id')
            ->whereDate('meeting_date', $date)->whereNull('cancelled_at')
            ->where('start_minute', '<', $end)->where('end_minute', '>', $start)
            ->when($exceptMeetingId, fn ($q) => $q->where('class_meetings.id', '!=', $exceptMeetingId))
            ->orderBy('start_minute')
            ->get(['class_meetings.room_id', 'class_meetings.number', 'class_meetings.start_minute', 'class_meetings.end_minute', 'c.lecturer_id', 'c.name as class_name', 'k.code as course_code']);
        foreach ($meetings as $m) {
            $out[] = ['who' => "{$m->course_code} kelas {$m->class_name} (pertemuan {$m->number})", 'start' => $m->start_minute, 'end' => $m->end_minute, 'room' => $m->room_id, 'lecturer' => $m->lecturer_id];
        }

        $slots = ClassSchedule::query()
            ->join('class_offerings as c', 'c.id', '=', 'class_schedules.class_id')
            ->join('courses as k', 'k.id', '=', 'c.course_id')
            ->when($class, fn ($q) => $q->where('c.period_id', $class->period_id)->where('c.id', '!=', $class->id),
                fn ($q) => $q->whereIn('c.period_id', AcademicPeriod::where('status', 'aktif')->select('id')))
            ->where('day', CarbonImmutable::parse($date, ClassMeeting::tz())->dayOfWeekIso)
            ->where('start_minute', '<', $end)->where('end_minute', '>', $start)
            ->whereNotIn('c.id', ClassMeeting::where('is_planned', true)->select('class_id'))
            ->orderBy('start_minute')
            ->get(['class_schedules.room_id', 'class_schedules.start_minute', 'class_schedules.end_minute', 'c.lecturer_id', 'c.name as class_name', 'k.code as course_code']);
        foreach ($slots as $s) {
            $out[] = ['who' => "{$s->course_code} kelas {$s->class_name} (jadwal mingguan)", 'start' => $s->start_minute, 'end' => $s->end_minute, 'room' => $s->room_id, 'lecturer' => $s->lecturer_id];
        }

        $exams = ExamSession::query()
            ->join('class_offerings as c', 'c.id', '=', 'exam_sessions.class_id')
            ->join('courses as k', 'k.id', '=', 'c.course_id')
            ->whereDate('exam_date', $date)
            ->when($class, fn ($q) => $q->where('c.id', '!=', $class->id))
            ->where('exam_sessions.start_minute', '<', $end)->where('exam_sessions.end_minute', '>', $start)
            ->get(['exam_sessions.room_id', 'exam_sessions.kind', 'exam_sessions.start_minute', 'exam_sessions.end_minute', 'c.name as class_name', 'k.code as course_code']);
        foreach ($exams as $x) {
            $out[] = ['who' => "{$x->course_code} kelas {$x->class_name} (".strtoupper($x->kind).')', 'start' => $x->start_minute, 'end' => $x->end_minute, 'room' => $x->room_id, 'lecturer' => null];
        }

        $events = RoomRequest::with('requester:id,name')->where('status', RoomRequest::DISETUJUI)->whereDate('date', $date)
            ->where('start_minute', '<', $end)->where('end_minute', '>', $start)
            ->when($exceptRequestId, fn ($q) => $q->where('id', '!=', $exceptRequestId))
            ->when($exceptMeetingId, fn ($q) => $q->where(fn ($w) => $w->whereNull('meeting_id')->orWhere('meeting_id', '!=', $exceptMeetingId)))   // pengajuan milik pertemuan yang sedang dipindah bukan lawan bentrok
            ->get();
        foreach ($events as $r) {
            $out[] = ['who' => "kegiatan \"{$r->title}\" oleh {$r->requester?->name}", 'start' => $r->start_minute, 'end' => $r->end_minute, 'room' => $r->room_id, 'lecturer' => null, 'owner' => $r->requested_by];
        }

        return $out;
    }
}
