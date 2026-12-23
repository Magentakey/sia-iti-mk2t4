<?php

/*
| Zona waktu kampus. Jadwal kelas disimpan sebagai jam dinding (menit sejak 00.00), jadi pembukaan dan kunci
| presensi dihitung dengan jam server pada zona ini (BR: kunci perubahan mengikuti waktu server, bukan klien).
*/
return [
    'timezone' => env('ACADEMIC_TIMEZONE', 'Asia/Jakarta'),
    'seed_version' => env('SEED_VERSION', 1),
];
