<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assignment_submissions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('assignment_id')->constrained('class_assignments')->restrictOnDelete();
            $table->foreignUlid('student_id')->constrained('users')->restrictOnDelete();
            $table->text('body')->nullable();
            $table->string('file_path', 300)->nullable();
            $table->string('file_name', 150)->nullable();
            $table->unsignedInteger('file_size')->nullable();
            $table->timestamp('submitted_at');
            $table->unsignedSmallInteger('score')->nullable();
            $table->text('feedback')->nullable();
            $table->timestamp('graded_at')->nullable();
            $table->timestamps();
            $table->unique(['assignment_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assignment_submissions');
    }
};
