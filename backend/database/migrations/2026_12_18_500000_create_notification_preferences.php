<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Preferensi notifikasi per jenis (v1.55.0, dipakai Notifier). Tanpa baris = semua saluran aktif.
        // mode lonceng: hanya lonceng, tanpa email; mati: tidak ada notifikasi jenis itu sama sekali.
        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('mode', 10);
            $table->timestamps();
            $table->unique(['user_id', 'kind']);
        });
        DB::statement("ALTER TABLE notification_preferences ADD CONSTRAINT notification_preferences_mode_check CHECK (mode IN ('lonceng','mati'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_preferences');
    }
};
