<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Pinjaman ruang berdasarkan tanggal, bukan nomor pertemuan (v1.71.1).
return new class extends Migration
{
    public function up(): void
    {
        // Pinjaman lama yang dibatasi nomor pertemuan tidak bisa diterjemahkan ke tanggal: yang masih aktif dibatalkan
        // agar tidak melebar menjadi "semua tanggal".
        DB::table('room_loans')->whereNotNull('meetings')->whereIn('status', ['diajukan', 'disetujui'])->update(['status' => 'dibatalkan']);

        Schema::table('room_loans', function (Blueprint $table) {
            $table->dropColumn('meetings');
            // Semua kosong = semua tanggal. date_from saja = satu tanggal; date_from + date_to = rentang;
            // dates = tanggal tertentu yang tidak berurutan.
            $table->date('date_from')->nullable();
            $table->date('date_to')->nullable();
            $table->json('dates')->nullable();
        });
        DB::statement('ALTER TABLE room_loans ADD CONSTRAINT room_loans_dates_check CHECK (date_to IS NULL OR (date_from IS NOT NULL AND date_to >= date_from))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE room_loans DROP CONSTRAINT IF EXISTS room_loans_dates_check');
        Schema::table('room_loans', function (Blueprint $table) {
            $table->dropColumn(['date_from', 'date_to', 'dates']);
            $table->json('meetings')->nullable();
        });
    }
};
