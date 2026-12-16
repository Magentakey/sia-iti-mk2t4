<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Semua kolom nullable: surat lama (sebelum v1.30.0) tidak berubah dan tetap dicetak tanpa QR.
        Schema::table('letter_requests', function (Blueprint $table) {
            // Kode acak 128 bit di QR. Unik; banyak baris boleh null.
            $table->string('verify_code', 40)->nullable()->unique();
            // SHA-256 isi beku kanonik, dan tanda tangan Ed25519 (base64) atas nomor, waktu terbit, hash, kode, dan id kunci.
            $table->string('content_hash', 64)->nullable();
            $table->text('signature')->nullable();
            $table->string('signature_key_id', 30)->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->unsignedInteger('verify_count')->default(0);
            $table->timestamp('last_verified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('letter_requests', function (Blueprint $table) {
            $table->dropUnique(['verify_code']);
            $table->dropColumn(['verify_code', 'content_hash', 'signature', 'signature_key_id', 'signed_at', 'verify_count', 'last_verified_at']);
        });
    }
};
