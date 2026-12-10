<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Console\Command;

/** Hanya untuk lingkungan lokal: cetak kode authenticator saat ini milik akun, supaya demo tidak butuh ponsel. */
class TwoFactorCode extends Command
{
    protected $signature = '2fa:code {username}';

    protected $description = 'Cetak kode verifikasi dua langkah saat ini (khusus lingkungan lokal).';

    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error('Perintah ini hanya tersedia di lingkungan lokal.');

            return self::FAILURE;
        }
        $user = User::where('username', $this->argument('username'))->first();
        if ($user === null || $user->two_factor_secret === null) {
            $this->error('Akun tidak ditemukan atau belum memasang verifikasi dua langkah.');

            return self::FAILURE;
        }
        $left = Totp::PERIOD - (time() % Totp::PERIOD);
        $this->line(Totp::code($user->two_factor_secret, Totp::step()));
        $this->comment("Berlaku sekitar {$left} detik lagi.");

        return self::SUCCESS;
    }
}
