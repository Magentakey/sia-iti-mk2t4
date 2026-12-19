<?php

/*
| Aturan SKKM. Minimal poin per angkatan dan prodi diatur Staf PKA (tabel skkm_rules). Nilai di sini hanya cadangan
| bila belum ada aturan yang cocok untuk seorang mahasiswa. Dipakai untuk syarat mengajukan tugas akhir; syarat
| yudisium memakai cadangan config/activities.php (min_points) yang bernilai sama secara bawaan.
*/
return [
    'default_min_points' => (int) env('SKKM_DEFAULT_MIN_POINTS', 80),
    // Pengingat (skkm:remind, v1.76.0): angkatan yang sudah berkuliah minimal N tahun diingatkan bila poin kurang;
    // dosen terkait diingatkan setelah N hari menunggu; Staf PKA diingatkan pengajuan yang menunggu lebih dari N hari.
    'remind_after_years' => (int) env('SKKM_REMIND_AFTER_YEARS', 2),
    'remind_lecturer_days' => (int) env('SKKM_REMIND_LECTURER_DAYS', 3),
    'remind_staff_days' => (int) env('SKKM_REMIND_STAFF_DAYS', 7),
];
