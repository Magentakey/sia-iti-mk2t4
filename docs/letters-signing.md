# QR dan tanda tangan digital surat (v1.30.0)

Setiap surat yang diterbitkan memuat QR. Siapa pun bisa memindainya untuk memeriksa apakah surat itu asli dan isinya belum
diubah, tanpa login. Tanda tangan manual pada hasil cetak tetap ada.

## Yang terjadi saat surat terbit
1. Staf Akademik atau Staf Prodi menekan "Selesai dan beri nomor" (alur lama tidak berubah).
2. Server membekukan isi surat (sudah ada sejak v1.28.0), lalu menghitung `content_hash` (SHA-256 atas JSON kanonik isi beku).
3. Server membuat `verify_code` acak 128 bit (26 karakter base32 huruf kecil), lalu menandatangani nomor surat, waktu terbit, hash,
   kode, dan id kunci dengan Ed25519 (ekstensi `sodium` bawaan PHP). Hasilnya disimpan di `letter_requests`.
4. Audit `letter.sign` mencatat pelaku, id kunci, dan hash (tanpa kunci atau tanda tangan).
5. Templat cetak menampilkan QR yang menunjuk ke `{LETTER_VERIFY_URL}/verifikasi/{verify_code}`.

## Halaman verifikasi publik
`GET /api/v1/public/letters/verify/{code}` (frontend `/verifikasi/:code`). Tanpa login, hanya baca, 30 permintaan per menit per IP.

| Hasil | Ditampilkan |
|---|---|
| Sah | nomor, jenis, tanggal terbit, institusi, penanda tangan, nama dan NIM pemohon **tersamar** (`B*** S***`, `2023****45`) |
| Dicabut | nomor, jenis, tanggal terbit, dan tanggal pencabutan. Alasan dan data pemohon tidak ditampilkan |
| Tidak sah | hanya status. Isi atau tanda tangan tidak cocok; server mencatat peringatan `letter.verify.invalid` |
| Tidak ditemukan (404) | satu pesan yang sama untuk kode salah, format salah, atau surat yang tidak terbit |

Tidak pernah ditampilkan: isi surat, keperluan, prodi, nilai, id, hash, atau tanda tangan. Respons memakai `noindex` dan `no-store`.
Akses publik tidak masuk audit log (hanya hitungan `verify_count` dan `last_verified_at` pada surat).

## Menyalakan di server
1. `php artisan letters:keygen` mencetak nilai untuk `backend/.env`.
2. Tempel `LETTER_SIGNING_KEY_ID` dan `LETTER_SIGNING_KEY` (rahasia: jangan commit, jangan dibagikan). Isi juga `LETTER_SIGNER_NAME`
   bila nama pejabat ingin dicetak, dan `LETTER_VERIFY_URL` bila alamat QR berbeda dari `FRONTEND_URL`.
3. `php artisan config:clear` (atau `config:cache` di server, tetapi jangan di mesin yang menjalankan tes).
4. Terbitkan satu surat, cetak, dan pindai QR-nya dari ponsel.

**Tanpa kunci** di luar lokal, surat tetap terbit seperti sebelumnya tetapi tanpa QR. Di lokal dan tes, kunci diturunkan dari
`APP_KEY` supaya QR bisa dicoba tanpa pengaturan. Kunci yang rusak (bukan base64 32 byte) diperlakukan sebagai tidak ada.

**Alamat QR tidak bisa diubah** pada surat yang sudah tercetak. Tetapkan `LETTER_VERIFY_URL` ke alamat publik production sebelum
menerbitkan surat sungguhan.

## Rotasi kunci
Ganti `LETTER_SIGNING_KEY_ID` dan `LETTER_SIGNING_KEY` dengan hasil `letters:keygen` baru, dan daftarkan kunci publik lama supaya
surat lama tetap sah: `LETTER_OLD_PUBLIC_KEYS={"k1":"<kunci publik k1>"}`. Tanpa itu surat yang ditandatangani kunci lama tampil
"tidak sah". Kunci publik boleh disimpan di mana saja; kunci privat tidak.

## Mencabut surat (v1.30.1)
Hanya Staf Akademik: tombol **Cabut** di halaman Pengajuan surat (surat berstatus selesai atau diambil), alasan wajib minimal 5
karakter. Setelah dicabut halaman verifikasi QR menyatakan **Dicabut**, cetak ditutup (409 `revoked`), status tidak bisa diubah, dan
mahasiswa diberi notifikasi tanpa alasan. Dicatat di audit `letter.revoke`. Pencabutan tidak bisa dibatalkan; bila surat perlu
diterbitkan ulang, ajukan surat baru.

## Memberi kode pada surat lama (v1.30.1)
Surat yang terbit sebelum v1.30.0 tidak punya QR. Setelah kunci diatur:

```
php artisan letters:sign-existing --dry-run
php artisan letters:sign-existing
```

Hanya surat yang isinya sudah dibekukan yang ditandatangani (isi beku itulah yang dijamin). Surat lama tanpa isi beku dilewati karena
isinya akan dibangun dari data sekarang, bukan dari yang dulu dicetak; surat yang dicabut juga dilewati. Perintah aman dijalankan
berulang (surat yang sudah berkode tidak disentuh) dan dicatat di audit `letter.sign` dengan pelaku `system`. Surat yang sudah
tercetak sebelumnya tidak berubah; QR baru muncul saat surat dicetak ulang.

## Batas yang perlu diketahui
- Ini bukti keaslian internal, **bukan tanda tangan elektronik tersertifikasi** (BSrE, Privy, VIDA). Cocok untuk surat keterangan
  kampus yang diverifikasi lewat QR. Dokumen yang wajib TTE tersertifikasi membutuhkan integrasi penyedia tersendiri.
- Surat yang terbit sebelum v1.30.0 tidak punya QR dan tetap bisa dicetak seperti biasa.
- Isi surat dibekukan: mengubah data mahasiswa sesudah terbit tidak membatalkan surat.

## Ancaman yang disentuh
S-01 (kode tidak bisa ditebak, 128 bit), T-02 (perubahan isi, nomor, atau tanggal terdeteksi), R-01 (audit `letter.sign`),
I-01 (data minimal dan tersamar, 404 seragam), E-01 (rute publik terdaftar di `RouteAccessTest`, hanya baca), D-01 (throttle 30 per menit).
Ujinya ada di `backend/tests/Feature/LetterSignatureTest.php`.
