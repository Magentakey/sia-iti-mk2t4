<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Komentar pada satu materi atau satu tugas. Tidak diubah atau dihapus lewat API; ikut terhapus bersama induknya.
        Schema::create('class_comments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('material_id')->nullable()->constrained('class_materials')->cascadeOnDelete();
            $table->foreignUlid('assignment_id')->nullable()->constrained('class_assignments')->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained('users')->restrictOnDelete();
            $table->string('body', 1000);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['material_id', 'created_at']);
            $table->index(['assignment_id', 'created_at']);
        });
        DB::statement('ALTER TABLE class_comments ADD CONSTRAINT class_comments_parent_check CHECK ((material_id IS NULL) <> (assignment_id IS NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('class_comments');
    }
};
