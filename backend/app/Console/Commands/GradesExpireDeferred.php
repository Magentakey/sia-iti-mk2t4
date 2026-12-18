<?php

namespace App\Console\Commands;

use App\Models\GradeDeferral;
use App\Support\GradeFinalizer;
use App\Support\Notifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Nilai tunda (T) yang melewati batas waktu diselesaikan otomatis: komponen kosong dihitung 0. Aman dijalankan berulang. */
class GradesExpireDeferred extends Command
{
    protected $signature = 'grades:expire-deferred';

    protected $description = 'Selesaikan nilai tunda (T) yang batas waktunya lewat.';

    public function handle(): int
    {
        $done = 0;
        GradeDeferral::with('offering.course')->whereNull('resolved_at')->where('deadline_at', '<=', now())->orderBy('id')->get()
            ->each(function (GradeDeferral $d) use (&$done) {
                DB::transaction(function () use ($d, &$done) {
                    $fresh = GradeDeferral::whereKey($d->id)->lockForUpdate()->first();
                    if ($fresh === null || $fresh->resolved_at !== null) {
                        return;
                    }
                    $grade = GradeFinalizer::finalize($fresh->class_id, $fresh->student_id, 'kedaluwarsa');
                    $done++;
                    $name = $d->offering?->course?->name;
                    Notifier::safely(fn () => Notifier::send($fresh->student_id, 'nilai', "Nilai T {$name} diselesaikan",
                        "Batas melengkapi nilai {$name} telah lewat. Nilai akhir dihitung dari nilai yang ada: {$grade->letter}. Isi kuesioner EDOM agar nilai terbuka di KHS.", '/evaluasi'));
                });
            });
        $this->info("{$done} nilai tunda diselesaikan.");

        return self::SUCCESS;
    }
}
