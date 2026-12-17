<?php

use App\Support\MeetingPlanner;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pertemuan tidak lagi bisa dibatalkan: yang pernah dibatalkan diaktifkan kembali.
        DB::table('class_meetings')->whereNotNull('cancelled_at')->update(['cancelled_at' => null]);

        Schema::table('class_materials', function (Blueprint $table) {
            // Ditunda sampai commit: penyusunan ulang jadwal menghapus lalu menyisipkan baris dengan id yang sama.
            $table->foreignUlid('meeting_id')->nullable()->constrained('class_meetings')->deferrable()->initiallyImmediate(false);
            $table->index(['meeting_id', 'created_at']);
        });

        // Data lama dipindah ke pertemuan pertama kelasnya.
        foreach (DB::table('class_materials')->distinct()->pluck('class_id') as $classId) {
            MeetingPlanner::sync($classId);
            $first = DB::table('class_meetings')->where('class_id', $classId)->orderBy('number')->value('id');
            if ($first !== null) {
                DB::table('class_materials')->where('class_id', $classId)->update(['meeting_id' => $first]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('class_materials', function (Blueprint $table) {
            $table->dropForeign(['meeting_id']);
            $table->dropIndex(['meeting_id', 'created_at']);
            $table->dropColumn('meeting_id');
        });
    }
};
