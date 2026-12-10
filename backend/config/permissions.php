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
    // Staf Akademik, Admin; keputusan hanya Dosen yang punya relasi PA atau Kaprodi (relasi dicek di controller).
    'krs.own' => [Role::Mahasiswa->value],
    'krs.read' => [Role::Admin->value, Role::StafAkademik->value, Role::StafProdi->value, Role::Dosen->value],
    'krs.decide' => [Role::Dosen->value],
    'lecturer.read' => [Role::StafAkademik->value, Role::StafProdi->value, Role::Admin->value],
    'user.manage' => [Role::Admin->value],
    'audit.read' => [Role::Admin->value],
    'report.view' => [
        Role::Admin->value, Role::StafAkademik->value, Role::StafProdi->value, Role::Pimpinan->value,
    ],
];
