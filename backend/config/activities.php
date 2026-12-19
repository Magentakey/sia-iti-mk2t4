<?php

/*
| Poin aktivitas dan prestasi mahasiswa (SKPI). Poin = dasar kategori x pengali tingkat, dihitung server saat
| aktivitas disetujui; Mahasiswa dan validator tidak mengetik poin sendiri. `required` = kategori yang wajib diikuti
| sekali; hanya pemberitahuan bertanda * di tampilan mahasiswa, tidak memblokir apa pun. `min_points` adalah cadangan syarat yudisium bila belum ada aturan SKKM yang cocok (skkm_rules, Staf PKA).
*/
return [
    'categories' => [
        'organisasi' => ['label' => 'Organisasi', 'base' => 2, 'required' => true],
        'kepanitiaan' => ['label' => 'Kepanitiaan', 'base' => 1],
        'lomba' => ['label' => 'Lomba dan prestasi', 'base' => 3],
        'pengabdian' => ['label' => 'Pengabdian masyarakat', 'base' => 2],
        'publikasi' => ['label' => 'Publikasi ilmiah', 'base' => 4, 'required' => true],
        'sertifikasi' => ['label' => 'Sertifikasi kompetensi', 'base' => 3],
        'magang' => ['label' => 'Magang dan kerja', 'base' => 3],
        'lainnya' => ['label' => 'Lainnya', 'base' => 1],
    ],
    'levels' => ['kampus' => 1, 'regional' => 2, 'nasional' => 3, 'internasional' => 4],
    'min_points' => (int) env('SKKM_DEFAULT_MIN_POINTS', 80),
];
