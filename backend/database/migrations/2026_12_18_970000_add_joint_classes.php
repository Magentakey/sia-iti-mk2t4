<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Kelas gabungan lintas prodi (v1.70.0): kelas tanpa prodi tunggal, dengan daftar prodi peserta.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('class_offerings', function (Blueprint $table) {
            $table->boolean('is_joint')->default(false);
        });
        DB::statement('ALTER TABLE class_offerings ALTER COLUMN study_program_id DROP NOT NULL');
        // Kelas biasa wajib berprodi; kelas gabungan tidak punya prodi tunggal.
        DB::statement('ALTER TABLE class_offerings ADD CONSTRAINT class_offerings_joint_program CHECK (is_joint = (study_program_id IS NULL))');

        Schema::create('class_offering_programs', function (Blueprint $table) {
            $table->foreignUlid('class_id')->constrained('class_offerings')->cascadeOnDelete();
            $table->foreignUlid('study_program_id')->constrained('study_programs')->restrictOnDelete();
            $table->primary(['class_id', 'study_program_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_offering_programs');
        DB::statement('ALTER TABLE class_offerings DROP CONSTRAINT IF EXISTS class_offerings_joint_program');
        DB::table('class_offerings')->where('is_joint', true)->delete();
        DB::statement('ALTER TABLE class_offerings ALTER COLUMN study_program_id SET NOT NULL');
        Schema::table('class_offerings', function (Blueprint $table) {
            $table->dropColumn('is_joint');
        });
    }
};
