<?php

/*
 * FITUR SEMENTARA UNTUK DEMO: pindah akun tanpa login ulang (lihat docs/demo-switch.md untuk cara mematikan dan menghapus).
 * Mati secara bawaan. Hanya akun demo bawaan seeder yang boleh jadi asal maupun tujuan; akun lain tidak pernah bisa.
 */
return [
    'switch_enabled' => (bool) env('DEMO_ACCOUNT_SWITCH', false),
    'accounts' => [
        'admin', 'stafakademik', 'stafprodi', 'stafprodi.si', 'pimpinan', 'stafkeuangan', 'dekan', 'stafpka',
        'dosen01', 'dosen02', 'dosen03', 'dosen04', 'dosen05',
        'mahasiswa01', 'mahasiswa02', 'mahasiswa03', 'mahasiswa04', 'mahasiswa05', 'mahasiswa06', 'mahasiswa07', 'mahasiswa08',
        'mahasiswa09', 'mahasiswa10', 'mahasiswa11', 'mahasiswa12', 'mahasiswa13',
    ],
];
