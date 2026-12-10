<?php

namespace App\Support;

use App\Models\AcademicEvent;
use Illuminate\Support\Facades\DB;

/**
 * Mengisi libur nasional dan cuti bersama resmi (database/data/holidays.php) ke kalender akademik, sekali per tahun.
 * Setelah satu tahun tercatat di holiday_syncs, penghapusan atau perubahan oleh staf tidak ditimpa lagi
 * kecuali dengan $force (mengisi ulang yang hilang, tanpa menggandakan yang masih ada).
 */
class HolidaySync
{
    /** @return array<int,int> tahun => jumlah entri baru */
    public static function run(?int $year = null, bool $force = false): array
    {
        $data = require database_path('data/holidays.php');
        $years = $year !== null ? array_intersect_key($data, [$year => true]) : $data;
        $done = [];

        foreach ($years as $y => $rows) {
            $already = DB::table('holiday_syncs')->where('year', $y)->exists();
            if ($already && ! $force) {
                continue;
            }
            $inserted = 0;
            DB::transaction(function () use ($y, $rows, &$inserted) {
                foreach ($rows as [$date, $title, $type]) {
                    $kind = $type === 'cuti' ? 'cuti_bersama' : 'libur';
                    $e = AcademicEvent::firstOrCreate(
                        ['title' => $title, 'start_date' => $date, 'source' => 'resmi'],
                        ['kind' => $kind, 'end_date' => $date, 'description' => 'Libur resmi menurut SKB 3 Menteri.'],
                    );
                    $inserted += $e->wasRecentlyCreated ? 1 : 0;
                }
                DB::table('holiday_syncs')->updateOrInsert(['year' => $y], ['synced_at' => now(), 'inserted' => $inserted]);
            });
            $done[$y] = $inserted;
        }

        return $done;
    }
}
