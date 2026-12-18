<?php

/*
 * Rekening tujuan transfer untuk bukti transfer mahasiswa (v1.52.0).
 * Nilai bawaan hanyalah CONTOH untuk demo, bukan rekening sungguhan. Di lingkungan nyata isi lewat .env.
 */
return [
    'bank' => [
        'name' => env('BILLING_BANK_NAME', 'BNI'),
        'account_number' => env('BILLING_BANK_ACCOUNT', '0123456789'),
        'account_name' => env('BILLING_BANK_HOLDER', 'Institut Teknologi dan Informasi (CONTOH)'),
        'demo' => (bool) env('BILLING_BANK_DEMO', true),
    ],
    /** Bukti yang masih menunggu per tagihan, supaya antrean Staf Keuangan tidak dibanjiri. */
    'max_pending_proofs' => 3,
    /** Cicilan dan denda (v1.53.0): denda satu kali per cicilan, persen dari bagian cicilan yang belum dibayar saat lewat jatuh tempo. */
    'max_installments' => 6,
    'late_fee_percent' => (float) env('BILLING_LATE_FEE_PERCENT', 2),
];
