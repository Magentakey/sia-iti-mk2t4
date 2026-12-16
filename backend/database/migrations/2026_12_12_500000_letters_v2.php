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
        // Jenis surat dikelola dari data (Staf Akademik), bukan lagi daftar tetap di kode.
        Schema::create('letter_types', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('code', 30)->unique();
            $table->string('label', 80);
            $table->boolean('active')->default(true);
            $table->boolean('builtin')->default(false);
            // Staf Prodi boleh memproses jenis ini untuk mahasiswa prodinya (Staf Akademik selalu boleh).
            $table->boolean('prodi_can_process')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });
        $now = now();
        foreach ([
            ['aktif_kuliah', 'Surat keterangan aktif kuliah', false],
            ['kelakuan_baik', 'Surat keterangan kelakuan baik', false],
            ['pengantar_magang', 'Surat pengantar magang atau KP', true],
            ['keterangan_nilai', 'Surat keterangan nilai', true],
            ['lainnya', 'Lainnya', false],
        ] as $i => [$code, $label, $prodi]) {
            DB::table('letter_types')->insert([
                'id' => (string) Str::ulid(), 'code' => $code, 'label' => $label, 'active' => true, 'builtin' => true,
                'prodi_can_process' => $prodi, 'position' => $i + 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        Schema::table('letter_requests', function (Blueprint $table) {
            $table->unsignedSmallInteger('copies')->default(1);
            $table->json('details')->nullable();
            $table->timestamp('issued_at')->nullable();
            // Isi surat dibekukan saat diterbitkan, supaya cetak ulang sama dengan aslinya.
            $table->json('content')->nullable();
        });
        DB::statement('ALTER TABLE letter_requests ADD CONSTRAINT letter_requests_copies_check CHECK (copies BETWEEN 1 AND 5)');
        DB::statement('UPDATE letter_requests SET issued_at = decided_at WHERE letter_number IS NOT NULL');

        // Jenis kini rujukan ke letter_types; status bertambah "dibatalkan" (oleh mahasiswa selama masih diproses).
        DB::statement('ALTER TABLE letter_requests DROP CONSTRAINT letter_requests_type_check');
        Schema::table('letter_requests', function (Blueprint $table) {
            $table->foreign('type')->references('code')->on('letter_types')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE letter_requests DROP CONSTRAINT letter_requests_status_check');
        DB::statement("ALTER TABLE letter_requests ADD CONSTRAINT letter_requests_status_check CHECK (status IN ('diproses','ditolak','selesai','diambil','dibatalkan'))");
    }

    public function down(): void
    {
        DB::statement("DELETE FROM letter_requests WHERE status = 'dibatalkan'");
        DB::statement('ALTER TABLE letter_requests DROP CONSTRAINT letter_requests_status_check');
        DB::statement("ALTER TABLE letter_requests ADD CONSTRAINT letter_requests_status_check CHECK (status IN ('diproses','ditolak','selesai','diambil'))");
        Schema::table('letter_requests', function (Blueprint $table) {
            $table->dropForeign(['type']);
        });
        DB::statement("DELETE FROM letter_requests WHERE type NOT IN ('aktif_kuliah','kelakuan_baik','pengantar_magang','keterangan_nilai','lainnya')");
        DB::statement("ALTER TABLE letter_requests ADD CONSTRAINT letter_requests_type_check CHECK (type IN ('aktif_kuliah','kelakuan_baik','pengantar_magang','keterangan_nilai','lainnya'))");
        DB::statement('ALTER TABLE letter_requests DROP CONSTRAINT letter_requests_copies_check');
        Schema::table('letter_requests', function (Blueprint $table) {
            $table->dropColumn(['copies', 'details', 'issued_at', 'content']);
        });
        Schema::dropIfExists('letter_types');
    }
};
