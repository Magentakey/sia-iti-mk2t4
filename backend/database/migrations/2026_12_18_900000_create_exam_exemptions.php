<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Izin ikut ujian (v1.61.0): mahasiswa berpresensi di bawah batas diblokir secara default, tetapi Dosen pengampu,
        // Staf Prodi, atau Staf Akademik boleh mengizinkannya per kelas dan jenis ujian. Alasan wajib dan tercatat.
        Schema::create('exam_exemptions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('class_id')->constrained('class_offerings')->cascadeOnDelete();
            $table->foreignUlid('student_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 3);
            $table->string('reason', 255);
            $table->foreignUlid('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['class_id', 'student_id', 'kind']);
        });
        DB::statement("ALTER TABLE exam_exemptions ADD CONSTRAINT exam_exemptions_kind CHECK (kind IN ('uts','uas'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_exemptions');
    }
};
