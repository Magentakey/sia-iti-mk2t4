<?php

use App\Enums\Role;

/*
|--------------------------------------------------------------------------
| Matriks izin (RBAC)
|--------------------------------------------------------------------------
| izin => daftar role yang boleh. Izin yang tidak terdaftar ditolak (default tolak).
| Ini sumber kebenaran; tes tests/Feature/AuthorizationTest menguji setiap sel
| matriks. Pembatasan lanjutan (prodi sendiri, Dosen PA, kepemilikan) dilakukan
| oleh Policy per modul, bukan di sini. Ringkasan: docs/rbac.md.
*/

$semua = array_map(fn (Role $r) => $r->value, Role::cases());

return [
    'master.read' => $semua,
    // Lonceng notifikasi milik sendiri: semua role.
    'notification.own' => $semua,
    'study_program.write' => [Role::Admin->value, Role::StafAkademik->value],
    'study_program.head' => [Role::Admin->value, Role::StafAkademik->value],
    'room.write' => [Role::Admin->value, Role::StafAkademik->value],
    'advisor.read' => [Role::Admin->value, Role::StafAkademik->value, Role::StafProdi->value],
    'advisor.manage' => [Role::StafAkademik->value, Role::StafProdi->value],
    'period.write' => [Role::StafAkademik->value],
    'course.write' => [Role::StafAkademik->value, Role::StafProdi->value],
    'class.write' => [Role::StafAkademik->value, Role::StafProdi->value],
    'curriculum.write' => [Role::StafAkademik->value, Role::StafProdi->value],
    // KRS: Mahasiswa mengisi KRS sendiri; baca oleh Dosen (bimbingan, prodi yang dipimpin), Staf Prodi (prodinya),
    // Staf Akademik, Admin; keputusan tahap 1 oleh Dosen PA, tahap 2 oleh Staf Prodi prodi mahasiswa (relasi dicek di controller).
    'krs.own' => [Role::Mahasiswa->value],
    'krs.read' => [Role::Admin->value, Role::StafAkademik->value, Role::StafProdi->value, Role::Dosen->value],
    'krs.decide' => [Role::Dosen->value, Role::StafProdi->value],
    // Batalkan KRS yang sudah disetujui (Mahasiswa sendiri) dan override Staf Akademik pada KRS yang disetujui.
    'krs.cancel' => [Role::Mahasiswa->value],
    'krs.override' => [Role::StafAkademik->value],
    // Jadwal: tulis lewat class.write; jadwal pribadi untuk Mahasiswa (dari KRS) dan Dosen (kelas yang diampu).
    'schedule.mine' => [Role::Mahasiswa->value, Role::Dosen->value],
    // Nilai: dosen pengampu mengelola nilai kelasnya (relasi dicek di controller); koreksi pasca-kunci diajukan
    // Staf Akademik dan diputuskan Staf Prodi prodi kelas (dicek di controller); kunci nilai bisa dibuka Staf Akademik.
    'grade.manage' => [Role::Dosen->value],
    'grade.class.read' => [Role::Dosen->value, Role::StafAkademik->value, Role::StafProdi->value, Role::Admin->value],
    'grade.own' => [Role::Mahasiswa->value],
    'grade.student.read' => [Role::Dosen->value, Role::StafAkademik->value, Role::StafProdi->value, Role::Admin->value],
    'grade.correct' => [Role::StafAkademik->value],
    'grade.correction.read' => [Role::StafAkademik->value, Role::Admin->value, Role::StafProdi->value],
    'grade.correction.decide' => [Role::StafProdi->value],
    'grade.unlock' => [Role::StafAkademik->value],
    // Presensi: dosen pengampu membuka pertemuan dan mengisi (relasi dicek di controller, kunci menurut jam server);
    // koreksi setelah terkunci hanya Staf Akademik; Mahasiswa melihat kehadirannya sendiri.
    'attendance.manage' => [Role::Dosen->value],
    'attendance.class.read' => [Role::Dosen->value, Role::StafAkademik->value, Role::StafProdi->value, Role::Admin->value],
    'attendance.own' => [Role::Mahasiswa->value],
    'attendance.correct' => [Role::StafAkademik->value],
    'lecturer.read' => [Role::StafAkademik->value, Role::StafProdi->value, Role::Admin->value],
    'user.manage' => [Role::Admin->value],
    'audit.read' => [Role::Admin->value],
    // Jadwal akademik (kalender kegiatan kampus, v1.23.0): semua boleh membaca, Staf Akademik mengubah.
    'calendar.read' => $semua,
    'calendar.manage' => [Role::StafAkademik->value],
    // Tagihan (v1.22.0): Staf Keuangan mengelola; Mahasiswa melihat miliknya; Staf Akademik dan Staf Prodi hanya
    // lunas atau belum; ringkasan agregat untuk Staf Keuangan dan Pimpinan (kelompok kecil disamarkan).
    'billing.manage' => [Role::StafKeuangan->value],
    'billing.own' => [Role::Mahasiswa->value],
    'billing.status' => [Role::StafAkademik->value, Role::StafProdi->value],
    'billing.summary' => [Role::StafKeuangan->value, Role::Pimpinan->value],
    'report.view' => [
        Role::Admin->value, Role::StafAkademik->value, Role::StafProdi->value, Role::Pimpinan->value,
    ],
];
