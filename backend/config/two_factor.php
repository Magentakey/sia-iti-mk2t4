<?php

return [
    // Verifikasi dua langkah (TOTP, Google Authenticator) wajib untuk semua role. Matikan hanya untuk pengujian/dev lama.
    'enforced' => (bool) env('TWO_FACTOR_ENFORCED', true),
    'issuer' => env('TWO_FACTOR_ISSUER', 'SIA ITI'),
    // Tantangan login (setelah password benar) berlaku sebentar dan membatasi percobaan kode.
    'challenge_ttl_seconds' => (int) env('TWO_FACTOR_CHALLENGE_TTL', 300),
    'max_attempts' => 5,
    'recovery_codes' => 8,
];
