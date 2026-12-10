<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** Hanya lingkungan lokal: tampilkan kode verifikasi login terakhir milik akun (tanpa membuka email). */
class LoginCodeShow extends Command
{
    protected $signature = 'login:code {username}';

    protected $description = 'Tampilkan kode verifikasi login terbaru (khusus lingkungan lokal).';

    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error('Perintah ini hanya tersedia di lingkungan lokal.');

            return self::FAILURE;
        }
        $user = User::where('username', $this->argument('username'))->first();
        $code = $user ? Cache::get('dev-login-code:'.$user->id) : null;
        if ($code === null) {
            $this->error('Tidak ada kode aktif. Login dengan password dulu, lalu jalankan perintah ini.');

            return self::FAILURE;
        }
        $this->line($code);

        return self::SUCCESS;
    }
}
