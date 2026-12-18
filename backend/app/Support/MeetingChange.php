<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\Krs;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pemberitahuan perubahan jadwal. Penerima dan bentrok dihitung di dalam transaksi pemanggil, pengiriman dilakukan
 * setelah commit sehingga kegagalannya tidak membatalkan perubahan jadwal.
 */
class MeetingChange
{
    /** @return int jumlah mahasiswa yang jadwal barunya bentrok dengan kelas lain di KRS-nya */
    public static function rescheduled(ClassMeeting $meeting, ClassOffering $class, string $from, User $actor): int
    {
        $students = self::students($class->id);
        $conflicts = self::conflicts($meeting, $class, $students);
        $date = $meeting->meeting_date->format('Y-m-d');
        $time = ClassSchedule::clock($meeting->start_minute).'-'.ClassSchedule::clock($meeting->end_minute);
        $room = $meeting->room()->value('code');
        $exam = $meeting->exam_type ? ' ('.strtoupper($meeting->exam_type).')' : '';
        $what = "{$class->course?->name} kelas {$class->name} pertemuan {$meeting->number}{$exam}";
        $body = "{$what} dipindah dari {$from} ke {$date} {$time}".($room ? ", ruang {$room}" : '').'.';
        $code = $class->course?->code;
        $url = "/jadwal?kelas={$class->id}&pertemuan={$meeting->number}";
        $label = "{$code} pertemuan {$meeting->number}{$exam}";

        self::afterCommit(function () use ($students, $conflicts, $class, $actor, $body, $code, $url, $what, $label) {
            Notifier::send($students->diff($conflicts->keys()), 'pembelajaran', "Jadwal berubah: {$label}", $body, $url);
            foreach ($conflicts as $studentId => $codes) {
                Notifier::send($studentId, 'pembelajaran', "Jadwal bentrok: {$label}", $body.' Bentrok dengan '.implode(', ', $codes).'.', $url);
            }
            if ($actor->id !== $class->lecturer_id) {
                Notifier::send($class->lecturer_id, 'pembelajaran', "Jadwal mengajar berubah: {$label}", $body, $url);
            }
            if ($conflicts->isNotEmpty()) {
                Notifier::send(Notifier::everyone([Role::StafAkademik->value]), 'pembelajaran', "Bentrok jadwal mahasiswa: {$code}",
                    "{$conflicts->count()} mahasiswa bentrok setelah {$what} dipindah.", "/presensi/kelas/{$class->id}");
            }
        });

        return $conflicts->count();
    }

    /**
     * Penanda UTS atau UAS pada satu pertemuan berubah (ditetapkan, dipindah dari pertemuan lain, atau dilepas).
     * Tidak ada notifikasi bila penanda tidak berubah.
     */
    public static function examMarked(ClassMeeting $meeting, ClassOffering $class, ?string $type, ?string $oldType, ?int $fromNumber, User $actor): void
    {
        if ($type === $oldType && $fromNumber === null) {
            return;
        }
        $students = self::students($class->id);
        $code = $class->course?->code;
        $what = "{$class->course?->name} kelas {$class->name}";
        $url = "/jadwal?kelas={$class->id}&pertemuan={$meeting->number}";

        if ($type !== null) {
            $label = strtoupper($type);
            $room = $meeting->room()->value('code');
            $time = ClassSchedule::clock($meeting->start_minute).'-'.ClassSchedule::clock($meeting->end_minute);
            $title = "Jadwal {$label}: {$code}";
            $body = "{$what}: {$label} ditetapkan pada pertemuan {$meeting->number}, {$meeting->meeting_date->format('Y-m-d')} {$time}".($room ? ", ruang {$room}" : '').'.'
                .($fromNumber !== null ? " Sebelumnya pertemuan {$fromNumber}." : '')
                .($oldType !== null && $oldType !== $type ? ' Penanda '.strtoupper($oldType).' pada pertemuan ini dilepas.' : '');
        } else {
            $label = strtoupper((string) $oldType);
            $title = "Penanda {$label} dilepas: {$code}";
            $body = "{$what}: penanda {$label} dilepas dari pertemuan {$meeting->number}, tanggal ujian belum ditetapkan.";
        }

        self::afterCommit(function () use ($students, $class, $actor, $title, $body, $url) {
            Notifier::send($students, 'pembelajaran', $title, $body, $url);
            if ($actor->id !== $class->lecturer_id) {
                Notifier::send($class->lecturer_id, 'pembelajaran', $title, $body, $url);
            }
        });
    }

    public static function weekly(ClassOffering $class, string $slots): void
    {
        $students = self::students($class->id);
        $code = $class->course?->code;
        self::afterCommit(fn () => Notifier::send($students->push($class->lecturer_id), 'pembelajaran', "Jadwal mingguan berubah: {$code}",
            "Jadwal {$class->course?->name} kelas {$class->name} sekarang {$slots}. Pertemuan yang sudah dipindah tetap.", '/jadwal'));
    }

    /** Dosen pengampu kelas diganti: peserta, dosen lama, dan dosen baru diberi tahu. */
    public static function lecturerChanged(ClassOffering $class, string $oldId, string $newId): void
    {
        $class->loadMissing('course');
        $names = User::whereIn('id', [$oldId, $newId])->pluck('name', 'id');
        $students = self::students($class->id);
        $code = $class->course?->code;
        $what = "{$class->course?->name} kelas {$class->name}";
        $old = $names[$oldId] ?? '-';
        $new = $names[$newId] ?? '-';

        self::afterCommit(function () use ($students, $oldId, $newId, $code, $what, $old, $new) {
            Notifier::send($students, 'pembelajaran', "Dosen pengampu berubah: {$code}", "{$what}: dosen pengampu sekarang {$new} (sebelumnya {$old}).", '/jadwal');
            Notifier::send($oldId, 'pembelajaran', "Pengampu kelas dialihkan: {$code}", "Anda tidak lagi menjadi dosen pengampu {$what}. Penggantinya {$new}.", '/jadwal');
            Notifier::send($newId, 'pembelajaran', "Anda menjadi pengampu: {$code}", "Anda ditetapkan sebagai dosen pengampu {$what}, menggantikan {$old}.", '/jadwal');
        });
    }

    private static function students(string $classId): Collection
    {
        return DB::table('krs_items as i')->join('krs as k', 'k.id', '=', 'i.krs_id')
            ->where('i.class_id', $classId)->whereIn('k.status', Krs::HOLDING)->pluck('k.student_id');
    }

    /** @return Collection<string,array<int,string>> studentId => kode mata kuliah yang bertabrakan */
    private static function conflicts(ClassMeeting $meeting, ClassOffering $class, Collection $students): Collection
    {
        $items = DB::table('krs_items as i')->join('krs as k', 'k.id', '=', 'i.krs_id')
            ->whereIn('k.student_id', $students)->where('k.period_id', $class->period_id)->whereIn('k.status', Krs::HOLDING)
            ->where('i.class_id', '!=', $class->id)->get(['k.student_id', 'i.class_id']);
        if ($items->isEmpty() || $class->period === null) {
            return collect();
        }
        $others = ClassOffering::with(['course', 'lecturer', 'schedules.room'])->whereIn('id', $items->pluck('class_id')->unique())->get();
        $date = $meeting->meeting_date->format('Y-m-d');
        $start = ClassSchedule::clock($meeting->start_minute);
        $end = ClassSchedule::clock($meeting->end_minute);
        $hits = collect(LearningSchedule::entries($others, $class->period))
            ->filter(fn ($e) => $e['date'] === $date && ! $e['cancelled'] && $e['startTime'] < $end && $e['endTime'] > $start)
            ->keyBy('classId');

        return $items->filter(fn ($i) => $hits->has($i->class_id))->groupBy('student_id')
            ->map(fn (Collection $rows) => $rows->map(fn ($i) => $hits[$i->class_id]['courseCode'])->unique()->values()->all());
    }

    private static function afterCommit(callable $send): void
    {
        DB::afterCommit(fn () => Notifier::safely($send));
    }
}
