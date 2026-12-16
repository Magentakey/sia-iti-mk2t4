<?php

/*
| Kuesioner evaluasi dosen oleh mahasiswa (EDOM). Skala 1 (sangat kurang) sampai 5 (sangat baik).
| Hanya kelas di KRS periode aktif yang sudah disetujui yang dievaluasi.
| Nilai kelas tersebut baru terbuka di KHS dan transkrip mahasiswa setelah kuesioner kelas itu diisi.
| Hasil untuk dosen hanya berupa rata-rata dan baru tampil bila penjawab minimal `min_respondents` (anonimitas).
*/
return [
    'questions' => [
        'materi' => 'Materi kuliah disampaikan jelas dan runtut.',
        'kesiapan' => 'Dosen siap dan tepat waktu dalam mengajar.',
        'interaksi' => 'Dosen terbuka terhadap pertanyaan dan diskusi.',
        'penilaian' => 'Penilaian adil dan sesuai yang disampaikan di awal.',
        'umpan_balik' => 'Tugas dan ujian mendapat umpan balik yang memadai.',
    ],
    'min_respondents' => 3,
];
