<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Jenis baru cuti_akademik (tidak meniadakan kuliah; staf atau dosen menyesuaikan jadwal sendiri) dan asal data.
        DB::statement('ALTER TABLE academic_events DROP CONSTRAINT academic_events_check');
        DB::statement("ALTER TABLE academic_events ADD CONSTRAINT academic_events_check CHECK (kind IN ('kegiatan','seminar','libur','cuti_bersama','cuti_akademik','ujian','lainnya') AND end_date >= start_date)");
        Schema::table('academic_events', function (Blueprint $table) {
            $table->string('source', 10)->default('manual');
        });
        DB::statement("ALTER TABLE academic_events ADD CONSTRAINT academic_events_source_check CHECK (source IN ('manual','resmi'))");

        // Tahun yang sudah diisi libur resminya: libur resmi yang dihapus staf tidak muncul lagi saat sinkron berikutnya.
        Schema::create('holiday_syncs', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->primary();
            $table->timestamp('synced_at');
            $table->unsignedSmallInteger('inserted')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holiday_syncs');
        DB::statement('ALTER TABLE academic_events DROP CONSTRAINT IF EXISTS academic_events_source_check');
        Schema::table('academic_events', function (Blueprint $table) {
            $table->dropColumn('source');
        });
        DB::statement('ALTER TABLE academic_events DROP CONSTRAINT academic_events_check');
        DB::statement("ALTER TABLE academic_events ADD CONSTRAINT academic_events_check CHECK (kind IN ('kegiatan','seminar','libur','cuti_bersama','ujian','lainnya') AND end_date >= start_date)");
    }
};
