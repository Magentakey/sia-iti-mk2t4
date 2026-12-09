# RBAC dan matriks izin

Sumber kebenaran: `backend/config/permissions.php`. Setiap sel matriks diuji otomatis oleh
`tests/Feature/AuthorizationTest.php` (grup `stride`, ancaman E-01).

## Aturan
- Default tolak. Izin yang tidak terdaftar di config ditolak untuk semua role.
- Route di dalam grup `auth:sanctum` wajib memakai `->middleware('permission:<izin>')`. Satu-satunya pengecualian yang boleh "cukup login" ada di `AuthorizationTest::LOGIN_ONLY` (saat ini hanya `GET /me`). Route baru yang lupa middleware membuat tes gagal.
- Penolakan dicatat di `audit_logs` dengan aksi `authz.denied` dan `reason` berisi nama izin.
- Pembatasan lanjutan (prodi sendiri, Dosen PA hanya mahasiswa bimbingannya, kepemilikan data) bukan tugas matriks ini. Itu dikerjakan Policy per modul dan diuji dengan uji IDOR (I-01, I-02).
- Menambah izin: tambah baris di config, pakai di route, tes matriks otomatis ikut menguji.

## Matriks saat ini
| Izin | Mahasiswa | Dosen | Staf Akademik | Staf Prodi | Admin | Pimpinan |
|---|---|---|---|---|---|---|
| `master.read` | ya | ya | ya | ya | ya | ya |
| `study_program.write` | | | ya | | ya | |
| `period.write` | | | ya | | | |
| `course.write` | | | ya | ya | | |
| `class.write` | | | ya | ya | | |
| `lecturer.read` | | | ya | ya | ya | |
| `user.manage` | | | | | ya | |
| `audit.read` | | | | | ya | |
| `report.view` | | | ya | ya | ya | ya |

Izin tulis master data mengikuti ringkasan peran di `openapi.yaml` (misalnya periode hanya Staf Akademik). Matriks ini draf awal dari openapi dan domain. Tim perlu menyetujui sebelum modul terkait dibangun.

## Audit log
Tabel `audit_logs` bersifat append-only (R-03): model menolak update/delete, dan trigger PostgreSQL menolak `UPDATE`/`DELETE` langsung. Tidak ada endpoint ubah atau hapus. Endpoint baca `GET /audit-logs` hanya untuk Admin.

Mencatat kejadian dari kode: `Audit::record('aksi', actor: $user, objectType: ..., objectId: ..., old: [...], new: [...], reason: '...')`.
Field yang namanya memuat `password`, `token`, `secret`, atau `otp` otomatis dibuang dari nilai lama/baru.

Aksi yang sudah tercatat: `auth.login_success`, `auth.login_failed`, `auth.account_locked`, `authz.denied`, serta `study_program|academic_period|course|class_offering` `.create` dan `.update` (dengan nilai lama dan baru).
