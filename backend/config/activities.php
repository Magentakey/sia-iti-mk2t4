<?php

/*
| Poin aktivitas dan prestasi mahasiswa (SKKM dan SKPI). Poin = dasar jenis x pengali tingkat, dihitung server saat
| aktivitas disetujui; Mahasiswa dan validator tidak mengetik poin sendiri. Katalog jenis (dasar poin, dosen wajib,
| batas total, penanda * wajib diikuti) ada di tabel `skkm_kinds` dan diatur Staf PKA. `min_points` adalah cadangan
| syarat yudisium bila belum ada aturan SKKM yang cocok (skkm_rules, Staf PKA).
*/
return [
    'levels' => ['kampus' => 1, 'regional' => 1.5, 'nasional' => 2, 'internasional' => 3],
    'min_points' => (int) env('SKKM_DEFAULT_MIN_POINTS', 80),
];
