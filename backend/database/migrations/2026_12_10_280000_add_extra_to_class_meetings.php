<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pertemuan pengganti atau tambahan: tanggal dan jam dipilih dosen, bukan dari slot jadwal tetap.
        Schema::table('class_meetings', function (Blueprint $table) {
            $table->boolean('is_extra')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('class_meetings', function (Blueprint $table) {
            $table->dropColumn('is_extra');
        });
    }
};
