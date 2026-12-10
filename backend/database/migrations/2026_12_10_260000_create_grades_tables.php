<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Komponen penilaian per kelas (UTS, UAS, tugas...). Bobot bulat, total harus 100 saat disimpan.
        Schema::create('grade_components', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('class_id')->constrained('class_offerings')->cascadeOnDelete();
            $table->string('name', 60);
            $table->unsignedSmallInteger('weight');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['class_id', 'name']);
        });

        // Nilai mentah per komponen per mahasiswa (belum final sampai kelas dikunci).
        Schema::create('grade_scores', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('component_id')->constrained('grade_components')->cascadeOnDelete();
            $table->foreignUlid('student_id')->constrained('users')->restrictOnDelete();
            $table->decimal('score', 5, 2);
            $table->timestamps();

            $table->unique(['component_id', 'student_id']);
            $table->index('student_id');
        });

        // Nilai akhir: dibuat saat kelas dikunci, dan hanya berubah lewat koreksi yang disetujui Kaprodi.
        Schema::create('class_grades', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('class_id')->constrained('class_offerings')->restrictOnDelete();
            $table->foreignUlid('student_id')->constrained('users')->restrictOnDelete();
            $table->decimal('final_score', 5, 2);
            $table->string('letter', 2);
            $table->decimal('points', 3, 2);
            $table->timestamps();

            $table->unique(['class_id', 'student_id']);
            $table->index('student_id');
        });

        Schema::table('class_offerings', function (Blueprint $table) {
            $table->timestamp('grades_locked_at')->nullable();
            $table->foreignUlid('grades_locked_by')->nullable()->constrained('users')->nullOnDelete();
        });

        // Koreksi nilai setelah kunci: diajukan Staf Akademik dengan alasan, diputuskan Kaprodi (BR-11).
        Schema::create('grade_corrections', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('class_grade_id')->constrained('class_grades')->restrictOnDelete();
            $table->foreignUlid('requested_by')->constrained('users')->restrictOnDelete();
            $table->string('reason', 500);
            $table->decimal('old_final_score', 5, 2);
            $table->decimal('new_final_score', 5, 2);
            $table->string('status', 10)->default('diajukan');
            $table->foreignUlid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        DB::statement('ALTER TABLE grade_components ADD CONSTRAINT grade_components_weight_check CHECK (weight BETWEEN 1 AND 100)');
        DB::statement('ALTER TABLE grade_scores ADD CONSTRAINT grade_scores_range_check CHECK (score BETWEEN 0 AND 100)');
        DB::statement('ALTER TABLE class_grades ADD CONSTRAINT class_grades_check CHECK (final_score BETWEEN 0 AND 100 AND points BETWEEN 0 AND 4 AND letter IN (\'A\', \'AB\', \'B\', \'BC\', \'C\', \'D\', \'E\'))');
        DB::statement('ALTER TABLE grade_corrections ADD CONSTRAINT grade_corrections_status_check CHECK (status IN (\'diajukan\', \'disetujui\', \'ditolak\') AND new_final_score BETWEEN 0 AND 100)');
        // Satu koreksi yang sedang menunggu per nilai.
        DB::statement("CREATE UNIQUE INDEX grade_corrections_one_pending ON grade_corrections (class_grade_id) WHERE status = 'diajukan'");
    }

    public function down(): void
    {
        Schema::dropIfExists('grade_corrections');
        Schema::table('class_offerings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('grades_locked_by');
            $table->dropColumn('grades_locked_at');
        });
        Schema::dropIfExists('class_grades');
        Schema::dropIfExists('grade_scores');
        Schema::dropIfExists('grade_components');
    }
};
