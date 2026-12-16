<?php

namespace App\Console\Commands;

use App\Models\ClassOffering;
use App\Support\MeetingPlanner;
use Illuminate\Console\Command;

/** Membuat pertemuan 1 sampai 16 untuk kelas yang sudah berjadwal pada periode yang belum selesai. Aman diulang. */
class MeetingsGenerate extends Command
{
    protected $signature = 'meetings:generate {--dry-run : Hanya hitung, tidak menulis}';

    protected $description = 'Buat atau selaraskan pertemuan 1-16 dari jadwal kelas';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $classes = 0;
        $meetings = 0;
        foreach (ClassOffering::whereHas('schedules')->whereHas('period', fn ($q) => $q->where('status', '!=', 'selesai'))->pluck('id') as $id) {
            $n = MeetingPlanner::sync($id, $dry);
            $classes += $n > 0 ? 1 : 0;
            $meetings += $n;
        }
        $this->info(($dry ? '[dry-run] ' : '')."{$meetings} pertemuan pada {$classes} kelas.");

        return self::SUCCESS;
    }
}
