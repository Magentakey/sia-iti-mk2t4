<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Forum kelas (v1.56.0): topik ditulis Dosen pengampu, komentar oleh Dosen dan peserta. Komentar tidak diubah atau dihapus lewat API.
        Schema::create('class_forum_posts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('class_id')->constrained('class_offerings')->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 150);
            $table->string('body', 2000);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['class_id', 'created_at']);
        });
        Schema::create('class_forum_comments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('post_id')->constrained('class_forum_posts')->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained('users')->restrictOnDelete();
            $table->string('body', 1000);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['post_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_forum_comments');
        Schema::dropIfExists('class_forum_posts');
    }
};
