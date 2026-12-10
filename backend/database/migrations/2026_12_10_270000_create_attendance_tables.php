<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pertemuan: dibuka dosen selama jam slot jadwalnya. Jam diambil dari slot (disalin agar tetap benar
        // walau jadwal berubah kemudian), tanggal dari jam server.
        Schema::create('class_meetings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('class_id')->constrained('class_offerings')->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            $table->date('meeting_date');
            $table->unsignedSmallInteger('start_minute');
            $table->unsignedSmallInteger('end_minute');
            $table->string('topic', 200)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['class_id', 'number']);
            $table->unique(['class_id', 'meeting_date', 'start_minute']);
        });
        DB::statement('ALTER TABLE class_meetings ADD CONSTRAINT class_meetings_number_range CHECK (number BETWEEN 1 AND 16)');
        DB::statement('ALTER TABLE class_meetings ADD CONSTRAINT class_meetings_time_range CHECK (start_minute >= 0 AND end_minute <= 1440 AND end_minute > start_minute)');

        Schema::create('attendances', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('meeting_id')->constrained('class_meetings')->cascadeOnDelete();
            $table->foreignUlid('student_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 5);
            $table->foreignUlid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            // Koreksi Staf Akademik setelah kunci: alasan dan pelaku disimpan di baris, riwayat lengkap di audit.
            $table->string('correction_reason', 500)->nullable();
            $table->foreignUlid('corrected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('corrected_at')->nullable();
            $table->timestamps();

            $table->unique(['meeting_id', 'student_id']);
            $table->index('student_id');
        });
        DB::statement("ALTER TABLE attendances ADD CONSTRAINT attendances_status_valid CHECK (status IN ('hadir','izin','sakit','alpa'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('class_meetings');
    }
};
