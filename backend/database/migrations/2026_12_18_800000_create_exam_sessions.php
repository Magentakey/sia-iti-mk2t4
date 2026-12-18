<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Jadwal ujian (v1.60.0): satu sesi UTS dan satu sesi UAS per kelas, lengkap dengan ruang dan pengawas.
        // Terpisah dari penanda ujian pada pertemuan (class_meetings.exam_type), yang tetap dipakai untuk kalender kuliah.
        Schema::create('exam_sessions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('class_id')->constrained('class_offerings')->cascadeOnDelete();
            $table->string('kind', 3);
            $table->date('exam_date');
            $table->unsignedSmallInteger('start_minute');
            $table->unsignedSmallInteger('end_minute');
            $table->foreignUlid('room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->foreignUlid('proctor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['class_id', 'kind']);
            $table->index('exam_date');
        });
        DB::statement("ALTER TABLE exam_sessions ADD CONSTRAINT exam_sessions_kind CHECK (kind IN ('uts','uas'))");
        DB::statement('ALTER TABLE exam_sessions ADD CONSTRAINT exam_sessions_time CHECK (end_minute > start_minute AND end_minute <= 1440)');
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_sessions');
    }
};
