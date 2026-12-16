<?php

/*
 * Pengajuan surat. Surat yang terbit memuat QR dan tanda tangan digital internal (Ed25519); tanda tangan manual pada
 * hasil cetak tetap tersedia. Lihat docs/letters-signing.md untuk membuat kunci dan menyalakannya di server.
 */
return [
    // Pengajuan diproses lebih lama dari ini (hari kalender) ditandai terlambat.
    'sla_days' => (int) env('LETTER_SLA_DAYS', 3),
    // Maksimal pengajuan berstatus diproses per mahasiswa.
    'max_open' => 3,
    // Kop dan penandatangan pada templat cetak. Kota dikosongkan bila belum ditetapkan tim.
    'institution' => env('LETTER_INSTITUTION', 'Institut Teknologi dan Informasi'),
    'office' => env('LETTER_OFFICE', 'Biro Akademik'),
    'signer_title' => env('LETTER_SIGNER_TITLE', 'Kepala Biro Akademik'),
    // Nama pejabat penanda tangan (opsional). Dibekukan ke isi surat saat terbit.
    'signer_name' => env('LETTER_SIGNER_NAME', ''),
    'city' => env('LETTER_CITY', ''),
    // Alamat dasar tautan di QR (alamat frontend publik). Tidak bisa diubah pada surat yang sudah dicetak.
    'verify_url' => rtrim((string) env('LETTER_VERIFY_URL', env('FRONTEND_URL', 'http://localhost:5173')), '/'),
    'signing' => [
        'key_id' => env('LETTER_SIGNING_KEY_ID', 'k1'),
        // Benih kunci Ed25519 (32 byte, base64). Buat dengan `php artisan letters:keygen`. Tanpa ini di luar lokal,
        // surat tetap terbit tetapi tanpa QR dan tanda tangan digital.
        'seed' => env('LETTER_SIGNING_KEY'),
        // Hanya lokal dan tes: turunkan kunci dari APP_KEY supaya QR bisa dicoba tanpa pengaturan.
        'dev_fallback' => in_array(env('APP_ENV', 'production'), ['local', 'testing'], true),
        // Kunci publik lama untuk memverifikasi surat yang ditandatangani sebelum rotasi: {"k1":"<base64>"}.
        'old_public_keys' => json_decode((string) env('LETTER_OLD_PUBLIC_KEYS', '{}'), true) ?: [],
    ],
];
