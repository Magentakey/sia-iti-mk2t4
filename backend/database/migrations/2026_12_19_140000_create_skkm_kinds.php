<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// Katalog jenis kegiatan SKKM yang bisa diatur Staf PKA dan dosen terkait pada aktivitas (v1.75.0).
// Poin lama tidak dihitung ulang; `lomba` kini berarti peserta, juara memakai `lomba_juara`.
return new class extends Migration
{
    private const KINDS = [
        // key, label, dasar, dosen wajib, batas total, wajib diikuti
        ['organisasi', 'Organisasi (per periode kepengurusan)', 10, false, null, true],
        ['kepanitiaan', 'Kepanitiaan', 5, false, null, false],
        ['lomba', 'Lomba (peserta)', 8, true, null, false],
        ['lomba_juara', 'Lomba (juara 1-3)', 15, true, null, false],
        ['seminar', 'Seminar, pelatihan, workshop (peserta)', 3, false, 15, false],
        ['narasumber', 'Narasumber atau pembicara', 8, false, null, false],
        ['pengabdian', 'Pengabdian masyarakat', 8, true, null, false],
        ['publikasi', 'Publikasi ilmiah', 20, true, null, true],
        ['penelitian', 'Penelitian, HKI, karya', 15, true, null, false],
        ['sertifikasi', 'Sertifikasi kompetensi', 10, false, null, false],
        ['magang', 'Magang atau kerja di luar kurikulum', 10, false, null, false],
        ['wirausaha', 'Wirausaha', 10, false, null, false],
        ['lainnya', 'Lainnya', 3, false, null, false],
    ];

    public function up(): void
    {
        Schema::create('skkm_kinds', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('key', 30)->unique();
            $table->string('label', 80);
            $table->unsignedSmallInteger('base_points');
            $table->boolean('lecturer_required')->default(false);
            $table->unsignedSmallInteger('max_points')->nullable();
            $table->boolean('required')->default(false);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignUlid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE skkm_kinds ADD CONSTRAINT skkm_kinds_points_check CHECK (base_points <= 1000)');

        foreach (self::KINDS as $i => [$key, $label, $base, $lecturer, $max, $required]) {
            DB::table('skkm_kinds')->insert([
                'id' => (string) Str::ulid(), 'key' => $key, 'label' => $label, 'base_points' => $base, 'lecturer_required' => $lecturer,
                'max_points' => $max, 'required' => $required, 'active' => true, 'sort' => $i + 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        Schema::table('student_activities', function (Blueprint $table) {
            $table->foreignUlid('lecturer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('lecturer_status', 20)->nullable();
            $table->string('lecturer_note', 500)->nullable();
            $table->timestamp('lecturer_decided_at')->nullable();
            $table->index('lecturer_id');
        });
        DB::statement("ALTER TABLE student_activities ADD CONSTRAINT student_activities_lecturer_status_check CHECK (lecturer_status IS NULL OR lecturer_status IN ('menunggu','dikonfirmasi','ditolak'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE student_activities DROP CONSTRAINT IF EXISTS student_activities_lecturer_status_check');
        Schema::table('student_activities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lecturer_id');
            $table->dropColumn(['lecturer_status', 'lecturer_note', 'lecturer_decided_at']);
        });
        Schema::dropIfExists('skkm_kinds');
    }
};
