<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Verifikasi dua langkah TOTP dibatalkan (diganti kode email). Kolom dibuang hanya bila pernah dibuat di lokal.
    public function up(): void
    {
        $cols = array_values(array_filter(
            ['two_factor_secret', 'two_factor_recovery', 'two_factor_confirmed_at', 'two_factor_last_step'],
            fn ($c) => Schema::hasColumn('users', $c),
        ));
        if ($cols !== []) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn($cols));
        }
    }

    public function down(): void {}
};
