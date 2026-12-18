<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Jenis ruang (teori atau lab) dan jenis ruang yang dibutuhkan mata kuliah. Semua data lama default teori. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->string('type', 10)->default('teori')->after('capacity');
        });
        Schema::table('courses', function (Blueprint $table) {
            $table->string('room_type', 10)->default('teori')->after('credits');
        });
    }

    public function down(): void
    {
        Schema::table('rooms', fn (Blueprint $table) => $table->dropColumn('type'));
        Schema::table('courses', fn (Blueprint $table) => $table->dropColumn('room_type'));
    }
};
