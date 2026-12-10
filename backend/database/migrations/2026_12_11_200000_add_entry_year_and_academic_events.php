<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Angkatan mahasiswa (tahun masuk). Semester berjalan dihitung server dari angkatan dan periode, tidak disimpan.
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('entry_year')->nullable();
        });
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_entry_year_range CHECK (entry_year IS NULL OR entry_year BETWEEN 2000 AND 2100)');

        // Jadwal akademik: kegiatan kampus (seminar, libur, cuti bersama, ujian). Tanggal inklusif.
        Schema::create('academic_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('title', 150);
            $table->string('kind', 15);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('description', 500)->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('start_date');
        });
        DB::statement("ALTER TABLE academic_events ADD CONSTRAINT academic_events_check CHECK (kind IN ('kegiatan','seminar','libur','cuti_bersama','ujian','lainnya') AND end_date >= start_date)");
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_events');
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_entry_year_range');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('entry_year');
        });
    }
};
