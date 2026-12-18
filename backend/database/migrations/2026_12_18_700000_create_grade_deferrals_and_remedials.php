<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nilai tunda T (v1.59.0): mahasiswa bernilai belum lengkap saat kunci. Tanpa baris class_grades sampai dilengkapi atau batas waktu lewat.
        Schema::create('grade_deferrals', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('class_id')->constrained('class_offerings')->cascadeOnDelete();
            $table->foreignUlid('student_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('deadline_at');
            $table->timestamp('resolved_at')->nullable();
            $table->string('outcome', 12)->nullable(); // selesai | kedaluwarsa
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['class_id', 'student_id']);
            $table->index(['resolved_at', 'deadline_at']);
        });
        // Remedial UTS/UAS (v1.59.0): riwayat nilai sebelum dan sesudah, satu kali per mahasiswa per komponen.
        Schema::create('grade_remedials', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('class_id')->constrained('class_offerings')->cascadeOnDelete();
            $table->foreignUlid('student_id')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('component_id')->constrained('grade_components')->cascadeOnDelete();
            $table->decimal('original_score', 5, 2);
            $table->decimal('remedial_score', 5, 2);
            $table->string('mode', 10); // ganti | rata | manual
            $table->decimal('applied_score', 5, 2);
            $table->decimal('old_final', 5, 2);
            $table->decimal('new_final', 5, 2);
            $table->foreignUlid('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['student_id', 'component_id']);
            $table->index('class_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grade_remedials');
        Schema::dropIfExists('grade_deferrals');
    }
};
