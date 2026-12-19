<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Aturan minimal poin SKKM per angkatan dan prodi (v1.74.0). Angkatan atau prodi kosong berarti berlaku untuk semua.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('skkm_rules', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedSmallInteger('entry_year')->nullable();
            $table->foreignUlid('study_program_id')->nullable()->constrained('study_programs')->cascadeOnDelete();
            $table->unsignedSmallInteger('min_points');
            $table->string('note', 200)->nullable();
            $table->foreignUlid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE skkm_rules ADD CONSTRAINT skkm_rules_entry_year_check CHECK (entry_year IS NULL OR entry_year BETWEEN 2000 AND 2100)');
        DB::statement('ALTER TABLE skkm_rules ADD CONSTRAINT skkm_rules_points_check CHECK (min_points <= 1000)');
        // Satu aturan per cakupan; NULL dihitung sebagai "semua" supaya cakupan kosong tidak bisa ganda.
        DB::statement("CREATE UNIQUE INDEX skkm_rules_scope_unique ON skkm_rules (COALESCE(entry_year, 0), COALESCE(study_program_id, ''))");
    }

    public function down(): void
    {
        Schema::dropIfExists('skkm_rules');
    }
};
