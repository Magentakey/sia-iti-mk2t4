<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('author_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 150);
            $table->text('body');
            $table->string('audience', 30)->default('semua');   // semua atau nilai role
            $table->timestamps();
            $table->index('created_at');
        });

        Schema::create('letter_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('student_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 30);
            $table->string('purpose', 300);
            $table->string('status', 20)->default('diproses');
            $table->string('letter_number', 60)->nullable()->unique();
            $table->string('note', 500)->nullable();
            $table->foreignUlid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'created_at']);
            $table->index('status');
        });
        DB::statement("ALTER TABLE letter_requests ADD CONSTRAINT letter_requests_status_check CHECK (status IN ('diproses','ditolak','selesai','diambil'))");
        DB::statement("ALTER TABLE letter_requests ADD CONSTRAINT letter_requests_type_check CHECK (type IN ('aktif_kuliah','kelakuan_baik','pengantar_magang','keterangan_nilai','lainnya'))");
        // Surat selesai atau diambil wajib bernomor.
        DB::statement("ALTER TABLE letter_requests ADD CONSTRAINT letter_requests_number_check CHECK (status NOT IN ('selesai','diambil') OR letter_number IS NOT NULL)");
    }

    public function down(): void
    {
        Schema::dropIfExists('letter_requests');
        Schema::dropIfExists('announcements');
    }
};
