<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// Banyak berkas bukti per pengajuan SKKM, maksimal 3 (v1.75.1). Berkas tunggal lama dipindah jadi baris pertama.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_evidences', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('activity_id')->constrained('student_activities')->cascadeOnDelete();
            $table->string('file_path');
            $table->string('file_name', 150);
            $table->string('file_mime', 100);
            $table->unsignedInteger('file_size');
            $table->timestamps();
            $table->index('activity_id');
        });

        DB::table('student_activities')->whereNotNull('file_path')->orderBy('id')->each(function ($r) {
            DB::table('activity_evidences')->insert([
                'id' => (string) Str::ulid(), 'activity_id' => $r->id, 'file_path' => $r->file_path, 'file_name' => $r->file_name ?? 'berkas',
                'file_mime' => $r->file_mime ?? 'application/octet-stream', 'file_size' => (int) $r->file_size, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        Schema::table('student_activities', function (Blueprint $table) {
            $table->dropColumn(['file_path', 'file_name', 'file_mime', 'file_size']);
        });
    }

    public function down(): void
    {
        Schema::table('student_activities', function (Blueprint $table) {
            $table->string('file_path')->nullable();
            $table->string('file_name', 150)->nullable();
            $table->string('file_mime', 100)->nullable();
            $table->unsignedInteger('file_size')->nullable();
        });

        DB::table('activity_evidences')->orderBy('created_at')->orderBy('id')->get()->unique('activity_id')->each(function ($e) {
            DB::table('student_activities')->where('id', $e->activity_id)->update(['file_path' => $e->file_path, 'file_name' => $e->file_name, 'file_mime' => $e->file_mime, 'file_size' => $e->file_size]);
        });
        Schema::dropIfExists('activity_evidences');
    }
};
