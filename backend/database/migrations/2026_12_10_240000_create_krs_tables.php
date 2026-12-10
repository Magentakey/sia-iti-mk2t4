<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // KRS: satu per mahasiswa per periode. Status: draf, diajukan, disetujui_pa, disetujui, ditolak.
        // Kursi kelas ditahan selama status diajukan, disetujui_pa, atau disetujui (class_offerings.filled).
        Schema::create('krs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('student_id')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('period_id')->constrained('academic_periods')->restrictOnDelete();
            $table->string('status', 15)->default('draf');
            $table->timestamp('submitted_at')->nullable();
            // Keputusan tahap 1 (Dosen PA) dan tahap 2 (Kaprodi): pelaku, waktu, catatan (R-02).
            $table->foreignUlid('pa_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('pa_decided_at')->nullable();
            $table->string('pa_note', 500)->nullable();
            $table->foreignUlid('head_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('head_decided_at')->nullable();
            $table->string('head_note', 500)->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'period_id']);
            $table->index(['status', 'period_id']);
        });

        DB::statement("ALTER TABLE krs ADD CONSTRAINT krs_status_check CHECK (status IN ('draf','diajukan','disetujui_pa','disetujui','ditolak'))");

        // Isi KRS: kelas yang dipilih. SKS diambil dari mata kuliah kelas itu.
        Schema::create('krs_items', function (Blueprint $table) {
            $table->foreignUlid('krs_id')->constrained('krs')->cascadeOnDelete();
            $table->foreignUlid('class_id')->constrained('class_offerings')->restrictOnDelete();

            $table->primary(['krs_id', 'class_id']);
            $table->index('class_id');
        });

        // Kursi tidak boleh melewati kuota, dijaga juga oleh database (kuota diambil atomik di server).
        DB::statement('ALTER TABLE class_offerings ADD CONSTRAINT class_offerings_filled_within_quota CHECK (filled >= 0 AND filled <= quota)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE class_offerings DROP CONSTRAINT IF EXISTS class_offerings_filled_within_quota');
        Schema::dropIfExists('krs_items');
        Schema::dropIfExists('krs');
    }
};
