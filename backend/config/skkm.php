<?php

/*
| Aturan SKKM. Minimal poin per angkatan dan prodi diatur Staf PKA (tabel skkm_rules). Nilai di sini hanya cadangan
| bila belum ada aturan yang cocok untuk seorang mahasiswa. Dipakai untuk syarat mengajukan tugas akhir; syarat
| yudisium memakai cadangan config/activities.php (min_points) yang bernilai sama secara bawaan.
*/
return [
    'default_min_points' => (int) env('SKKM_DEFAULT_MIN_POINTS', 80),
];
