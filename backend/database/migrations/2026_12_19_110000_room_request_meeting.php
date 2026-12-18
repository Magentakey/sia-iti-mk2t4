<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Pengajuan ruang yang dibuat dari form ganti ruang tertaut ke pertemuannya, supaya bisa diterapkan dengan satu tombol (v1.73.2).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_requests', function (Blueprint $table) {
            $table->foreignUlid('meeting_id')->nullable()->after('requested_by')->constrained('class_meetings')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('room_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('meeting_id');
        });
    }
};
