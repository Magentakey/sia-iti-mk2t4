<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_periods', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('academic_year', 9);
            $table->string('semester', 10);
            $table->string('status', 10)->default('draft');
            $table->timestamp('krs_open_at')->nullable();
            $table->timestamp('krs_close_at')->nullable();
            $table->timestamp('krs_change_open_at')->nullable();
            $table->timestamp('krs_change_close_at')->nullable();
            $table->timestamp('class_start_at')->nullable();
            $table->timestamp('class_end_at')->nullable();
            $table->timestamp('grade_open_at')->nullable();
            $table->timestamp('grade_close_at')->nullable();
            $table->timestamps();

            $table->unique(['academic_year', 'semester']);
        });

        // Hanya satu periode berstatus aktif pada satu waktu (aturan domain), dijaga juga di database.
        DB::statement("CREATE UNIQUE INDEX academic_periods_single_active ON academic_periods (status) WHERE status = 'aktif'");

        Schema::create('courses', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('code', 20)->unique();
            $table->string('name', 150);
            $table->unsignedTinyInteger('credits');
            $table->timestamps();
        });

        Schema::create('course_prerequisites', function (Blueprint $table) {
            $table->foreignUlid('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignUlid('prerequisite_id')->constrained('courses')->cascadeOnDelete();

            $table->primary(['course_id', 'prerequisite_id']);
        });

        Schema::create('class_offerings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('course_id')->constrained('courses')->restrictOnDelete();
            $table->foreignUlid('period_id')->constrained('academic_periods')->restrictOnDelete();
            $table->foreignUlid('lecturer_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 20);
            $table->unsignedSmallInteger('quota');
            $table->unsignedSmallInteger('filled')->default(0);
            $table->timestamps();

            $table->unique(['course_id', 'period_id', 'name']);
            $table->index('period_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_offerings');
        Schema::dropIfExists('course_prerequisites');
        Schema::dropIfExists('courses');
        Schema::dropIfExists('academic_periods');
    }
};
