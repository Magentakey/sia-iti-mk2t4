<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pengajuan cuti atau berhenti studi: Dosen PA memutuskan tahap 1, Dekan tahap 2.
        Schema::create('student_status_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('student_id')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('period_id')->constrained('academic_periods')->restrictOnDelete();
            $table->string('type', 20);
            $table->string('reason', 500);
            $table->string('status', 20)->default('diajukan');
            $table->foreignUlid('pa_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('pa_decided_at')->nullable();
            $table->string('pa_note', 500)->nullable();
            $table->foreignUlid('dean_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dean_decided_at')->nullable();
            $table->string('dean_note', 500)->nullable();
            $table->timestamps();
            $table->index(['student_id', 'created_at']);
            $table->index('status');
        });
        DB::statement("ALTER TABLE student_status_requests ADD CONSTRAINT status_requests_type_check CHECK (type IN ('cuti','berhenti_studi'))");
        DB::statement("ALTER TABLE student_status_requests ADD CONSTRAINT status_requests_status_check CHECK (status IN ('diajukan','disetujui_dosen','disetujui','ditolak','dibatalkan'))");
        // Satu pengajuan terbuka per mahasiswa.
        DB::statement("CREATE UNIQUE INDEX status_requests_one_open ON student_status_requests (student_id) WHERE status IN ('diajukan','disetujui_dosen')");

        // Kuesioner EDOM: satu tanggapan per mahasiswa per kelas. Jawaban berupa peta pertanyaan => 1..5.
        Schema::create('evaluation_responses', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('student_id')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('class_id')->constrained('class_offerings')->restrictOnDelete();
            $table->json('answers');
            $table->string('comment', 1000)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['student_id', 'class_id']);
            $table->index('class_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evaluation_responses');
        Schema::dropIfExists('student_status_requests');
    }
};
