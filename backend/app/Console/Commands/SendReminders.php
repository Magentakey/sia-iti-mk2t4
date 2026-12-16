<?php

namespace App\Console\Commands;

use App\Models\AcademicEvent;
use App\Models\AcademicPeriod;
use App\Models\ClassOffering;
use App\Models\Krs;
use App\Support\LearningSchedule;
use App\Support\Notifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Pengingat terjadwal (dijalankan tiap beberapa menit oleh scheduler):
 * jadwal akademik satu hari sebelum kegiatan mulai (mulai jam yang diatur), semua akun aktif;
 * jadwal pembelajaran sekian menit sebelum pertemuan, untuk Mahasiswa kelas itu dan Dosen pengampu.
 * Kunci dedupe membuat pengulangan perintah aman.
 */
class SendReminders extends Command
{
    protected $signature = 'notifications:remind';

    protected $description = 'Kirim pengingat jadwal akademik (H-1) dan jadwal pembelajaran (2 jam sebelum).';

    public function handle(): int
    {
        $now = now(config('academic.timezone'));
        $this->info('Kegiatan akademik: '.$this->events($now).' notifikasi baru.');
        $this->info('Pertemuan: '.$this->meetings($now).' notifikasi baru.');

        return self::SUCCESS;
    }

    private function events($now): int
    {
        if ($now->hour < config('notifications.event_remind_hour')) {
            return 0;
        }
        $tomorrow = $now->copy()->addDay()->toDateString();
        $everyone = Notifier::everyone();
        $total = 0;
        foreach (AcademicEvent::where('start_date', $tomorrow)->get() as $e) {
            $range = $e->start_date->eq($e->end_date) ? 'besok' : 'mulai besok sampai '.$e->end_date->translatedFormat('j F Y');
            $total += Notifier::send($everyone, 'kalender', 'Jadwal akademik besok: '.$e->title, ucfirst($range).': '.$e->title.($e->description ? '. '.$e->description : '.'), '/kalender', "event:{$e->id}:{$e->start_date->toDateString()}");
        }

        return $total;
    }

    private function meetings($now): int
    {
        $period = AcademicPeriod::where('status', 'aktif')->first();
        if ($period === null || $period->class_start_at === null || $period->class_end_at === null) {
            return 0;
        }
        $window = (int) config('notifications.meeting_remind_minutes');
        $today = $now->toDateString();
        $classes = ClassOffering::with(['course', 'lecturer', 'schedules.room'])->where('period_id', $period->id)->whereHas('schedules')->get();

        $total = 0;
        foreach (LearningSchedule::entries($classes, $period) as $m) {
            if ($m['date'] !== $today || $m['cancelled']) {
                continue;
            }
            [$h, $min] = array_map('intval', explode(':', $m['startTime']));
            $startsIn = $now->copy()->setTime($h, $min)->diffInMinutes($now, false) * -1;   // menit sampai mulai
            if ($startsIn < 0 || $startsIn > $window) {
                continue;
            }
            $class = $classes->firstWhere('id', $m['classId']);
            $students = DB::table('krs_items as i')->join('krs as k', 'k.id', '=', 'i.krs_id')
                ->where('i.class_id', $class->id)->whereIn('k.status', Krs::HOLDING)->pluck('k.student_id');
            $title = "Kuliah {$m['courseCode']} pukul {$m['startTime']}";
            $body = "Pertemuan {$m['number']} {$m['courseName']} kelas {$m['className']}, {$m['startTime']}-{$m['endTime']}".($m['roomCode'] ? ", ruang {$m['roomCode']}" : '').'.';
            $url = "/jadwal?kelas={$class->id}&pertemuan={$m['number']}";
            $key = "meeting:{$class->id}:{$m['number']}";
            $total += Notifier::send($students->push($class->lecturer_id), 'pembelajaran', $title, $body, $url, $key);
        }

        return $total;
    }
}
