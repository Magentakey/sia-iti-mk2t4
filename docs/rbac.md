# RBAC dan matriks izin

Sumber kebenaran: `backend/config/permissions.php`. Setiap sel matriks diuji otomatis oleh
`tests/Feature/AuthorizationTest.php` (grup `stride`, ancaman E-01).

## Aturan
- Default tolak. Izin yang tidak terdaftar di config ditolak untuk semua role.
- Route di dalam grup `auth:sanctum` wajib memakai `->middleware('permission:<izin>')`. Satu-satunya pengecualian yang boleh "cukup login" ada di `AuthorizationTest::LOGIN_ONLY` (saat ini `GET /me`, `PATCH /me`, `POST /auth/logout-all`). Route baru yang lupa middleware membuat tes gagal.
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

Aksi yang sudah tercatat: `auth.login_success`, `auth.login_failed`, `auth.account_locked`, `authz.denied`, serta `study_program|academic_period|course|class_offering` `.create` dan `.update` (dengan nilai lama dan baru), `user.create`, `user.update` (nilai lama dan baru), `user.password_reset`, `auth.password_changed`, `auth.password_change_failed`, `profile.update`, `auth.logout`, `auth.logout_all`, `auth.refresh_reuse_detected`.

## Pengelolaan akun (`user.manage`, hanya Admin)
- Endpoint: `GET/POST /users`, `GET/PATCH /users/{id}`, `PUT /users/{id}/password`.
- Username huruf kecil (`a-z 0-9 . _ -`, 3-50) dan tidak bisa diubah. Program studi wajib untuk Staf Prodi, Dosen, Mahasiswa.
- Role berubah atau akun dinonaktifkan: semua token akun itu dicabut seketika. Reset password oleh Admin juga mencabut token.
- Admin tidak bisa mengubah role atau menonaktifkan akunnya sendiri.
- Dosen yang masih mengampu kelas tidak bisa dipindah role.
- Hanya field yang tervalidasi yang disimpan (E-02): `id`, `googleEmail`, `photoUrl`, `remember_token`, dan field asing diabaikan.
- Belum ada: penetapan Kaprodi dan Dosen PA serta aturan BR-16 (tabel relasinya belum ada), 2FA wajib untuk role berhak tinggi, penghapusan akun (sengaja tidak ada; pakai `status: nonaktif`).

## Profil sendiri (`PATCH /me`, cukup login)
Hanya membaca `phone`, `currentPassword`, `newPassword`. `role`, `status`, `username`, `studyProgramId`, `email`, `identityNumber` diabaikan. Ganti password wajib password lama yang benar, password baru harus beda, sesi lain dicabut, dan dibatasi 5 permintaan per menit.
