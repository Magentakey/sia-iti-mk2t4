<?php

/*
|--------------------------------------------------------------------------
| Sesi login: access token dan refresh token (STRIDE S-02)
|--------------------------------------------------------------------------
| Access token (Sanctum) pendek dan dipegang frontend di memori. Refresh token
| acak, dikirim hanya lewat cookie httpOnly, disimpan di server sebagai hash,
| dirotasi setiap dipakai. Ringkasan: docs/api-conventions.md.
|
| SameSite strict memerlukan frontend dan API berada di situs yang sama.
| Di lokal pakai http://localhost:5173 dan http://localhost:8000 (bukan 127.0.0.1).
*/

return [
    'access_ttl_minutes' => 15,
    'refresh_ttl_days' => 7,
    // Batas mutlak satu rantai sesi: setelah ini wajib login ulang walau terus dirotasi.
    'family_ttl_days' => 30,
    // Pemakaian ulang token lama dalam jeda ini dianggap permintaan ganda yang sah (dua tab), bukan pencurian.
    'reuse_grace_seconds' => 10,

    // Token reset password (S-03): acak, sekali pakai, hanya hash yang disimpan.
    'reset_ttl_minutes' => 30,
    // Maks permintaan lupa password per email per jam (selain throttle per IP di route).
    'reset_requests_per_hour' => 3,
    // Alamat frontend untuk tautan di email.
    'frontend_url' => rtrim(env('FRONTEND_URL', 'http://localhost:5173'), '/'),

    'cookie' => [
        'name' => 'refresh_token',
        'path' => '/api/v1/auth',
        'secure' => (bool) env('REFRESH_COOKIE_SECURE', ! in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)),
        'same_site' => env('REFRESH_COOKIE_SAMESITE', 'strict'),
    ],
];
