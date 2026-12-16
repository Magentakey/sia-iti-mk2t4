<?php

namespace App\Console\Commands;

use App\Models\Krs;
use App\Support\InactiveStudentKrs;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Bersihkan data lama: KRS menunggu keputusan (diajukan atau disetujui_pa) milik mahasiswa yang sudah tidak aktif
 * ditarik menjadi draf dan kursinya dilepas. Sejak v1.30.4 hal ini terjadi otomatis saat akun dinonaktifkan; perintah
 * ini untuk akun yang dinonaktifkan sebelumnya. Aman dijalankan berulang.
 */
class KrsWithdrawInactive extends Command
{
    protected $signature = 'krs:withdraw-inactive {--dry-run : Hitung saja, tanpa mengubah data}';

    protected $description = 'Tarik KRS menunggu keputusan milik mahasiswa nonaktif menjadi draf dan lepaskan kursinya.';

    public function handle(): int
    {
        if ($this->option('dry-run')) {
            $this->info('Akan ditarik: '.InactiveStudentKrs::pendingOfInactive()->count().'.');

            return self::SUCCESS;
        }

        $done = 0;
        InactiveStudentKrs::pendingOfInactive()->orderBy('id')->pluck('id')->chunk(100)->each(function ($ids) use (&$done) {
            foreach ($ids as $id) {
                $done += DB::transaction(function () use ($id) {
                    $krs = Krs::whereKey($id)->lockForUpdate()->first();
                    // Diperiksa ulang di dalam kunci: proses lain bisa sudah menanganinya.
                    if ($krs === null || ! in_array($krs->status, InactiveStudentKrs::PENDING, true) || InactiveStudentKrs::isActive($krs->student)) {
                        return 0;
                    }
                    InactiveStudentKrs::withdraw($krs);

                    return 1;
                });
            }
        });

        $this->info("Ditarik: {$done}.");

        return self::SUCCESS;
    }
}
