<?php

/* Pengajuan surat. Tanda tangan dibubuhkan manual pada hasil cetak (belum ada tanda tangan digital). */
return [
    // Pengajuan diproses lebih lama dari ini (hari kalender) ditandai terlambat.
    'sla_days' => (int) env('LETTER_SLA_DAYS', 3),
    // Maksimal pengajuan berstatus diproses per mahasiswa.
    'max_open' => 3,
    // Kop dan penandatangan pada templat cetak. Kota dikosongkan bila belum ditetapkan tim.
    'institution' => env('LETTER_INSTITUTION', 'Institut Teknologi dan Informasi'),
    'office' => env('LETTER_OFFICE', 'Biro Akademik'),
    'signer_title' => env('LETTER_SIGNER_TITLE', 'Kepala Biro Akademik'),
    'city' => env('LETTER_CITY', ''),
];
