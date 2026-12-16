# QA keamanan dengan STRIDE

Acuan: Lembar Kerja STRIDE SIA ITI Tim Lentera (6 Des 2026). Ini cara kerjanya sehari-hari: ancaman dicek sebelum fitur ditulis, kontrolnya diuji otomatis, dan buktinya dicatat. Detail skenario dan penilaian ada di lembar kerja; file ini ringkasannya dan status penerapannya.
Pengujian hanya pada aplikasi dan lingkungan milik tim (lokal, staging) dengan data dummy. Jangan menguji sistem produksi ITI atau aplikasi tim lain.

## Alur untuk setiap fitur
1. **Sebelum menulis kode:** cari ID ancaman yang menyentuh fitur di tabel di bawah. Baca kontrolnya.
2. **Saat menulis kode:** terapkan kontrolnya di server (validasi FormRequest, Policy, scope, transaksi, audit log).
3. **Tulis uji keamanan** bersama uji fungsi. Penamaan: `test_<id>_<perilaku>` dan grup `stride`.
   ```php
   use PHPUnit\Framework\Attributes\Group;

   #[Group('stride')]
   public function test_e01_mahasiswa_cannot_call_lecturer_endpoint(): void { ... }
   ```
   Jalankan semua: `php artisan test --group=stride`.
4. **Isi checklist di deskripsi PR** (di bawah).
5. **Catat bukti** di tabel "Log bukti" di bawah dan perbarui kolom Status.

## Checklist keamanan per PR
Salin ke deskripsi PR. Coret yang tidak relevan dengan alasan.
- [ ] ID ancaman yang disentuh: ...
- [ ] Aturan akademik dan otorisasi diputuskan di server, bukan frontend
- [ ] Endpoint baru butuh login (kecuali daftar publik) dan memeriksa role, relasi, dan kepemilikan (default tolak)
- [ ] Data per prodi, kelas, atau pemilik memakai scope di query
- [ ] Input lewat FormRequest dengan field yang diizinkan eksplisit (tidak ada mass assignment)
- [ ] Respons lewat API Resource atau whitelist, tanpa hash, rahasia, atau field sensitif
- [ ] Aksi penting (nilai, jadwal, role, override, keputusan KRS) masuk audit log: pelaku, waktu, nilai lama dan baru, alasan
- [ ] Listing berpaginasi, proses berat tidak sinkron, ada batas frekuensi bila perlu
- [ ] Uji keamanan ditulis (grup `stride`) termasuk kasus ditolak, dan semua lulus
- [ ] Tidak ada secret atau data pribadi sungguhan di kode, log, atau repository
- [ ] Kontrak `openapi.yaml` diperbarui

## Daftar ancaman dan status

Risiko awal = Likelihood x Impact (skala 1-5). Kritis 17-25, Tinggi 10-16, Sedang 5-9. Minggu mengikuti rencana penerapan di lembar kerja.
Status: `belum` = belum diterapkan, `sebagian` = sebagian kontrol ada, `ada` = kontrol dan ujinya ada.

| ID | Ancaman | Risiko awal | Kontrol utama | Minggu | Status |
|---|---|---|---|---|---|
| S-01 | Tebak password atau credential stuffing | 16 Tinggi | Rate limit login 5 gagal/menit per akun+IP (429), hash kuat, 2FA wajib Admin/Staf Akademik/Pimpinan, pesan error seragam, log login gagal | 1-2 | sebagian (rate limit, pesan seragam, waktu seragam selesai, `PATCH /me` dibatasi 5/menit; sisa 2FA) |
| S-02 | Pencurian atau pemakaian ulang token | 12 Tinggi | Access 15 menit di memori, refresh 7 hari dirotasi dan di-hash, cookie httpOnly/Secure/SameSite, deteksi reuse mencabut rantai, logout dan logout-all | 1-2 | sebagian (refresh dirotasi dan di-hash, cookie httpOnly, deteksi reuse mencabut rantai, logout dan logout-all, batas sesi 30 hari, cek Origin; sisa: Secure di staging/produksi) |
| S-03 | Penyalahgunaan Google OAuth dan reset password | 12 Tinggi | Validasi `state`, hanya email terdaftar dan terverifikasi, kaitan hanya dari sesi sah, token reset acak sekali pakai 30 menit di-hash | 2-3 | sebagian (bagian reset password: token acak sekali pakai 30 menit di-hash, respons seragam, batas per email dan IP, semua sesi dicabut; sisa: Google OAuth, uji manual frontend) |
| T-01 | Manipulasi request KRS (SKS, prasyarat, bentrok, jendela) | 15 Tinggi | Semua aturan di server, urutan validasi, transaksi dan kunci per mahasiswa, batas SKS dari riwayat IPK server | 3 | sebagian (v1.15.0: jendela, duplikasi, batas SKS, kuota atomik, transaksi dan kunci baris; v1.16.0: bentrok jadwal; v1.17.0: prasyarat dan batas SKS dari IPK server; sisa: blokir tagihan, uji beban) |
| T-02 | Ubah nilai tanpa hak | 15 Tinggi | Policy dosen pengampu, bobot 100%, jendela input, kunci, koreksi dengan persetujuan Staf Prodi, dan buka kunci hanya Staf Akademik beralasan, field eksplisit | 4-5 | sebagian (kelas di periode selesai terkunci, 409; v1.17.0: hanya dosen pengampu, bobot 100, kunci nilai, koreksi disetujui Staf Prodi (v1.21.0), buka kunci Staf Akademik dengan alasan dan audit; kunci presensi menurut jam server di v1.18.0) |
| T-03 | XSS tersimpan dan berkas berbahaya | 16 Tinggi | Sanitasi teks kaya di server (allowlist tag), validasi tipe dari ekstensi dan isi, SVG ditolak, nama acak, penyimpanan di luar folder publik, `nosniff` | 4-5 | belum |
| R-01 | Menyangkal perubahan nilai, jadwal, role, override | 12 Tinggi | Audit log otomatis dari server: pelaku, waktu, objek, nilai lama dan baru, alasan | 1-2 | sebagian (login gagal/berhasil, akun terkunci, akses ditolak tercatat; jadwal, nilai, kunci, dan koreksi nilai tercatat; sisa role, override) |
| R-02 | Menyangkal persetujuan KRS atau penguncian nilai | 9 Sedang | `approvedBy`, waktu, catatan pada keputusan; status kunci dengan pelaku dan waktu | 3-5 | sebagian (v1.15.0: keputusan KRS menyimpan pelaku, waktu, catatan, dan audit; v1.17.0: kunci nilai menyimpan pelaku dan waktu, keputusan koreksi tercatat) |
| R-03 | Log diubah atau dihapus | 8 Sedang | Tabel audit append-only, tanpa endpoint ubah atau hapus, Admin hanya baca, hak DB dibatasi | 1-2 | sebagian (append-only di model dan trigger PostgreSQL, tanpa endpoint ubah/hapus; sisa hak DB dibatasi) |
| I-01 | IDOR: baca data akademik pengguna lain | **20 Kritis** | Setiap endpoint cek kepemilikan, peserta kelas hanya dengan KRS Disetujui, komentar privat hanya pemilik dan dosen | semua | sebagian (v1.15.0: KRS hanya milik sendiri atau lewat relasi, di luar cakupan 404; v1.17.0: peserta kelas hanya KRS disetujui, nilai dan KHS hanya milik sendiri atau lewat relasi; sisa: komentar) |
| I-02 | Baca data lintas prodi atau lintas bimbingan | 16 Tinggi | Scope `prodiId`, relasi Dosen PA dihitung server, Pimpinan hanya agregat | semua | sebagian (scope Staf Prodi pada penugasan Dosen PA, mata kuliah dan kelas (tulis), serta kurikulum (tulis dan baca, juga untuk Dosen dan Mahasiswa); KRS (Dosen PA hanya mahasiswa bimbingannya, Kaprodi prodinya, Staf Prodi prodinya), dan daftar kelas untuk Mahasiswa; sisa: nilai, Pimpinan hanya agregat)  |
| I-03 | Kebocoran informasi teknis dan secret | 12 Tinggi | `APP_DEBUG=false` di luar lokal, handler error seragam, API Resource menyembunyikan field sensitif, secret hanya di `.env`, header CSP dan nosniff | semua | sebagian (field eksplisit, header nosniff, X-Powered-By disembunyikan; sisa APP_DEBUG=false di staging, CSP frontend) |
| D-01 | Banjir request saat puncak KRS | 16 Tinggi | Throttle 100/menit per akun, paginasi wajib, indeks, Redis, uji beban k6 | 3-5 | belum |
| D-02 | Unggah dan ekspor berat menghabiskan sumber daya | 9 Sedang | Batas 10 MB dan tipe, PDF dan ekspor lewat antrean dengan batas frekuensi | 4-5 | belum |
| D-03 | Kuota terlampaui atau kursi ditahan | 12 Tinggi | Update kuota bersyarat atomik, kunci mahasiswa, unik (mahasiswa, mata kuliah, periode), idempotensi | 3 | belum |
| E-01 | Mahasiswa memanggil endpoint dosen/staf/admin | **20 Kritis** | RBAC dan relasi di server, default tolak, matriks izin jadi uji otomatis | semua | sebagian (default tolak, middleware permission, matriks diuji; sisa Policy kepemilikan/relasi) |
| E-02 | Mass assignment role, prodi, jabatan | 15 Tinggi | FormRequest whitelist, `PATCH /me` hanya foto, kontak, password, BR-16 ditegakkan | 2 | sebagian (field asing di master, `/users`, dan `PATCH /me` diabaikan, `filled` tidak bisa diisi, role hanya lewat Admin; sisa BR-16) |
| E-03 | Akun berhak tinggi diambil alih atau override disalahgunakan | 10 Tinggi | 2FA wajib, override dan koreksi wajib alasan dan tercatat, persetujuan Staf Prodi, Admin tanpa akses nilai | 2-5 | sebagian (Admin tidak bisa ubah role atau nonaktifkan diri sendiri, token dicabut saat role berubah atau nonaktif; sisa 2FA, override) |

Prioritas pertama: **I-01 dan E-01** (Kritis) lewat matriks izin dan uji IDOR, lalu S-01 dan R-01.

## Temuan pada kode saat ini (10 Des 2026)
Hasil tinjauan `backend/` dan `frontend/` di `main`:

| # | Temuan | Ancaman | Tindakan |
|---|---|---|---|
| 1 | ~~Login membalas `code` string dan `error` kosong~~ **Selesai v1.6.1** | konsistensi, I-03 | Pakai `ApiResponse`, ada uji kontrak |
| 2 | ~~Throttle login `10,1` per IP umum~~ **Selesai v1.6.1** | S-01 | Rate limiter khusus login akun+IP, 429 |
| 3 | ~~Login gagal belum tercatat~~ **Selesai v1.7.0** | S-01, R-01 | Audit log |
| 4 | ~~Hash::check dilewati bila username tidak ada~~ **Selesai v1.6.1** | S-01 | Hash dummy |
| 5 | ~~Belum ada logout, pencabutan token, refresh, dan rotasi~~ **Selesai v1.10.0** (backend teruji; frontend memulihkan sesi lewat refresh, F5 setelah login diuji manual) | S-02 | `/auth/refresh`, `/auth/logout`, `/auth/logout-all`, hash refresh token |
| 6 | Middleware role dan tabel audit **selesai v1.7.0** (matriks di `docs/rbac.md`). Policy kepemilikan/relasi belum ada | E-01, R-01, I-01 | Policy per modul + uji IDOR saat modul dibangun |
| 7 | `.env.example` berisi `APP_DEBUG=true` (X-Powered-By sudah disembunyikan v1.7.0) | I-03 | Aman untuk lokal. Wajib `false` di staging dan produksi, masukkan ke checklist deploy |
| 8 | Frontend belum punya CSP dan header keamanan | S-02, I-03 | Diatur di reverse proxy atau respons API bersama T6 |
| 9 | Mata kuliah belum terhubung ke program studi di kontrak (`Course` tanpa `studyProgramId`), sehingga Staf Prodi belum bisa dibatasi pada prodinya sendiri | I-02, E-01 | Selesai di v1.14.0: `studyProgramId` pada Course (null = umum) dan Kelas (wajib), `ProgramScope`, uji lintas prodi (`ProgramScopeTest`, `CurriculumTest`). Lulus uji; tinggal disetujui tim |
| 10 | ~~Kelas di periode selesai masih bisa diubah~~ **Selesai v1.8.1** (409 `period_closed`). Aturan kunci pertemuan/presensi menurut jam kuliah sudah diputuskan (lihat `domain.md`), dibangun bersama modul presensi | T-02, R-02 | Uji wajib saat modul presensi: ubah setelah jam selesai ditolak, sebelum jam selesai boleh, memakai jam server |

Sudah sesuai rencana: token di memori (bukan localStorage), respons `user` memakai whitelist field (tanpa hash), pesan login gagal seragam, token akses 15 menit, `.env` tidak masuk git.

## Uji wajib (dari lembar kerja)
- S-01: login gagal berulang terkunci dan 429; akun berhak tinggi tanpa 2FA ditolak.
- S-02: token kedaluwarsa atau dicabut ditolak; pemakaian ulang refresh token lama mencabut rantai.
- S-03: email Google tidak terdaftar ditolak; token reset kedaluwarsa atau bekas ditolak.
- T-01: request dengan SKS dimanipulasi ditolak; uji BR-01 sampai BR-05 dan BR-15.
- T-02: dosen non-pengampu 403; nilai terkunci tidak bisa diubah langsung; kelas di periode selesai 409; presensi setelah jam kuliah selesai terkunci (jam server), sebelum jam selesai boleh dilanjutkan.
- T-03: payload XSS di teks kaya disanitasi; berkas SVG atau tipe palsu ditolak.
- R-01/R-02: setiap jenis perubahan menghasilkan entri audit lengkap.
- R-03: daftar route tidak memuat ubah atau hapus log.
- I-01: mahasiswa A tidak bisa membaca data mahasiswa B (ganti ID di request).
- I-02: Staf Prodi tidak bisa membaca prodi lain; Dosen PA tidak bisa membaca mahasiswa non-bimbingan.
- I-03: respons tidak memuat field sensitif; `APP_DEBUG=false` memberi error seragam.
- D-01: uji beban k6 skenario KRS dibuka, target p95 di bawah 1 detik baca dan 2 detik tulis.
- D-03: **50 request paralel ke kelas berkuota 30 menghasilkan tepat 30 berhasil.**
- E-01: mahasiswa ke endpoint dosen/staf/admin ditolak; matriks peran-endpoint otomatis.
- E-02: field `role` yang dikirim di `PATCH /me` diabaikan; penetapan melanggar BR-16 ditolak (diuji dua arah, v1.12.0).
- E-03: akun Admin/Staf Akademik/Pimpinan tanpa 2FA ditolak; override melewati 24 SKS ditolak.

## Keputusan yang masih "usulan"
Belum diputuskan tim, dicatat sebagai keterbatasan: deteksi reuse refresh token mencabut seluruh rantai; wajib ganti password setelah reset Admin; antivirus untuk arsip; Swagger hanya di non-produksi; batas ukuran hasil dekompresi arsip; batas jumlah pengajuan-pembatalan KRS per periode. Putuskan lalu hapus tanda "usulan" di sini dan di lembar kerja.

## Risiko residual (ditinjau tiap akhir minggu)
Diisi setelah kontrol diterapkan: skor L x I ulang dan alasannya. Risiko yang belum tertangani dinyatakan terbuka dan tidak dianggap layak rilis (Kritis dan Tinggi wajib tertangani sebelum rilis).

| ID | Risiko awal | Risiko residual | Alasan | Tanggal |
|---|---|---|---|---|
| (kosong) | | | | |

## Log bukti
Satu baris per bukti yang bisa diverifikasi (perintah, hasil, PR). Dipakai untuk lembar kerja dan presentasi.

| Tanggal | ID | Uji / perintah | Hasil | PR / commit |
|---|---|---|---|---|
| 7 Des 2026 | S-01, S-02 (sebagian) | `php artisan test`; uji manual login dan `/me` | 8 test lulus (33 assertion); pesan login gagal seragam; token `expiresIn` 900 | (lihat lembar kerja) |
| 10 Des 2026 | S-01, I-03, E-01 | `php artisan test` dan `--group=stride` | 16 test lulus (80 assertion); stride 7 lulus (42 assertion) | (lihat lembar kerja) |
| 10 Des 2026 | R-01, R-03, E-01, I-03 | `php artisan test` dan `--group=stride` setelah v1.7.0 | 38 test lulus (200 assertion); stride 28 lulus (158 assertion); trigger append-only PostgreSQL terbukti menolak UPDATE/DELETE | (lihat lembar kerja) |
| 10 Des 2026 | E-01, E-02, R-01 | `php artisan test` dan `--group=stride` setelah v1.8.0 (master data) | 87 test lulus (556 assertion); stride 57 lulus (251 assertion); hak tulis master 6 role x 4 sumber daya sesuai matriks; field asing (id, filled) diabaikan | (lihat lembar kerja) |
| 10 Des 2026 | E-01, I-03, T-02 | `php artisan test` dan `--group=stride` setelah v1.8.1 (form kelas, `/lecturers`, kunci periode selesai); `vendor\bin\pint --test`; uji manual form kelas ke backend asli | 97 test lulus (592 assertion); stride 66 lulus (282 assertion); Pint lulus (59 file); matriks `lecturer.read` 6 role sesuai; daftar dosen hanya `id`, `name`, dosen aktif; kelas di periode selesai 409 dan tidak bisa dibuat atau dipindah ke periode selesai; form kelas (tambah, ubah, filter periode) berjalan | (lihat lembar kerja) |
| 10 Des 2026 | E-01, E-02, E-03, R-01, S-01 | `php artisan test` dan `--group=stride` setelah v1.9.0 (pengelolaan akun, `PATCH /me`); `vendor\bin\pint --test` | 128 test lulus (801 assertion); stride 97 lulus (491 assertion); Pint lulus (61 file); 6 role x 5 endpoint `/users` (hanya Admin); field asing diabaikan di `/users` dan `PATCH /me`; role berubah, nonaktif, atau reset password mencabut token; Admin tidak bisa ubah role atau nonaktifkan diri sendiri; ganti password butuh password lama, dibatasi 5 per menit (429 pada percobaan ke-6) | (lihat lembar kerja) |
| 10 Des 2026 | S-02, S-01, E-01 | `php artisan test` dan `--group=stride` setelah v1.10.0 (refresh token, logout, pencabutan sesi); `vendor\bin\pint --test` | 146 test lulus (932 assertion); stride 115 lulus (622 assertion); Pint lulus (68 file); F5 setelah login memulihkan sesi (uji manual); refresh dirotasi dan hanya hash disimpan; pemakaian ulang token lama mencabut rantai; permintaan ganda dalam 10 detik tidak mencabut; refresh kedaluwarsa 7 hari dan rantai maks 30 hari; akun nonaktif, role berubah, dan reset password mencabut sesi; logout dan logout-all; Origin tidak dikenal 403 | (lihat lembar kerja) |
| 10 Des 2026 | S-03 (reset password), R-01, I-03 | `php artisan test --group=stride` setelah v1.11.0 (lupa/reset password) | 162 test lulus (1049 assertion); stride 131 lulus (739 assertion); Pint lulus (73 file); respons lupa password sama untuk email ada dan tidak ada; token acak 64 karakter, hanya hash disimpan, berlaku 30 menit, sekali pakai; permintaan baru membatalkan tautan lama; akun nonaktif tidak menerima email dan tidak bisa reset; reset mencabut semua sesi; batas 3 per jam per email dan 5 per menit per IP; audit tanpa token dan password | (lihat lembar kerja) |
| 10 Des 2026 | I-02, E-01, E-02, R-01 | `php artisan test --group=stride` setelah v1.12.0 (Ruang, Kaprodi, Dosen PA, BR-16) | 208 test lulus (1362 assertion); stride 177 lulus (1052 assertion); Pint lulus (82 file); penetapan Kaprodi 6 role dan penugasan Dosen PA 6 role sesuai matriks; BR-16 ditolak dua arah; satu mahasiswa satu Dosen PA aktif (juga ditolak database); Staf Prodi hanya melihat dan menugaskan prodinya, mahasiswa prodi lain dijawab sama seperti tidak ada; head_id dan field asing diabaikan; Kaprodi dan Dosen PA tidak bisa dinonaktifkan, diganti role, atau dipindah prodi; Ruang: hak tulis 6 role, validasi, audit | (lihat lembar kerja) |
| 10 Des 2026 | I-02, I-03, E-01 | `php artisan test` dan `--group=stride` setelah v1.13.0 (`GET /students`, filter dosen per prodi, halaman Dosen PA); `vendor\bin\pint --test` | 221 test lulus (1400 assertion); stride 190 lulus (1090 assertion); Pint lulus (84 file); daftar mahasiswa 6 role sesuai matriks (Admin, Staf Akademik, Staf Prodi boleh; Pimpinan, Dosen, Mahasiswa 403); Staf Prodi hanya melihat prodinya, filter ke prodi lain kosong, Staf Prodi tanpa prodi tidak melihat siapa pun; hanya mahasiswa aktif; respons 7 field tanpa email atau password; filter dosen per prodi tetap hanya id dan nama | (lihat lembar kerja) |
| 10 Des 2026 | I-02, E-01, E-02, R-01, T-02 | `php artisan test` dan `--group=stride` setelah v1.14.0 (prodi pada mata kuliah dan kelas, kurikulum); `vendor\bin\pint --test` | `php artisan test` 264 lulus (1657 assertion) di lokal oleh pengembang; setelah pembatasan baca kurikulum Dosen dan Mahasiswa, di sandbox 265 lulus (1681 assertion), grup stride 234 lulus, Pint tanpa temuan; uji manual halaman Kurikulum (Staf Prodi, Staf Akademik) berhasil | (lihat lembar kerja) |
| 10 Des 2026 | T-01, E-01, E-02, I-01, I-02, R-01, R-02 | `php artisan test` dan `--group=stride` setelah v1.15.0 (KRS dua tahap); `vendor\bin\pint --test` | Sandbox: 299 lulus (2056 assertion), grup stride 268 lulus, Pint tanpa temuan; KRS 34 tes: hak akses 6 role, KRS orang lain 403 dan 404, jendela tertutup dan tanpa periode aktif 409, SKS 19 dan duplikasi 422, kuota penuh menggagalkan seluruh pengajuan tanpa kursi setengah, kursi dilepas saat ditarik dan ditolak, relasi Dosen PA dan Kaprodi menentukan hak memutuskan (dosen lain 404, PA diganti ikut berpindah), cakupan baca per role, audit lengkap, CHECK database. Tes diuji dengan menyisipkan tiga kesalahan (kursi tidak dilepas, cek relasi dilonggarkan, kuota tidak atomik): masing-masing digagalkan tes | (lihat lembar kerja) |
| 10 Des 2026 | T-01, E-01, I-02, R-01 | `php artisan test` dan `--group=stride` setelah v1.16.0 (jadwal kelas dan bentrok KRS); `vendor\bin\pint --test` | Sandbox: 327 lulus (2212 assertion), grup stride 296 lulus, Pint tanpa temuan; jadwal 28 tes: hak akses 6 role, bentrok ruang dan dosen dalam periode, jam berurutan lolos, kapasitas dan ruang nonaktif ditolak, Staf Prodi hanya prodinya, kelas ditahan KRS tidak bisa geser jam, bentrok di KRS ditolak saat simpan dan ajukan, audit, CHECK database. Empat kesalahan yang disisipkan digagalkan tes | (lihat lembar kerja) |
| 10 Des 2026 | T-01, T-02, E-01, E-02, I-01, I-02, R-01, R-02 | `php artisan test` dan `--group=stride` setelah v1.17.0 (nilai, KHS, koreksi, prasyarat, batas SKS); `vendor\bin\pint --test` | Sandbox: 374 lulus (2625 assertion), grup stride 343 lulus, Pint tanpa temuan; nilai 47 tes: hak akses 6 role x 9 endpoint, hanya pengampu mengelola (dosen lain 404), validasi komponen dan nilai, atomik, kunci dan perhitungan nilai akhir, kelas terkunci tidak bisa ganti dosen, KHS dan IPK (mengulang), cakupan transkrip, prasyarat, batas SKS 24 atau 19, alur koreksi (Kaprodi saja, bukan pengampu, tolak wajib alasan), audit, CHECK database | (lihat lembar kerja) |
| 10 Des 2026 | T-02, E-01, I-01, R-01 | `php artisan test` dan `--group=stride` setelah v1.18.0 (pertemuan dan presensi); `vendor\bin\pint --test` | Sandbox: 406 lulus (2926 assertion), grup stride 375 lulus, Pint tanpa temuan; presensi 32 tes: hak akses 6 role x 9 endpoint, buka pertemuan hanya hari dan jam slot menurut jam server (tepat 08:00 lolos, 10:00 tidak), tanggal dari klien diabaikan, zona kampus, kunci tepat jam selesai, tutup dan buka lagi, koreksi hanya setelah kunci dan beralasan, rekap 75%, cakupan baca, CHECK database. Tiga kesalahan yang disisipkan (kunci jam, cek jam buka, koreksi sebelum kunci) digagalkan tes | (lihat lembar kerja) |
| 10 Des 2026 | T-02, E-01 | `php artisan test` dan `--group=stride` setelah kelas pengganti presensi; Pint | Sandbox: 419 lulus, grup stride 388 lulus, Pint tanpa temuan; presensi 44 tes termasuk urutan nomor dua arah, tanggal lampau ditolak, bentrok dosen, pertemuan belum mulai tidak bisa diisi, ubah dan batalkan hanya pengampu sebelum mulai. Tiga kesalahan yang disisipkan (cek urutan sebelum, cek urutan sesudah, gerbang belum mulai) digagalkan tes | (lihat lembar kerja) |
| 10 Des 2026 | I-02, R-01 | `php artisan test` dan `--group=stride` setelah v1.19.0 (laporan agregat); `vendor\bin\pint --test` | Sandbox: hasil lengkap di CHANGELOG; laporan 16 tes: matriks 6 role, angka agregat benar, kelompok kurang dari 5 disamarkan untuk Pimpinan tetapi tidak untuk Staf Akademik, tanpa id, nama, atau username dalam respons, Staf Prodi hanya prodinya, audit `report.view`. Dua kesalahan yang disisipkan (penyamaran Pimpinan, cakupan Staf Prodi) digagalkan tes | (lihat lembar kerja) |
| 10 Des 2026 | T-01, E-01, E-03, R-01 | `php artisan test` dan `--group=stride` setelah v1.20.0 (pembatalan dan override KRS); `vendor\bin\pint --test` | Sandbox: hasil lengkap di CHANGELOG; 18 tes: izin 6 role, alasan wajib, jendela KRS dan perubahan, kelas berjalan tidak bisa dibatalkan atau dilepas, override tidak melewati 24 SKS, bentrok, duplikasi, prodi, kuota naik satu dan tercatat di audit. Tiga kesalahan yang disisipkan (batas 24 SKS, cek kelas berjalan, jendela pembatalan) digagalkan tes | (lihat lembar kerja) |
| 11 Des 2026 | E-01, E-03, T-02, R-01 | `php artisan test` dan `--group=stride` setelah v1.21.0 (tahap KRS dan koreksi nilai oleh Staf Prodi, buka kunci nilai); `vendor\bin\pint --test` | Sandbox: hasil lengkap di CHANGELOG; KRS 34 tes dan nilai 51 tes: Staf Prodi prodi lain atau tanpa prodi 404, Kaprodi dan pengampu tidak lagi memutuskan (KRS 404, koreksi 403), buka kunci 6 role, alasan wajib, ditolak bila belum dikunci, periode selesai, atau pernah dikoreksi, audit `grade.unlock`. Diuji dengan tiga kesalahan sengaja (cek prodi Staf Prodi di KRS dan koreksi dilepas, cek koreksi pada buka kunci dilepas): masing-masing digagalkan tes | (lihat lembar kerja) |
| 11 Des 2026 | T-01, E-01, I-01, I-02, R-01, R-02 | `php artisan test` dan `--group=stride` setelah v1.22.0 (tagihan dan pembayaran, Staf Keuangan); `vendor\bin\pint --test` | Sandbox: hasil lengkap di CHANGELOG; tagihan 35 tes: matriks 7 role, hanya Staf Keuangan menulis, nominal bulat dan batas sisa dihitung server, nomor bukti ganda 409, pembalikan sekali dan tidak bisa dibalik, pembayaran tidak bisa diubah atau dihapus, satu tagihan aktif per periode (juga ditolak database), draf tidak tampil untuk mahasiswa, mahasiswa hanya melihat miliknya tanpa field internal, Staf Prodi hanya prodinya tanpa nominal, ringkasan Pimpinan disamarkan, blokir dan dispensasi KRS, audit lengkap. Tiga kesalahan yang disisipkan (cek sisa, cek dispensasi, cek pembatalan berpembayaran) digagalkan tes | (lihat lembar kerja) |
| 11 Des 2026 | E-01, T-01, R-01 | `php artisan test` dan `--group=stride` setelah v1.23.0 (semester KRS, kalender akademik, jadwal pembelajaran); `vendor\bin\pint --test` | Sandbox: hasil lengkap di CHANGELOG; 26 tes: hanya Mahasiswa memakai opsi KRS, mata kuliah semester atas ditolak server walau frontend dilewati, tanpa angkatan aturan tidak diterapkan, semua role membaca kalender dan hanya Staf Akademik menulis, validasi tanggal dan judul, audit `calendar.event.*`, jadwal pembelajaran milik sendiri saja, draf tidak masuk, libur dilewati tanpa menghabiskan nomor, maksimum 16. Dua kesalahan yang disisipkan (cek semester, pelewatan libur) digagalkan tes | (lihat lembar kerja) |
| 11 Des 2026 | I-01, E-02, S-01, S-02, R-02, T-01 | `php artisan test` dan `--group=stride` setelah v1.25.0 (notifikasi, profil, detail pertemuan, 2FA, kalender resmi, transkrip); `vendor\bin\pint --test` | Sandbox: hasil lengkap di CHANGELOG; notifikasi 7 role dapat membaca dan menandai miliknya, milik orang lain 404, dedupe, email di-escape dan kegagalan email tidak menggagalkan aksi, pengingat H-1 dan 2 jam sekali saja, libur dan KRS draf dilewati; pertemuan: hanya pengampu dan peserta berKRS (selain itu 404), pengirim dari sesi, komentar tidak bisa diubah; verifikasi email: 7 role masuk dengan kode, tanpa sesi sebelum kode benar, kode sekali pakai dan bukan milik akun lain, tantangan hangus setelah 5 salah, batas per akun bertahan walau login ulang, kirim ulang berjeda dan terbatas, akun tanpa email atau gagal kirim email tidak mendapat sesi; foto: re-encode, tipe dan ukuran diperiksa | (lihat lembar kerja) |
| 12 Des 2026 | T-01, I-01, E-01, E-02, R-01 | `php artisan test` dan `--group=stride` setelah v1.27.0 (layanan mahasiswa) | 661 test lulus (5523 assertion); mutation test: EDOM anonim, dua tahap persetujuan, kepemilikan PA, poin aktivitas, cek ulang yudisium, validasi biodata, penguji bukan pembimbing | (lihat lembar kerja) |
| 16 Des 2026 | S-01, T-02, R-01, I-01, E-01, D-01 | `php artisan test` dan `--group=stride` setelah v1.30.0 (QR dan tanda tangan digital surat); `vendor\bin\pint --test` | Sandbox: hasil lengkap di CHANGELOG; 19 tes baru: kode acak unik dan tanda tangan Ed25519 sah, halaman publik tanpa login memuat data minimal dan tersamar (tanpa isi, keperluan, id, hash), 404 identik untuk kode salah dan surat tidak terbit, perubahan isi, nomor, tanggal, atau tanda tangan terdeteksi, rotasi kunci, tanpa kunci surat tetap terbit, audit `letter.sign` tanpa rahasia, hanya GET dan 429. Uji mutasi: cek hash, cek tanda tangan, filter status, dan penyamaran nama masing-masing membuat tes gagal | (lihat CHANGELOG) |
| 16 Des 2026 | E-01, R-01, I-01, T-02 | `php artisan test` dan `--group=stride` setelah v1.30.1 (pencabutan surat, `letters:sign-existing`); `vendor\bin\pint --test` | Sandbox: hasil lengkap di CHANGELOG; 12 tes baru: hanya Staf Akademik mencabut (7 role lain dan tanpa login ditolak), alasan wajib, hanya surat terbit dan sekali saja, halaman publik menyatakan dicabut tanpa alasan dan data pemohon, cetak dan perubahan status ditutup, audit dan notifikasi, perintah surat lama aman diulang dan melewati surat dicabut atau tanpa isi beku. Uji mutasi (izin Staf Prodi, cek status, cetak dicabut, perintah menyentuh surat dicabut, alasan bocor) masing-masing membuat tes gagal | (lihat CHANGELOG) |
