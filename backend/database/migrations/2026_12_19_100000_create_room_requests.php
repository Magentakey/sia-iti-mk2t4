<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Peminjaman ruang untuk kegiatan oleh mahasiswa dan dosen (v1.74.0).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('room_id')->constrained('rooms')->restrictOnDelete();
            $table->foreignUlid('requested_by')->constrained('users')->restrictOnDelete();
            $table->string('title', 150);
            $table->date('date');
            $table->unsignedSmallInteger('start_minute');
            $table->unsignedSmallInteger('end_minute');
            $table->unsignedSmallInteger('participants')->nullable();
            $table->text('reason');
            $table->string('status', 12)->default('diajukan');
            $table->foreignUlid('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();
            $table->index(['room_id', 'date', 'status']);
            $table->index('requested_by');
        });
        DB::statement("ALTER TABLE room_requests ADD CONSTRAINT room_requests_status_check CHECK (status IN ('diajukan','disetujui','ditolak','dibatalkan','dicabut'))");
        DB::statement('ALTER TABLE room_requests ADD CONSTRAINT room_requests_time_check CHECK (end_minute > start_minute AND end_minute <= 1440)');
    }

    public function down(): void
    {
        Schema::dropIfExists('room_requests');
    }
};
