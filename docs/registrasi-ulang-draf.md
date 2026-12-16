# Registrasi ulang (draf rancangan penuh)

**v1.34.0 membangun versi ringan:** tanpa tombol daftar ulang, jendela, atau tabel baru. Status "Terdaftar" dihitung dari tagihan lunas atau dispensasi, dan Staf Akademik punya daftar yang belum registrasi. Isi di bawah adalah rancangan penuh yang tidak dipakai kecuali tim memutuskan lain.

Status: draf untuk dibahas. Rancangan di bawah belum ada kodenya. Isi di bawah adalah usulan, bukan keputusan tim.

## Tujuan
Mahasiswa aktif menyatakan akan melanjutkan studi pada periode berikutnya sebelum KRS dibuka. Yang tidak registrasi ulang dan tidak cuti akademik tidak bisa mengajukan KRS periode itu.

## Usulan alur
1. Staf Akademik membuka jendela registrasi ulang per periode (tanggal buka dan tutup, seperti jendela KRS).
2. Mahasiswa aktif membuka halaman Registrasi ulang dan menekan "Daftar ulang" (satu kali per periode). Status: `belum`, `terdaftar`, `cuti_akademik`.
3. Server memeriksa syarat sebelum menerima: akun aktif, tidak punya tagihan terbit periode sebelumnya yang belum lunas (memakai aturan dispensasi tagihan yang sudah ada), dan bukan mahasiswa yang sudah lulus.
4. Mahasiswa yang cuti akademik tercatat dari kalender akademik (jenis `cuti_akademik`) atau pengajuan terpisah; ia tidak diminta registrasi dan tidak bisa mengajukan KRS pada periode itu.
5. Pengajuan KRS menolak (409 `not_registered`) bila status periode itu bukan `terdaftar`.

## Data dan kontrol yang kemungkinan dibutuhkan
- Tabel `registrations` (mahasiswa, periode, status, waktu, dicatat oleh), unik per mahasiswa per periode.
- Izin baru: `registration.own` (Mahasiswa), `registration.manage` (Staf Akademik), `registration.status` (Staf Prodi, hanya prodinya).
- Audit `registration.open`, `registration.submit`, `registration.override`; notifikasi ke mahasiswa saat jendela dibuka dan H-1 sebelum ditutup (memakai mekanisme notifikasi yang ada).
- STRIDE: keputusan status dari server saja (E-02), jendela memakai jam server (T-01), override Staf Akademik wajib alasan (R-02).

## Pertanyaan terbuka untuk tim
- Apakah registrasi ulang berbayar (terikat tagihan) atau hanya pernyataan?
- Siapa yang mencatat cuti akademik per mahasiswa, dan apakah perlu persetujuan Kaprodi?
- Bolehkah Staf Akademik mendaftarkan mahasiswa yang terlambat (override beralasan)?
- Batas lama cuti akademik berturut-turut dan pengaruhnya pada batas masa studi.
