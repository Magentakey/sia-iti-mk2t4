<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Mata kuliah: prodi pemilik. NULL = mata kuliah umum (dipakai lintas prodi, hanya dikelola Staf Akademik).
        Schema::table('courses', function (Blueprint $table) {
            $table->foreignUlid('study_program_id')->nullable()->constrained('study_programs')->restrictOnDelete();
            $table->index('study_program_id');
        });

        // Kelas: prodi penyelenggara. Dasar pembatasan Staf Prodi (STRIDE I-02 temuan 9).
        Schema::table('class_offerings', function (Blueprint $table) {
            $table->foreignUlid('study_program_id')->nullable()->constrained('study_programs')->restrictOnDelete();
            $table->index('study_program_id');
        });

        // Data lama: ikut prodi dosen pengampu; yang tak berprodi jatuh ke prodi pertama menurut kode.
        DB::statement('UPDATE class_offerings SET study_program_id = (SELECT study_program_id FROM users WHERE users.id = class_offerings.lecturer_id) WHERE study_program_id IS NULL');
        DB::statement('UPDATE class_offerings SET study_program_id = (SELECT id FROM study_programs ORDER BY code LIMIT 1) WHERE study_program_id IS NULL');

        if (DB::table('class_offerings')->whereNull('study_program_id')->exists()) {
            throw new RuntimeException('Ada kelas tanpa prodi dan belum ada program studi. Buat program studi dulu.');
        }

        DB::statement('ALTER TABLE class_offerings ALTER COLUMN study_program_id SET NOT NULL');

        // Kurikulum per prodi dan tahun berlaku. Kurikulum arsip terkunci.
        Schema::create('curricula', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('study_program_id')->constrained('study_programs')->restrictOnDelete();
            $table->string('name', 100);
            $table->unsignedSmallInteger('year');
            $table->string('status', 10)->default('draf');
            $table->timestamps();

            $table->unique(['study_program_id', 'year']);
        });

        // Susunan mata kuliah dalam kurikulum: semester dan jenis. SKS diambil dari mata kuliah.
        Schema::create('curriculum_courses', function (Blueprint $table) {
            $table->foreignUlid('curriculum_id')->constrained('curricula')->cascadeOnDelete();
            $table->foreignUlid('course_id')->constrained('courses')->restrictOnDelete();
            $table->unsignedTinyInteger('semester');
            $table->string('type', 10);

            $table->primary(['curriculum_id', 'course_id']);
            $table->index('course_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_courses');
        Schema::dropIfExists('curricula');

        Schema::table('class_offerings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('study_program_id');
        });
        Schema::table('courses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('study_program_id');
        });
    }
};
