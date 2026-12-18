<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Catatan pertemuan yang dipindah otomatis saat pinjaman disetujui, supaya bisa dikembalikan saat dicabut (v1.72.0).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_loans', function (Blueprint $table) {
            $table->json('applied')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('room_loans', function (Blueprint $table) {
            $table->dropColumn('applied');
        });
    }
};
