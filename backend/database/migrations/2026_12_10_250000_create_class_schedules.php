<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Jadwal mingguan kelas: hari 1 (Senin) sampai 7 (Minggu), jam disimpan sebagai menit sejak 00.00
        // supaya perbandingan bentrok sederhana dan tidak bergantung zona waktu.
        Schema::create('class_schedules', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('class_id')->constrained('class_offerings')->cascadeOnDelete();
            $table->unsignedSmallInteger('day');
            $table->unsignedSmallInteger('start_minute');
            $table->unsignedSmallInteger('end_minute');
            $table->foreignUlid('room_id')->constrained('rooms')->restrictOnDelete();
            $table->timestamps();

            $table->index('class_id');
            $table->index(['room_id', 'day']);
        });

        DB::statement('ALTER TABLE class_schedules ADD CONSTRAINT class_schedules_range_check CHECK (day BETWEEN 1 AND 7 AND start_minute >= 0 AND end_minute <= 1440 AND end_minute > start_minute)');
    }

    public function down(): void
    {
        Schema::dropIfExists('class_schedules');
    }
};
