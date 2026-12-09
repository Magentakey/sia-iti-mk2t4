<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('code', 20)->unique();
            $table->string('name', 100);
            $table->unsignedSmallInteger('capacity');
            $table->string('status', 10)->default('aktif');
            $table->timestamps();
        });

        // Kaprodi: satu dosen per program studi, dan satu dosen hanya boleh memimpin satu prodi.
        Schema::table('study_programs', function (Blueprint $table) {
            $table->foreignUlid('head_id')->nullable()->unique()->constrained('users')->nullOnDelete();
        });

        // Dosen PA: riwayat penugasan dipertahankan (ended_at), bukan ditimpa.
        Schema::create('advisor_assignments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('student_id')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('lecturer_id')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->useCurrent();
            $table->timestamp('ended_at')->nullable();
            $table->index('lecturer_id');
        });

        // Satu mahasiswa hanya punya satu Dosen PA aktif pada satu waktu, dijaga juga di database.
        DB::statement('CREATE UNIQUE INDEX advisor_assignments_one_active ON advisor_assignments (student_id) WHERE ended_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('advisor_assignments');
        Schema::table('study_programs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('head_id');
        });
        Schema::dropIfExists('rooms');
    }
};
