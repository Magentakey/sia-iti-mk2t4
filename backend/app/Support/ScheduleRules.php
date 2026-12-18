<?php

namespace App\Support;

use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\Course;
use App\Models\Krs;
use App\Models\Room;
use App\Models\RoomLoan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Aturan jadwal kelas (T-01, D-01): tidak ada dua kelas di ruang yang sama atau dosen yang sama pada jam yang
 * bertabrakan dalam satu periode, ruang aktif dan muat kuota. Semua diputuskan server di dalam transaksi
 * dengan kunci per periode supaya dua permintaan serentak tidak sama-sama lolos.
 */
class ScheduleRules
{
    /** Kunci per periode (PostgreSQL); driver lain tidak punya advisory lock dan dilewati. */
    public static function lockPeriod(string $periodId): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['schedule:'.$periodId]);
        }
    }

    /** "HH:MM" atau "H:MM" menjadi menit; null bila bukan jam yang valid. */
    public static function minutes(mixed $value): ?int
    {
        if (! is_string($value) || ! preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $value, $m)) {
            return null;
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }

    /** Pesan bila jenis ruang tidak cocok dengan kebutuhan mata kuliah (default teori); null bila cocok. */
    public static function roomTypeMismatch(Room $room, ?Course $course): ?string
    {
        $need = $course?->room_type ?? 'teori';
        $has = $room->type ?? 'teori';

        return $has === $need ? null : "Ruang {$room->code} berjenis {$has}, mata kuliah ini membutuhkan ruang {$need}.";
    }

    /**
     * Pesan bila ruang milik prodi lain. Ruang umum boleh dipakai semua kelas; ruang milik prodi hanya untuk kelas
     * prodi itu (mata kuliah umum tanpa prodi dan kelas gabungan hanya boleh di ruang umum). Null bila boleh.
     * $meetingNumber diisi saat memindah ruang satu pertemuan, supaya pinjaman per pertemuan ikut dihitung.
     */
    public static function roomOwnerMismatch(Room $room, ClassOffering $class, ?int $meetingNumber = null): ?string
    {
        if ($room->study_program_id === null) {
            return null;
        }
        $programId = $class->is_joint ? null : ($class->study_program_id ?? $class->course?->study_program_id);
        if ($programId === $room->study_program_id) {
            return null;
        }
        // Pinjaman yang disetujui Staf Prodi pemilik membuka ruang itu untuk kelas ini: semua pertemuan (meetings kosong,
        // juga jadwal mingguan dan ujian), atau hanya pertemuan bernomor $meetingNumber.
        $loans = RoomLoan::where('class_id', $class->id)->where('room_id', $room->id)->where('status', RoomLoan::DISETUJUI)->get();
        foreach ($loans as $loan) {
            if ($loan->meetings === null || ($meetingNumber !== null && in_array($meetingNumber, $loan->meetings, true))) {
                return null;
            }
        }
        $owner = $room->studyProgram?->code ?? 'lain';

        return "Ruang {$room->code} milik prodi {$owner}. Hubungi Staf Prodi {$owner} untuk meminjam.";
    }

    /**
     * Periksa semua slot kelas $class. $slots: [['day'=>int,'start'=>int,'end'=>int,'room'=>Room], ...].
     * Kesalahan dikunci per slot: slots.N.field.
     */
    public static function assertSlots(ClassOffering $class, array $slots): void
    {
        $errors = [];

        foreach ($slots as $i => $a) {
            foreach ($slots as $j => $b) {
                if ($j > $i && $a['day'] === $b['day'] && $a['start'] < $b['end'] && $a['end'] > $b['start']) {
                    $errors["slots.$j.startTime"] = 'Jam bertabrakan dengan slot lain pada kelas ini.';
                }
            }
            if ($a['room']->status !== 'aktif') {
                $errors["slots.$i.roomId"] = "Ruang {$a['room']->code} tidak aktif.";
            } elseif ($a['room']->capacity < $class->quota) {
                $errors["slots.$i.roomId"] = "Kapasitas ruang {$a['room']->code} ({$a['room']->capacity}) kurang dari kuota kelas ({$class->quota}).";
            } elseif ($mismatch = self::roomTypeMismatch($a['room'], $class->course)) {
                $errors["slots.$i.roomId"] = $mismatch;
            } elseif ($owner = self::roomOwnerMismatch($a['room'], $class)) {
                $errors["slots.$i.roomId"] = $owner;
            }
        }

        $others = ClassSchedule::query()
            ->join('class_offerings as c', 'c.id', '=', 'class_schedules.class_id')
            ->join('courses as k', 'k.id', '=', 'c.course_id')
            ->where('c.period_id', $class->period_id)
            ->where('class_schedules.class_id', '!=', $class->id)
            ->select('class_schedules.*', 'c.lecturer_id as lecturer_id', 'c.name as class_name', 'k.code as course_code')
            ->get();

        foreach ($slots as $i => $a) {
            foreach ($others as $o) {
                $overlap = $o->day === $a['day'] && $o->start_minute < $a['end'] && $o->end_minute > $a['start'];
                if (! $overlap) {
                    continue;
                }
                if ($o->room_id === $a['room']->id) {
                    $errors["slots.$i.roomId"] = "Ruang {$a['room']->code} sudah dipakai {$o->course_code} kelas {$o->class_name} pada {$o->label()}.";
                }
                if ($o->lecturer_id === $class->lecturer_id) {
                    $errors["slots.$i.startTime"] = "Dosen sudah mengajar {$o->course_code} kelas {$o->class_name} pada {$o->label()}.";
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** Pertemuan hasil jadwal baru tidak boleh menimpa pertemuan kelas lain yang sudah dipindah (ruang atau dosen sama). */
    public static function assertNoClashWithMovedMeetings(ClassOffering $class): void
    {
        $mine = ClassMeeting::where('class_id', $class->id)->where('is_planned', true)->whereNull('original_date')
            ->whereNull('cancelled_at')->whereDate('meeting_date', '>=', ClassMeeting::now()->toDateString())->get();
        if ($mine->isEmpty()) {
            return;
        }
        $moved = ClassMeeting::query()
            ->join('class_offerings as c', 'c.id', '=', 'class_meetings.class_id')
            ->join('courses as k', 'k.id', '=', 'c.course_id')
            ->where('class_meetings.class_id', '!=', $class->id)->whereNotNull('original_date')->whereNull('cancelled_at')
            ->get(['class_meetings.*', 'c.lecturer_id as lecturer_id', 'k.code as course_code']);

        foreach ($mine as $a) {
            foreach ($moved as $o) {
                if ($a->meeting_date->format('Y-m-d') !== $o->meeting_date->format('Y-m-d') || $o->start_minute >= $a->end_minute || $o->end_minute <= $a->start_minute) {
                    continue;
                }
                if ($o->room_id === $a->room_id || $o->lecturer_id === $class->lecturer_id) {
                    throw ValidationException::withMessages(['slots.0.startTime' => "Bentrok dengan pertemuan pindahan {$o->course_code} pada ".$a->meeting_date->format('d/m/Y').'.']);
                }
            }
        }
    }

    /** Dosen pengganti tidak boleh bentrok dengan kelas lain yang ia ampu pada periode yang sama. */
    public static function assertLecturerFree(ClassOffering $class, string $lecturerId): void
    {
        $mine = ClassSchedule::where('class_id', $class->id)->get();
        if ($mine->isEmpty()) {
            return;
        }
        $others = ClassSchedule::query()
            ->join('class_offerings as c', 'c.id', '=', 'class_schedules.class_id')
            ->join('courses as k', 'k.id', '=', 'c.course_id')
            ->where('c.period_id', $class->period_id)
            ->where('c.lecturer_id', $lecturerId)
            ->where('class_schedules.class_id', '!=', $class->id)
            ->select('class_schedules.*', 'c.name as class_name', 'k.code as course_code')
            ->get();

        foreach ($mine as $a) {
            foreach ($others as $o) {
                if ($a->overlaps($o)) {
                    throw ValidationException::withMessages(['lecturerId' => "Dosen ini sudah mengajar {$o->course_code} kelas {$o->class_name} pada {$o->label()}."]);
                }
            }
        }
    }

    /** Kuota baru tidak boleh melebihi kapasitas ruang terkecil yang dipakai kelas. */
    public static function assertQuotaFits(ClassOffering $class, int $quota): void
    {
        $min = Room::query()
            ->join('class_schedules as s', 's.room_id', '=', 'rooms.id')
            ->where('s.class_id', $class->id)
            ->min('rooms.capacity');

        if ($min !== null && $quota > (int) $min) {
            throw ValidationException::withMessages(['quota' => "Kuota melebihi kapasitas ruang terkecil yang dipakai kelas ({$min})."]);
        }
    }

    /** Apakah kelas sedang ditahan di KRS (diajukan, disetujui_pa, disetujui)? */
    public static function heldInKrs(string $classId): bool
    {
        return DB::table('krs_items')
            ->join('krs', 'krs.id', '=', 'krs_items.krs_id')
            ->where('krs_items.class_id', $classId)
            ->whereIn('krs.status', Krs::HOLDING)
            ->exists();
    }

    /** Apakah slot baru bertabrakan dengan kelas lain di KRS (yang menahan kursi) mahasiswa pemilih kelas ini. */
    public static function conflictsWithHeldKrs(string $classId, array $slots): bool
    {
        $krsIds = DB::table('krs_items')
            ->join('krs', 'krs.id', '=', 'krs_items.krs_id')
            ->where('krs_items.class_id', $classId)
            ->whereIn('krs.status', Krs::HOLDING)
            ->pluck('krs.id');
        if ($krsIds->isEmpty()) {
            return false;
        }

        $others = DB::table('krs_items')
            ->join('class_schedules', 'class_schedules.class_id', '=', 'krs_items.class_id')
            ->whereIn('krs_items.krs_id', $krsIds)
            ->where('krs_items.class_id', '!=', $classId)
            ->get(['class_schedules.day', 'class_schedules.start_minute', 'class_schedules.end_minute']);

        foreach ($slots as $s) {
            foreach ($others as $o) {
                if ((int) $o->day === (int) $s['day'] && $o->start_minute < $s['end'] && $o->end_minute > $s['start']) {
                    return true;
                }
            }
        }

        return false;
    }
}
