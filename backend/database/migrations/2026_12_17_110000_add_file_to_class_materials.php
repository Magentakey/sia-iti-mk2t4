<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Satu lampiran per materi atau tugas, disimpan di disk privat. Nama di disk dibuat server, bukan dari klien.
        Schema::table('class_materials', function (Blueprint $table) {
            $table->string('file_path', 300)->nullable();
            $table->string('file_name', 150)->nullable();
            $table->string('file_mime', 100)->nullable();
            $table->unsignedInteger('file_size')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('class_materials', function (Blueprint $table) {
            $table->dropColumn(['file_path', 'file_name', 'file_mime', 'file_size']);
        });
    }
};
