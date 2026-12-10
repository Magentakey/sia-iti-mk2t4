<?php

namespace App\Console\Commands;

use App\Support\HolidaySync;
use Illuminate\Console\Command;

class SyncHolidays extends Command
{
    protected $signature = 'calendar:sync-holidays {year? : Tahun tertentu (default semua tahun yang ada datanya)} {--force : Isi ulang walau tahun itu sudah pernah disinkron}';

    protected $description = 'Isi libur nasional dan cuti bersama resmi ke kalender akademik (sekali per tahun).';

    public function handle(): int
    {
        $done = HolidaySync::run($this->argument('year') ? (int) $this->argument('year') : null, (bool) $this->option('force'));
        foreach ($done as $y => $n) {
            $this->info("Tahun {$y}: {$n} entri baru.");
        }
        if ($done === []) {
            $this->line('Tidak ada tahun baru untuk disinkron.');
        }

        return self::SUCCESS;
    }
}
