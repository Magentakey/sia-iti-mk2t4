# Data demo untuk uji manual di browser

Hanya untuk lingkungan lokal (`APP_ENV=local`). Di lingkungan tes dan produksi seeder hanya membuat tujuh akun inti. Semua password: `password`. Semua data fiktif.

Panduan langkah demi langkah untuk dibagikan (persiapan, akun, alur per modul dengan tangkapan layar, rundown 15 sampai 20 menit, reset): [`panduan-demo/panduan-demo-sia.pdf`](panduan-demo/panduan-demo-sia.pdf).

## Verifikasi login lewat email di demo
Setiap login meminta kode 6 digit yang dikirim ke email akun (`MAIL_MAILER=log`: isi email ada di `backend/storage/logs/laravel.log`). Cara cepat tanpa membuka log: setelah login dengan password, jalankan `php artisan login:code mahasiswa01` (hanya `APP_ENV=local`). Akun tanpa email tidak bisa login. Untuk pengingat dan sinkron libur: `php artisan schedule:work` di terminal terpisah.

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
| `stafpka` | Staf PKA | aturan minimal poin SKKM per angkatan dan prodi |
| `dekan` | Dekan | tahap 2 cuti dan berhenti studi, TA, yudisium, laporan (password `password`) |
| `dosen01` sampai `dosen05` | Dosen | `dosen02` Kaprodi TI, `dosen04` Kaprodi SI; PA: dosen01 (m01 sampai m04), dosen03 (m05, m06), dosen05 (m07, m08) |
| `mahasiswa01` sampai `mahasiswa13` | Mahasiswa | lihat skenario di bawah; `mahasiswa09` sampai `mahasiswa13` khusus tugas akhir dan yudisium (PA: dosen03) |

## Skenario mahasiswa (periode aktif 2026/2027 ganjil)
| Akun | Prodi, angkatan, semester | KRS | Tagihan | Dipakai untuk menguji |
|---|---|---|---|---|
| mahasiswa01 | TI, 2024, sem 5 | draf (IF301, IF302, IF303) | lunas (ada pembayaran yang dibalik) | ajukan KRS, halaman KRS tersimpan dan Perbarui, IF401 ditolak karena mulai semester 7 |
| mahasiswa02 | TI, 2024, sem 5 | diajukan | lunas | Dosen PA menyetujui (mahasiswa tidak bisa menarik pengajuan sejak v1.33.0); punya nilai E di IF104 (mengulang) |
| mahasiswa03 | TI, 2025, sem 3 | disetujui Dosen PA | lunas | validasi Staf Prodi |
| mahasiswa04 | TI, 2023, sem 7 | disetujui (IF401) | lunas | jadwal pembelajaran 16 pertemuan; Staf Akademik membatalkan KRS (alasan wajib; mahasiswa tidak punya tombol batal sejak v1.33.0) |
| mahasiswa05 | TI, 2026, sem 1 | kosong | sebagian (Rp2.000.000) | KRS diblokir `billing_unpaid`, banyak mata kuliah semester atas terkunci |
| mahasiswa06 | TI, 2025, sem 3 | ditolak (catatan PA) | belum bayar, ada dispensasi | perbaiki dan ajukan ulang, dispensasi |
| mahasiswa07 | SI, 2025, sem 3 | kosong | draf (belum terbit) | KRS tidak diblokir karena tagihan belum terbit |
| mahasiswa08 | SI, 2024 | kosong | terbit, belum bayar | blokir KRS prodi lain, cakupan Staf Prodi SI; tombol "Bayar dengan QRIS (demo)" di Tagihan saya |
| mahasiswa09 | TI, 2023, sem 7 | riwayat 6 semester | lunas | **siap yudisium** (144 SKS, TA lulus, poin SKKM 40): ajukan yudisium sendiri |
| mahasiswa10 | TI, 2023, sem 7 | riwayat 6 semester | lunas | **sidang sudah lewat, menunggu hasil**: Staf Prodi mencatat hasil sidang |
| mahasiswa11 | TI, 2023, sem 7 | riwayat 6 semester | lunas | **proposal TA diajukan**: Staf Prodi menyetujui dan menunjuk pembimbing |
| mahasiswa12 | TI, 2023, sem 7 | riwayat 6 semester | lunas | **proposal disetujui**: Staf Prodi menjadwalkan sidang dan menunjuk penguji; ada catatan bimbingan |
| mahasiswa13 | TI, 2023, sem 7 | riwayat 6 semester | lunas | **yudisium sudah diajukan**: Staf Akademik memutuskan |

Tarif: TI Rp4.500.000 (komponen tetap) ditambah Rp750.000; SI Rp4.000.000 ditambah Rp500.000.

## Registrasi ulang dan QRIS demo (v1.34.0)
Status registrasi periode aktif dihitung dari tagihan, tidak disimpan. Terdaftar: `mahasiswa01` sampai `mahasiswa04`, `mahasiswa06` (dispensasi), dan `mahasiswa09` sampai `mahasiswa13`. Belum terdaftar: `mahasiswa05` (sebagian), `mahasiswa07` (tagihan draf), `mahasiswa08` (belum bayar). Login `stafakademik`, buka `Akademik → Registrasi ulang`; catat pelunasan `mahasiswa08` lewat `stafkeuangan` dan namanya pindah ke Terdaftar. QRIS demo: login `mahasiswa08`, buka Tagihan saya, tekan "Bayar dengan QRIS (demo)". QR bisa dipindai tetapi isinya teks bertanda DEMO, bukan format QRIS, jadi tidak bisa dibayar dan status tagihan tidak berubah.

## Tugas akhir dan yudisium
Lima mahasiswa angkatan 2023 (`mahasiswa09` sampai `mahasiswa13`, TI, Dosen PA `dosen03`) punya riwayat nilai terkunci enam semester, termasuk mata kuliah pilihan pengisi (`IFP01` dan seterusnya) dan KRS disetujui per semester, supaya lolos syarat yang dicek server: 100 SKS untuk proposal TA, dan untuk yudisium 144 SKS, IPK 2,00, poin aktivitas 10, TA lulus, tidak ada tagihan belum lunas. `mahasiswa09` dan `mahasiswa13` tepat 144 SKS.

Tim TA demo: Pembimbing 1 `dosen01`, Pembimbing 2 `dosen03`, Penguji 1 `dosen02`, Penguji 2 `dosen05`. Penguji tidak boleh pembimbing mahasiswa yang sama, jadi memilih `dosen01` atau `dosen03` sebagai penguji akan ditolak.

| Akun | Status TA | Yang bisa diuji |
|---|---|---|
| mahasiswa11 | diajukan | `stafprodi` membuka daftar Tugas akhir, menyetujui, memilih pembimbing (`dekan` hanya membaca) |
| mahasiswa12 | disetujui, pembimbing sudah ada | `stafprodi` menjadwalkan sidang (tanggal masa depan) dan penguji; `dosen01` menulis catatan bimbingan |
| mahasiswa10 | sidang terjadwal, tanggal kemarin | `stafprodi` mencatat nilai sidang; nilai di bawah 40 (huruf E) tidak lulus, lalu jadwalkan ulang |
| mahasiswa09 | lulus (nilai A) | login `mahasiswa09`, buka Yudisium: semua syarat terpenuhi, tekan ajukan |
| mahasiswa13 | lulus (nilai AB), yudisium diajukan | `stafakademik` membuka Yudisium, setuju atau tolak (alasan wajib). Setuju menonaktifkan akun |

Poin aktivitas `mahasiswa09` dan `mahasiswa13`: lomba tingkat nasional (9) ditambah organisasi tingkat kampus (2) sama dengan 11, syarat 10. Aktivitas ini sudah disetujui. Persetujuan yudisium menonaktifkan akun, jadi untuk mengulang jalankan `php artisan migrate:fresh --seed`.

## Kalender akademik
Libur nasional dan cuti bersama 2026 dan 2027 resmi (SKB 3 Menteri, `source=resmi`, diisi `HolidaySync`), ditambah kegiatan contoh (seminar, ujian) dan satu cuti akademik contoh (22 sampai 26 Mar 2027, bertanda "(contoh)"). Periode aktif: KRS dibuka 1 Des 2026 sampai 3 Jan 2027 23:59, perubahan KRS 4 sampai 17 Jan 2027, perkuliahan 4 Jan sampai 30 Apr 2027.

## Periode lampau
Enam periode selesai (2023/2024 sampai 2025/2026, ganjil dan genap) dengan kelas dan nilai terkunci (UTS 30, UAS 40, Tugas 30), dipakai untuk prasyarat lulus atau belum dan untuk uji KHS serta transkrip. `mahasiswa04` punya riwayat enam semester (IPK kumulatif naik dari 2,55 ke 3,12 dengan 49 SKS); `mahasiswa02` mengulang IF104 (nilai E lalu lulus), jadi transkripnya menampilkan 2 percobaan; `mahasiswa08` (SI) punya dua semester. `mahasiswa09` sampai `mahasiswa13` punya enam semester dengan 102 SKS (`mahasiswa10` sampai `mahasiswa12`) atau 144 SKS (`mahasiswa09`, `mahasiswa13`).

## Data ramai untuk melihat banyak kondisi sekaligus (v1.38.0)
Opsional, terpisah dari DemoSeeder dan aman dijalankan ulang. Dijalankan setelah `php artisan db:seed`:

```bat
php artisan db:seed --class=DemoRamaiSeeder
```

- **Akun** (sandi `password`): `mhsti01` sampai `mhsti36` (TI, tiga terakhir **nonaktif**) dan `mhssi01` sampai `mhssi12` (SI). Angkatan 2023, 2024, 2025 bergantian. Setiap akun aktif punya Dosen PA dari pasangan PA yang sudah ada.
- **KRS periode aktif:** mata kuliah sesuai angkatan, kelas A dan B bergantian, kuota tidak pernah terlampaui. Pola status berulang: 60% disetujui, lalu diajukan, disetujui PA, draf, ditolak, sehingga antrean Dosen PA dan Staf Prodi terisi.
- **Tagihan:** lunas, sebagian, belum bayar, draf, dan belum bayar tetapi berdispensasi, dalam proporsi tetap menurut urutan akun.
- **Materi dan tugas:** setiap kelas periode aktif berisi 3 materi dan 3 tugas (tenggat depan dan satu yang sudah lewat), tanpa lampiran.
- **Lainnya:** notifikasi (sebagian belum dibaca) untuk semua mahasiswa aktif, tujuh pengumuman untuk semua peran, dan enam kegiatan akademik baru (cuti, workshop, sidang, beasiswa, yudisium, wisuda).
- **Belum ada data presensi:** pertemuan periode aktif baru mulai Januari 2027, jadi tidak ada pertemuan selesai untuk diisi. Status "Ditahan" (presensi di bawah 75%) baru terlihat setelah pertemuan berjalan.
- Akun ramai tidak ada di daftar pindah akun demo (`docs/demo-switch.md`); masuk biasa dengan kata sandi di atas.

## Kelas ramai: peserta, tugas per pertemuan, dan kiriman (v1.51.0)
Opsional, terpisah dari DemoSeeder dan aman dijalankan ulang (tidak menggandakan data). Dijalankan setelah `php artisan db:seed`, boleh sebelum atau sesudah `DemoRamaiSeeder`:

```bat
php artisan db:seed --class=DemoKelasSeeder
```

- **Peserta:** setiap kelas periode aktif yang punya dosen diisi sampai paling sedikit 6 peserta (kuota tidak terlampaui) dari akun `mhsklsti01` sampai `mhsklsti12` (TI) dan `mhsklssi01` sampai `mhsklssi12` (SI), sandi `password`, KRS disetujui. Satu akun bisa memegang banyak kelas, jadi jadwalnya bisa bentrok; itu disengaja untuk uji tampilan.
- **Tugas:** 10 tugas per kelas, ditempel di pertemuan 1, 2, 3, 4, 6, 7, 9, 11, 13, 15 (judul `Tugas P{nomor}: ...`). Bobot 3, 3, 4, 4, 5, 5, 6, 6, 0, 0 (dua terakhir berbobot 0 untuk menguji komponen tugas). Tenggat dari 40 hari lalu sampai 24 hari ke depan; tugas bernomor genap dalam urutan (ke-2, 4, ...) boleh terlambat. Kelas tanpa jadwal (kurang dari 16 pertemuan) dilewati.
- **Kiriman:** enam kondisi peserta berdasarkan urutan di kelas (modulo 6): rajin dan dinilai tinggi; sering telat (kiriman setelah tenggat); setengah-setengah; tidak pernah kirim; kirim tetapi belum dinilai; nilai campuran dengan beberapa tugas kosong. Tidak semua sel terisi. Nilai hanya ada pada tugas yang tenggatnya sudah lewat. Riwayat kiriman (log) ikut dibuat.

**Aturan SKKM demo (v1.74.0).** `DemoGraduationSeeder` membuat aturan default 10 poin (skenario yudisium `mahasiswa09` punya 40 poin: juara lomba nasional 30 dan organisasi 10, sejak v1.75.0) dan angkatan 2026 minimal 20 poin sebagai contoh angkatan berbeda. Tanpa aturan, cadangan sistem 80 poin (`SKKM_DEFAULT_MIN_POINTS`). Kategori Organisasi dan Publikasi ilmiah bertanda * (wajib diikuti sekali) di halaman Aktivitas dan prestasi mahasiswa, hanya pemberitahuan.

## Data demo otomatis dan antrean tiap akun (v1.79.0)
`php artisan migrate:fresh --seed` (lingkungan lokal) sekarang menjalankan semuanya berurutan: `MasterDataSeeder`, `DemoSeeder`, `DemoRamaiSeeder`, `DemoKelasSeeder`, lalu `DemoAntreanSeeder`. Pada database yang sudah berisi, jalankan tiga yang terakhir (semuanya aman diulang):

```bat
php artisan db:seed --class=DemoRamaiSeeder
php artisan db:seed --class=DemoKelasSeeder
php artisan db:seed --class=DemoAntreanSeeder
```

`DemoAntreanSeeder` mengisi halaman dan antrean tiap akun demo (sandi `password`):

| Akun | Yang terlihat |
|---|---|
| `mahasiswa01` sampai `mahasiswa08` | aktivitas SKKM berstatus diajukan, disetujui, dan ditolak (dengan berkas bukti), surat, biodata, kegiatan pendukung, pesan konsultasi |
| `stafpka` | pengajuan SKKM menunggu validasi (sebagian sudah dikonfirmasi dosen), notifikasi |
| `dosen01`, `dosen03`, `dosen04` | konfirmasi kegiatan SKKM menunggu, pesan konsultasi belum dibaca, forum kelas berisi diskusi, pengawas ujian, kegiatan pendukung yang dibimbing |
| `stafakademik` | surat diproses, ditolak, dibatalkan; biodata menunggu validasi |
| `stafprodi` | kegiatan pendukung menunggu keputusan |
| `stafkeuangan` | bukti transfer menunggu dan satu yang ditolak |
| `dekan` | dua pengajuan cuti atau berhenti studi (`mhsti21`, `mhsti22`) menunggu tahap 2 |
| semua akun | notifikasi contoh; `mhsti20` mengajukan cuti ke Dosen PA-nya |

- Jadwal UTS dan UAS dibuat untuk semua kelas periode aktif, mengikuti pertemuan 8 dan 16 (tanggal, jam, dan ruang sama), pengawas dipilih dosen prodi yang sama tanpa bentrok.
- Forum tiap kelas berisi dua diskusi dari dosen dan komentar beberapa peserta.
- Berkas bukti SKKM dan bukti transfer adalah gambar PNG 1x1 di penyimpanan lokal.
- **Tidak dibuat:** presensi (pertemuan periode aktif baru mulai Januari 2027), nilai terkunci periode aktif, koreksi nilai, dan pengisian EDOM. Data itu sengaja kosong supaya skenario tersebut bisa diuji dari awal di browser.

## Versi data contoh

| Versi | Isi |
|---|---|
| 1 (bawaan) | Data dummy dan skenario demo di atas. |
| 2 | Mata kuliah dan kelas dari SK dosen pengampu 185/2026 (Genap 2025/2026) dan 501/2026 (Ganjil 2026/2027). Tanpa jadwal, KRS, nilai, dan tagihan. |

Ganti versi (menghapus seluruh isi database lokal). Di CMD Windows:

```bat
set SEED_VERSION=2
php artisan migrate:fresh --seed
set SEED_VERSION=
```

Versi 2: akun peran sama seperti versi 1; `dosen01` adalah pengampu Informatika, dosen lain `sk001` dan seterusnya (kata sandi `password`).
Nama dosen disamarkan. Untuk nama asli di komputer sendiri, letakkan `sk-dosen-nama.local.json` di `backend/database/seeders/data/`
(diabaikan git; jangan di-commit karena data pribadi). Kelas tim hanya mencatat satu dosen dan SKS dibulatkan.
