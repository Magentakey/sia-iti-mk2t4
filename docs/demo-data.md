# Data demo untuk uji manual di browser

Hanya untuk lingkungan lokal (`APP_ENV=local`). Di lingkungan tes dan produksi seeder hanya membuat tujuh akun inti. Semua password: `password`. Semua data fiktif.

## Verifikasi dua langkah di demo
Semua akun demo sudah punya authenticator dengan rahasia tetap, kecuali `stafprodi.si` (dibiarkan belum terpasang untuk menguji pemasangan dengan QR). Tanpa ponsel, ambil kode saat ini dengan `php artisan 2fa:code mahasiswa01` (hanya jalan di `APP_ENV=local`). Akun yang baru dibuat lewat menu Akun pengguna wajib memasang sendiri saat login pertama. Untuk menjalankan pengingat dan sinkronisasi libur: `php artisan schedule:work` di terminal terpisah; email lokal masuk ke `storage/logs/laravel.log` (`MAIL_MAILER=log`).

## Memuat
```
cd backend
php artisan migrate:fresh --seed
```
`php artisan db:seed` aman diulang (idempoten), tetapi tidak menimpa data yang sudah diubah. Untuk mengulang dari nol pakai `migrate:fresh --seed`.

## Akun
| Username | Role | Catatan |
|---|---|---|
| `admin` | Admin | kelola akun, termasuk angkatan |
| `stafakademik` | Staf Akademik | kalender akademik, periode, kelas, jadwal |
| `stafprodi` | Staf Prodi TI | validasi tahap kedua KRS, koreksi nilai |
| `stafprodi.si` | Staf Prodi SI | prodi lain, untuk uji cakupan |
| `pimpinan` | Pimpinan | laporan dan ringkasan tagihan |
| `stafkeuangan` | Staf Keuangan | tarif, tagihan, pembayaran, dispensasi |
| `dosen01` sampai `dosen05` | Dosen | `dosen02` Kaprodi TI, `dosen04` Kaprodi SI; PA: dosen01 (m01 sampai m04), dosen03 (m05, m06), dosen05 (m07, m08) |
| `mahasiswa01` sampai `mahasiswa08` | Mahasiswa | lihat skenario di bawah |

## Skenario mahasiswa (periode aktif 2026/2027 ganjil)
| Akun | Prodi, angkatan, semester | KRS | Tagihan | Dipakai untuk menguji |
|---|---|---|---|---|
| mahasiswa01 | TI, 2024, sem 5 | draf (IF301, IF302, IF303) | lunas (ada pembayaran yang dibalik) | ajukan KRS, halaman KRS tersimpan dan Perbarui, IF401 ditolak karena mulai semester 7 |
| mahasiswa02 | TI, 2024, sem 5 | diajukan | lunas | Dosen PA menyetujui, tarik pengajuan; punya nilai E di IF104 (mengulang) |
| mahasiswa03 | TI, 2025, sem 3 | disetujui Dosen PA | lunas | validasi Staf Prodi |
| mahasiswa04 | TI, 2023, sem 7 | disetujui (IF401) | lunas | jadwal pembelajaran 16 pertemuan, batalkan KRS |
| mahasiswa05 | TI, 2026, sem 1 | kosong | sebagian (Rp2.000.000) | KRS diblokir `billing_unpaid`, banyak mata kuliah semester atas terkunci |
| mahasiswa06 | TI, 2025, sem 3 | ditolak (catatan PA) | belum bayar, ada dispensasi | perbaiki dan ajukan ulang, dispensasi |
| mahasiswa07 | TI, 2025, sem 3 | kosong | draf (belum terbit) | KRS tidak diblokir karena tagihan belum terbit |
| mahasiswa08 | SI, 2024 | kosong | terbit, belum bayar | blokir KRS prodi lain, cakupan Staf Prodi SI |

Tarif: TI Rp4.500.000 (komponen tetap) ditambah Rp750.000; SI Rp4.000.000 ditambah Rp500.000.

## Kalender akademik
Libur nasional dan cuti bersama 2026 dan 2027 resmi (SKB 3 Menteri, `source=resmi`, diisi `HolidaySync`), ditambah kegiatan contoh (seminar, ujian) dan satu cuti akademik contoh (22 sampai 26 Mar 2027, bertanda "(contoh)"). Periode aktif: KRS dibuka 1 Des 2026 sampai 3 Jan 2027 23:59, perubahan KRS 4 sampai 17 Jan 2027, perkuliahan 4 Jan sampai 30 Apr 2027.

## Periode lampau
Enam periode selesai (2023/2024 sampai 2025/2026, ganjil dan genap) dengan kelas dan nilai terkunci (UTS 30, UAS 40, Tugas 30), dipakai untuk prasyarat lulus atau belum dan untuk uji KHS serta transkrip. `mahasiswa04` punya riwayat enam semester (IPK kumulatif naik dari 2,55 ke 3,12 dengan 49 SKS); `mahasiswa02` mengulang IF104 (nilai E lalu lulus), jadi transkripnya menampilkan 2 percobaan; `mahasiswa08` (SI) punya dua semester.
