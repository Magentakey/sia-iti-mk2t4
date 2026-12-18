<?php

namespace App\Support;

use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\ExamSession;
use App\Models\Krs;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pemberitahuan jadwal ujian: peserta kelas, dosen pengampu, dan pengawas. Dikirim setelah commit sehingga
 * kegagalan kirim tidak membatalkan perubahan jadwal.
 */
class ExamNotice
{
    /** Peserta kelas: KRS yang menahan kursi. */
    public static function students(string $classId): Collection
    {
        return DB::table('krs_items as i')->join('krs as k', 'k.id', '=', 'i.krs_id')
            ->where('i.class_id', $classId)->whereIn('k.status', Krs::HOLDING)->pluck('k.student_id');
    }

    public static function saved(ClassOffering $class, ExamSession $s, ?string $oldProctorId, bool $isNew): void
    {
        $s->loadMissing(['room', 'proctor']);
        $label = strtoupper($s->kind);
        $code = $class->course?->code;
        $what = "{$class->course?->name} kelas {$class->name}";
        $time = ClassSchedule::clock($s->start_minute).'-'.ClassSchedule::clock($s->end_minute);
        $detail = "{$s->exam_date->format('Y-m-d')} {$time}, ruang ".($s->room?->code ?? 'belum ditetapkan').', pengawas '.($s->proctor?->name ?? 'belum ditetapkan').'.';
        $title = ($isNew ? "Jadwal {$label}: " : "Jadwal {$label} berubah: ").$code;
        $students = self::students($class->id);
        $proctorId = $s->proctor_id;
        $lecturerId = $class->lecturer_id;
        $urlStudent = "/kartu-ujian?kind={$s->kind}";
        $urlStaff = "/jadwal-ujian?kind={$s->kind}";

        self::afterCommit(function () use ($students, $proctorId, $oldProctorId, $lecturerId, $title, $what, $detail, $label, $code, $urlStudent, $urlStaff) {
            Notifier::send($students, 'pembelajaran', $title, "{$what}: {$label} {$detail}", $urlStudent);
            if ($lecturerId !== $proctorId) {
                Notifier::send($lecturerId, 'pembelajaran', $title, "{$what}: {$label} {$detail}", $urlStaff);
            }
            if ($proctorId !== null) {
                Notifier::send($proctorId, 'pembelajaran', "Anda menjadi pengawas {$label}: {$code}", "{$what}: {$label} {$detail}", $urlStaff);
            }
            if ($oldProctorId !== null && $oldProctorId !== $proctorId) {
                Notifier::send($oldProctorId, 'pembelajaran', "Pengawasan {$label} dialihkan: {$code}", "Anda tidak lagi menjadi pengawas {$label} {$what}.", $urlStaff);
            }
        });
    }

    public static function removed(ClassOffering $class, string $kind, ?string $proctorId): void
    {
        $label = strtoupper($kind);
        $code = $class->course?->code;
        $what = "{$class->course?->name} kelas {$class->name}";
        $students = self::students($class->id);
        $lecturerId = $class->lecturer_id;

        self::afterCommit(function () use ($students, $proctorId, $lecturerId, $label, $code, $what, $kind) {
            $title = "Jadwal {$label} dibatalkan: {$code}";
            $body = "{$what}: jadwal {$label} dihapus, jadwal baru akan diumumkan.";
            Notifier::send($students, 'pembelajaran', $title, $body, "/kartu-ujian?kind={$kind}");
            Notifier::send(collect([$lecturerId, $proctorId])->filter()->unique()->values(), 'pembelajaran', $title, $body, "/jadwal-ujian?kind={$kind}");
        });
    }

    /** Izin ikut ujian bagi mahasiswa berpresensi kurang diberikan atau dicabut: hanya mahasiswa itu yang diberi tahu. */
    public static function exemption(ClassOffering $class, string $kind, string $studentId, bool $granted): void
    {
        $label = strtoupper($kind);
        $code = $class->course?->code;
        $what = "{$class->course?->name} kelas {$class->name}";
        $title = $granted ? "Anda diizinkan mengikuti {$label}: {$code}" : "Izin mengikuti {$label} dicabut: {$code}";
        $body = $granted
            ? "{$what}: presensi di bawah batas, tetapi Anda diizinkan mengikuti {$label}."
            : "{$what}: izin mengikuti {$label} dicabut, presensi Anda di bawah batas. Hubungi dosen pengampu atau prodi.";

        self::afterCommit(fn () => Notifier::send($studentId, 'pembelajaran', $title, $body, "/kartu-ujian?kind={$kind}"));
    }

    private static function afterCommit(callable $send): void
    {
        DB::afterCommit(fn () => Notifier::safely($send));
    }
}
