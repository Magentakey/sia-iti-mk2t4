<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Peminjaman ruang milik prodi oleh kelas prodi lain (v1.71.0).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_loans', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('room_id')->constrained('rooms')->restrictOnDelete();
            $table->foreignUlid('class_id')->constrained('class_offerings')->cascadeOnDelete();
            $table->foreignUlid('requested_by')->constrained('users')->restrictOnDelete();
            $table->string('status', 12)->default('diajukan');
            $table->text('reason');
            $table->foreignUlid('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            // Nomor pertemuan yang dipinjam; kosong = semua pertemuan, jadwal mingguan, dan ujian.
            $table->json('meetings')->nullable();
            $table->timestamps();
            $table->index(['room_id', 'status']);
        });
        DB::statement("ALTER TABLE room_loans ADD CONSTRAINT room_loans_status_check CHECK (status IN ('diajukan','disetujui','ditolak','dibatalkan','dicabut'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('room_loans');
    }
};
