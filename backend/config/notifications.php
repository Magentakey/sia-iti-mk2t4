<?php

return [
    // Alamat frontend untuk tautan di email.
    'frontend_url' => rtrim(env('FRONTEND_URL', 'http://localhost:5173'), '/'),
    // Pengingat jadwal akademik: dikirim sehari sebelum kegiatan mulai, mulai jam ini (zona kampus).
    'event_remind_hour' => (int) env('NOTIFY_EVENT_HOUR', 7),
    // Pengingat jadwal pembelajaran: menit sebelum pertemuan mulai.
    'meeting_remind_minutes' => (int) env('NOTIFY_MEETING_MINUTES', 120),
];
