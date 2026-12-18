<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pemilik ruang: satu prodi, atau kosong (umum). Semua ruang lama menjadi umum. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->foreignUlid('study_program_id')->nullable()->after('type')->constrained('study_programs')->restrictOnDelete();
            $table->index('study_program_id');
        });
    }

    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropConstrainedForeignId('study_program_id');
        });
    }
};
