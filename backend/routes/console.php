<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Libur nasional dan cuti bersama resmi terisi otomatis per tahun begitu datanya ada (sekali per tahun).
Schedule::command('calendar:sync-holidays')->dailyAt('01:00')->onOneServer();

// Pengingat jadwal akademik (H-1) dan pembelajaran (2 jam sebelum). Butuh `php artisan schedule:work` atau cron schedule:run tiap menit.
Schedule::command('notifications:remind')->everyFiveMinutes()->onOneServer()->withoutOverlapping();

// Denda cicilan terlambat diterapkan setiap hari (v1.53.0).
Schedule::command('billing:apply-late-fees')->dailyAt('02:00')->onOneServer();

// Peringatan kehadiran di bawah batas ujian ke mahasiswa, sekali per kelas (v1.54.0).
Schedule::command('attendance:warn-low')->dailyAt('06:00')->onOneServer();

// Nilai tunda (T) yang batas waktunya lewat diselesaikan otomatis (v1.59.0).
Schedule::command('grades:expire-deferred')->dailyAt('03:00')->onOneServer();

// Pengingat SKKM: mahasiswa (sebulan sekali), dosen terkait, dan Staf PKA (v1.76.0). Aman diulang (kunci notifikasi).
Schedule::command('skkm:remind')->dailyAt('07:00')->onOneServer();
