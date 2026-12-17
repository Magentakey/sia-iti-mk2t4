<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Materi dan tugas per kelas (teks dan tautan saja; unggah berkas menunggu penyimpanan privat).
        Schema::create('class_materials', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('class_id')->constrained('class_offerings')->restrictOnDelete();
            $table->string('kind', 10);
            $table->string('title', 150);
            $table->text('body')->nullable();
            $table->string('url', 500)->nullable();
            $table->timestamp('due_at')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['class_id', 'created_at']);
        });

        DB::statement("ALTER TABLE class_materials ADD CONSTRAINT class_materials_kind_check CHECK (kind IN ('materi', 'tugas'))");
        // Tenggat hanya untuk tugas.
        DB::statement("ALTER TABLE class_materials ADD CONSTRAINT class_materials_due_check CHECK (due_at IS NULL OR kind = 'tugas')");
    }

    public function down(): void
    {
        Schema::dropIfExists('class_materials');
    }
};
