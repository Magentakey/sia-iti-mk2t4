<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assignment_submission_logs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('assignment_id')->constrained('class_assignments')->restrictOnDelete();
            $table->foreignUlid('student_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 20);
            $table->boolean('late')->default(false);
            $table->text('entry');
            $table->timestamp('created_at');
            $table->index(['assignment_id', 'student_id', 'created_at']);
        });

        // Pengumpulan lama hanya menyimpan versi terakhir, jadi itu yang menjadi catatan pertamanya.
        $rows = DB::table('assignment_submissions as s')->join('class_assignments as a', 'a.id', '=', 's.assignment_id')
            ->get(['s.*', 'a.due_at']);
        foreach ($rows as $s) {
            DB::table('assignment_submission_logs')->insert([
                'id' => (string) Str::ulid(), 'assignment_id' => $s->assignment_id, 'student_id' => $s->student_id,
                'action' => 'kirim', 'late' => $s->submitted_at > $s->due_at, 'created_at' => $s->submitted_at,
                'entry' => trim(($s->body ?? '').($s->file_name ? "\nBerkas: {$s->file_name}" : '')),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assignment_submission_logs');
    }
};
