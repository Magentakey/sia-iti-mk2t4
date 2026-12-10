<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Komentar per pertemuan pembelajaran (dosen mengabarkan halangan, mahasiswa menanggapi). Komentar tidak diubah/dihapus lewat API.
        Schema::create('meeting_comments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('class_id')->constrained('class_offerings')->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->foreignUlid('user_id')->constrained('users')->restrictOnDelete();
            $table->string('body', 1000);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['class_id', 'number', 'created_at']);
        });
        DB::statement('ALTER TABLE meeting_comments ADD CONSTRAINT meeting_comments_number_check CHECK (number BETWEEN 1 AND 16)');
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_comments');
    }
};
