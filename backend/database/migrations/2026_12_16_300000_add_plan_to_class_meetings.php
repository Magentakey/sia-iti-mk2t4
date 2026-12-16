<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pertemuan terjadwal (1 sampai 16) dibuat dari slot mingguan, lalu tiap pertemuan berdiri sendiri.
        // Baris lama tidak diubah: is_planned = false dan tetap dihitung seperti sebelumnya.
        Schema::table('class_meetings', function (Blueprint $table) {
            $table->boolean('is_planned')->default(false);
            $table->foreignUlid('room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('exam_type', 3)->nullable();
            $table->date('original_date')->nullable();
            $table->unsignedSmallInteger('original_start_minute')->nullable();
            $table->index('meeting_date');
        });
        DB::statement("ALTER TABLE class_meetings ADD CONSTRAINT class_meetings_exam_type CHECK (exam_type IN ('uts','uas'))");
        DB::statement('CREATE UNIQUE INDEX class_meetings_exam_unique ON class_meetings (class_id, exam_type) WHERE exam_type IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS class_meetings_exam_unique');
        DB::statement('ALTER TABLE class_meetings DROP CONSTRAINT IF EXISTS class_meetings_exam_type');
        Schema::table('class_meetings', function (Blueprint $table) {
            $table->dropIndex(['meeting_date']);
            $table->dropConstrainedForeignId('room_id');
            $table->dropColumn(['is_planned', 'opened_at', 'cancelled_at', 'exam_type', 'original_date', 'original_start_minute']);
        });
    }
};
