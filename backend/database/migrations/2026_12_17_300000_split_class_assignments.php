<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SHARED = ['id', 'class_id', 'meeting_id', 'title', 'body', 'url', 'due_at', 'created_by',
        'file_path', 'file_name', 'file_mime', 'file_size', 'created_at', 'updated_at'];

    public function up(): void
    {
        // Tugas dipisah dari materi: nanti punya pengumpulan dan nilai. allow_late dan komponen nilai disiapkan.
        Schema::create('class_assignments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('class_id')->constrained('class_offerings')->restrictOnDelete();
            $table->foreignUlid('meeting_id')->nullable()->constrained('class_meetings')->deferrable()->initiallyImmediate(false);
            $table->string('title', 150);
            $table->text('body')->nullable();
            $table->string('url', 500)->nullable();
            $table->timestamp('due_at');
            $table->boolean('allow_late')->default(false);
            $table->foreignUlid('grade_component_id')->nullable()->constrained('grade_components')->nullOnDelete();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('file_path', 300)->nullable();
            $table->string('file_name', 150)->nullable();
            $table->string('file_mime', 100)->nullable();
            $table->unsignedInteger('file_size')->nullable();
            $table->timestamps();
            $table->index(['class_id', 'created_at']);
            $table->index(['meeting_id', 'created_at']);
        });

        // Id dipertahankan, jadi lampiran dan riwayat audit tetap merujuk baris yang sama.
        DB::table('class_assignments')->insertUsing(self::SHARED, DB::table('class_materials')->where('kind', 'tugas')->select(self::SHARED));
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        DB::table('class_materials')->where('kind', 'tugas')->delete();
        DB::statement("ALTER TABLE class_materials ADD CONSTRAINT class_materials_only_check CHECK (kind = 'materi')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE class_materials DROP CONSTRAINT class_materials_only_check');
        DB::table('class_materials')->insertUsing(
            [...self::SHARED, 'kind'],
            DB::table('class_assignments')->select(self::SHARED)->selectRaw("'tugas'"),
        );
        Schema::dropIfExists('class_assignments');
    }
};
