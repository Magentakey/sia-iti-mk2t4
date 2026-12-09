# Changelog SIA ITI T4

Format: `jam tanggal (WIB) · versi · judul`, diikuti ringkasan dan status. Terbaru di atas.
Versi mengikuti MAJOR.MINOR.PATCH: MINOR untuk fitur baru, PATCH untuk perbaikan.
Waktu entri yang sudah merge diambil dari riwayat git. Status "belum diuji" berarti belum dijalankan oleh tim di lokal atau CI.

## Belum dirilis

### 02:10 10/12/2026 · v1.7.0 · Audit log dan RBAC dasar (STRIDE R-01, R-03, E-01, I-03)
- Tabel `audit_logs` (ULID, pelaku, aksi, objek, nilai lama/baru, alasan, IP). Append-only: model menolak update/delete dan trigger PostgreSQL menolak `UPDATE`/`DELETE` langsung. Field `password/token/secret/otp` otomatis dibuang. Helper `App\Support\Audit::record()`.
- Tercatat: `auth.login_success`, `auth.login_failed`, `auth.account_locked`, `authz.denied`.
- `GET /audit-logs` (hanya Admin, paginasi, filter `action` dan `userId`), kontrak ditambahkan di `openapi.yaml`.
- RBAC: `config/permissions.php` (matriks izin), middleware `permission:<izin>`, default tolak; `AuthorizationException` dirender 403 `forbidden`. Ringkasan di `docs/rbac.md`.
- Header keamanan (`nosniff`, `X-Frame-Options`, `Referrer-Policy`), `X-Powered-By` disembunyikan.
- Validasi login: `username` maks 100, `password` maks 255 karakter.
- Tes grup `stride` baru: `AuditLogTest` (R-01, R-03, akses Admin) dan `AuthorizationTest` (tiap sel matriks, izin tidak dikenal ditolak, route login wajib punya izin, header, error 404 tanpa detail internal).
- Status: diuji oleh pengembang pada 10/12/2026: `php artisan test` 38 lulus (200 assertion), grup `stride` 28 lulus (158 assertion), Pint lulus. Belum di-commit.

## Sudah di main

### 01:55 10/12/2026 · v1.6.1 · Perbaikan login (STRIDE S-01)

- `AuthController::login` memakai `ApiResponse` (code integer, `error.type`), bukan JSON manual.
- Pembatasan 5 gagal/menit per akun+IP (429 + `Retry-After`); berhasil login mereset hitungan.
- Waktu respons seragam: akun tidak ada tetap diperiksa terhadap hash tiruan; pesan error sama untuk salah/tidak ada/nonaktif.
- Gagal login dicatat di log (`auth.login_failed`); pindah ke audit_logs nanti.
- Tes baru grup `stride`: S-01 (4 tes), I-03, E-01 (semua route API wajib `auth:sanctum` kecuali daftar publik).
- Status: diuji oleh pengembang pada 10/12/2026: `php artisan test` 16 lulus (80 assertion), grup `stride` 7 lulus (42 assertion). Merged ke main (PR #10).

### 00:36 10/12/2026 · v1.6.0 · Dokumentasi kerja dan QA keamanan STRIDE
- Folder `docs/` diperluas: `README.md` (indeks), `api-conventions.md`, `domain.md`, `styleguide.md`, `workflow.md`, `stride.md`. `openapi.yaml` tetap di folder yang sama.
- `CLAUDE.md` di root sebagai pintu masuk untuk AI dan kontributor.
- `docs/stride.md`: 18 ancaman dengan kontrol, minggu penerapan, dan status; checklist keamanan per PR; daftar uji wajib; temuan awal pada kode (8 temuan); log bukti dan risiko residual.
- Aturan kerja baru: uji keamanan bergrup `stride` (`php artisan test --group=stride`), checklist STRIDE di setiap PR, entri changelog di setiap PR.
- Status: merged ke main (PR #10); dokumen belum ditinjau tim.

### 23:32 9/12/2026 · v1.5.0 · Frontend minggu 2: login, layout per role, master data
- Token desain dari Figma (warna, font Poppins/Inter/IBM Plex Mono, jarak, radius) di `frontend/src/theme.css`.
- Komponen dasar: Button, Input, Select, Badge, Alert, Modal, DataTable, PageHeader.
- Halaman login (IAM-04): validasi per field, pesan 401, tampilkan password. Token di memori.
- App shell: bilah atas navy, sidebar mode Penuh dan Mini, menu per role (mahasiswa, dosen, staf akademik, staf prodi, admin, pimpinan).
- Halaman master data (MST-02): program studi, periode akademik, mata kuliah (daftar, cari, paginasi, tambah, ubah), kelas ditawarkan (daftar saja).
- Dependensi baru: `react-router-dom`, `@phosphor-icons/react`.
- Batasan: refresh halaman = login ulang (menunggu `/auth/refresh`); kelas ditawarkan belum bisa tambah atau ubah; menu KRS, jadwal, nilai, presensi, laporan masih "belum dibangun"; tampilan login belum ada di Figma.
- Status: diuji manual oleh pengembang pada 10/12/2026 (hasil baik); merged ke main (PR #10).

### 06:17 3/12/2026 · v1.4.2 · Dokumentasi menjalankan di lokal
- README dilengkapi: prasyarat, database, backend, frontend, akun contoh, mock API, masalah umum. Password DB dev diseragamkan menjadi `pw`. (PR #9)
- Status: merged ke main.

### 06:00 3/12/2026 · v1.4.1 · Perbaikan: `.env` frontend tidak ikut git
- `.gitignore` frontend mengabaikan `.env`; file yang terlanjur ter-commit dilepas dari indeks. (PR #8)
- Status: merged ke main.

### 05:55 3/12/2026 · v1.4.0 · Scaffold frontend
- Vite + React di `frontend/`, variabel `VITE_API_BASE_URL`, klien API dengan header bearer, halaman login dasar. (PR #7)
- Status: merged ke main.

### 05:38 3/12/2026 · v1.3.1 · Perbaikan: respons user login sesuai kontrak
- Objek `user` pada login dan `/me` memuat field yang diwajibkan kontrak, termasuk `status`. (PR #6)
- Status: merged ke main.

### 05:20 3/12/2026 · v1.3.0 · Login dan profil (IAM-01)
- `POST /auth/login` (Sanctum, token 15 menit, throttle 10 per menit) dan `GET /me`. Uji fitur untuk login berhasil, password salah, dan `/me`. (PR #5)
- Status: merged ke main.

### 04:56 3/12/2026 · v1.2.0 · Skema database dan seeder (FND-04)
- Migrasi dengan ID ULID, tabel token Sanctum memakai `ulidMorphs`, seeder akun contoh. CI memakai Postgres. (PR #4)
- Status: merged ke main, CI hijau.

### 04:27 3/12/2026 · v1.1.0 · Kontrak OpenAPI v1 dan mock (FND-05)
- `docs/openapi.yaml` (24 operasi), mock Prism di `127.0.0.1:4010`, lint Redocly. (PR #3)
- Status: merged ke main.

### 03:58 3/12/2026 · v1.0.0 · Setup project: scaffold backend (FND-01)
- Laravel 13 (PHP 8.5), PostgreSQL, Pint, PHPUnit, pipeline CI GitHub Actions, branch per fitur dan PR ke `main`. (PR #2)
- Status: merged ke main.

### 03:52 3/12/2026 · v0.1.0 · Initial commit
- Repositori dibuat.
