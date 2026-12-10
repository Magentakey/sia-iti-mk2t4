<?php

return [
    // Setelah password benar, login wajib diverifikasi dengan kode 6 digit yang dikirim ke email akun (semua role).
    // Matikan hanya untuk pengembangan lama; tes memakai false kecuali tes verifikasi.
    'enabled' => (bool) env('LOGIN_EMAIL_VERIFICATION', true),
    'code_ttl_seconds' => (int) env('LOGIN_CODE_TTL', 600),
    'max_attempts' => 5,
    'resend_seconds' => 60,
    'max_resends' => 3,
];
