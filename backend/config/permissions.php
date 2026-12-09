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
    'master.write' => [Role::Admin->value, Role::StafAkademik->value],
    'user.manage' => [Role::Admin->value],
    'audit.read' => [Role::Admin->value],
    'report.view' => [
        Role::Admin->value, Role::StafAkademik->value, Role::StafProdi->value, Role::Pimpinan->value,
    ],
];
