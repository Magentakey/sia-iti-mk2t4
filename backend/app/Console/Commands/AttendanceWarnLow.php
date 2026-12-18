<?php

namespace App\Console\Commands;

use App\Models\AcademicPeriod;
use App\Models\Attendance;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Support\AttendanceStats;
use App\Support\Notifier;
use Illuminate\Console\Command;

/**
 * Peringatan kehadiran rendah (v1.54.0): mahasiswa peserta kelas periode aktif yang kehadirannya di bawah batas ujian
 * (Attendance::MIN_PERCENT) diberi tahu satu kali per kelas, setelah minimal WARN_AFTER_MEETINGS pertemuan selesai.
 * Aman dijalankan berulang (kunci notifikasi per kelas).
 */
class AttendanceWarnLow extends Command
{
    protected $signature = 'attendance:warn-low';

    protected $description = 'Beri tahu mahasiswa yang kehadirannya di bawah batas layak ujian.';

    public function handle(): int
    {
        $period = AcademicPeriod::where('status', 'aktif')->first();
        $sent = 0;
        if ($period) {
            ClassOffering::with('course')->where('period_id', $period->id)->orderBy('id')->get()->each(function (ClassOffering $class) use (&$sent) {
                $ids = AttendanceStats::participantIds($class);
                if ($ids->isEmpty()) {
                    return;
                }
                $meetings = ClassMeeting::where('class_id', $class->id)->get();
                foreach (AttendanceStats::summarize($meetings, $ids) as $studentId => $stat) {
                    if ($stat['total'] < Attendance::WARN_AFTER_MEETINGS || $stat['eligible'] !== false) {
                        continue;
                    }
                    $sent += Notifier::send(
                        $studentId, 'pembelajaran', 'Kehadiran di bawah batas ujian',
                        "Kehadiran {$class->course?->name} {$stat['percent']}% (batas ".Attendance::MIN_PERCENT.'%). Di bawah batas ini Anda tidak layak mengikuti ujian.',
                        '/presensi', "low-attendance:{$class->id}",
                    );
                }
            });
        }
        $this->info("Peringatan terkirim: {$sent}.");

        return self::SUCCESS;
    }
}
