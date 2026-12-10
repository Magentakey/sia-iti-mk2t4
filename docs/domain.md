# Domain dan aturan akademik (ringkas)

Ringkasan untuk kerja harian, diambil dari rancangan dan lembar STRIDE. Nomor BR mengacu pada rancangan induk; kalau ada selisih, rancangan induk yang benar.

## Aktor
- Enam role: Mahasiswa, Dosen, Staf Akademik, Staf Prodi, Admin, Pimpinan.
- Kaprodi dan Dosen PA adalah relasi pada akun Dosen, dihitung server di setiap request, tidak disimpan di token.
- Staf Prodi dan Kaprodi dibatasi pada prodinya sendiri (kolom `prodiId`/`study_program_id`). Dosen PA hanya pada mahasiswa bimbingannya. Pimpinan hanya melihat agregat.
- Satu dosen tidak boleh menjadi Kaprodi sekaligus Dosen PA (BR-16). Ditolak server dua arah (penetapan Kaprodi dan penetapan Dosen PA). Penugasan Dosen PA menyimpan riwayat; satu mahasiswa hanya punya satu Dosen PA aktif. Detail: `rbac.md` bagian Kaprodi, Dosen PA, dan Ruang.

## Alur dan aturan yang sudah disepakati
- KRS dua tahap: Dosen PA lalu Kaprodi. Override ada, tidak dapat melewati 24 SKS.
- Urutan validasi KRS di server: jendela periode dan status Aktif, duplikasi, prasyarat, bentrok, batas SKS (19 atau 24 dari riwayat IPK di server, bukan dari klien), kuota (BR-01 sampai BR-05, BR-15).
- Kuota diambil atomik. Kursi ditahan sejak status Diajukan dan dilepas saat ditolak atau dibatalkan.
- KRS dibangun bertahap (v1.15.0). Sudah: jendela periode (periode aktif dan waktu server di antara `krs_open_at` dan `krs_close_at`), satu mata kuliah satu kelas, kelas hanya prodi mahasiswa pada periode aktif (maks 15 kelas), batas SKS lewat satu fungsi `CreditLimit` (sementara 19 tetap, tidak pernah lebih dari 24), kuota atomik (`UPDATE ... WHERE filled < quota`, semua kelas atau tidak sama sekali, CHECK `filled <= quota` di database), dua tahap (Dosen PA lalu Kaprodi), penolakan wajib beralasan. Status: `draf`, `diajukan`, `disetujui_pa`, `disetujui`, `ditolak`; satu KRS per mahasiswa per periode. Mahasiswa bisa menarik KRS hanya saat `diajukan`. Kelas yang sudah dipilih di KRS tidak bisa pindah periode atau mata kuliah (409 `class_in_use`).
- KRS belum: prasyarat dan bentrok jadwal (menunggu modul nilai dan jadwal), batas 19 atau 24 dari IPK (menunggu nilai), blokir tagihan (menunggu modul tagihan), override Staf Akademik, pembatalan KRS yang sudah disetujui.
- Nilai hanya dikelola dosen pengampu (BR-09). Bobot komponen berjumlah 100%. Setelah dikunci, perubahan hanya lewat koreksi Staf Akademik dengan alasan dan persetujuan Kaprodi (BR-11).
- Presensi minimal 75% untuk layak ujian.
- Reset password oleh Admin dicatat di audit log (BR-14). Token reset acak, sekali pakai, 30 menit.
- Hanya satu periode akademik berstatus `aktif` pada satu waktu.
- Berkas unggahan: maks 10 MB, tipe di allowlist, SVG ditolak, nama diacak, disimpan di luar folder publik.
- Login Google hanya untuk email yang sudah terdaftar. Role tetap ditentukan sistem.
- Kunci perubahan mengikuti waktu, diputuskan di server dengan jam server (bukan jam klien):
  - Kelas pada periode berstatus `selesai` tidak dapat diubah (409 `period_closed`) dan tidak bisa dipakai untuk kelas baru.
  - Pertemuan dan presensi (modul menyusul): selama jam kuliah yang dijadwalkan belum lewat, dosen boleh menutup pertemuan lalu melanjutkannya lagi (misalnya PBO 08.00 sampai 10.00, ditutup 09.00, lupa absen, boleh dibuka lagi). Setelah jam selesai lewat, kelas selesai otomatis dan presensinya terkunci. Perubahan sesudah itu hanya lewat koreksi Staf Akademik dengan alasan dan tercatat di audit log.

## Di luar kontrak v1 saat ini
Login Google, 2FA, logout-all, dan beberapa endpoint (jadwal, presensi, nilai, kelas pembelajaran) belum ada di `openapi.yaml`. Tambahkan ke kontrak sebelum dibangun.
