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
- Jadwal kelas (v1.16.0): slot mingguan (hari 1-7, jam HH:MM disimpan sebagai menit, maks 6 slot per kelas) dengan ruang. Server menolak dua kelas di ruang yang sama atau dosen yang sama pada jam beririsan dalam satu periode (jam berurutan, mis. 08-10 lalu 10-12, boleh), ruang nonaktif, dan ruang yang kapasitasnya di bawah kuota. Pemeriksaan berjalan dalam transaksi dengan kunci per periode (`pg_advisory_xact_lock`). Bentrok jadwal antar kelas pilihan ditolak di KRS (422 per kelas); kelas tanpa jadwal tidak bisa bentrok.
- Nilai (v1.17.0): 1-8 komponen per kelas, bobot bulat 1-100 berjumlah 100, nilai mentah 0-100 maks dua desimal. Peserta kelas hanya mahasiswa dengan KRS `disetujui`. Nilai akhir = jumlah(nilai x bobot) / 100, dibulatkan dua desimal. Skala (asumsi, perlu disetujui tim): >=85 A (4,0), >=80 AB (3,5), >=70 B (3,0), >=65 BC (2,5), >=56 C (2,0), >=40 D (1,0), selain itu E (0). Lulus bila bobot huruf >= 1,0 (D). Dosen mengunci nilai akhir kelas (semua peserta harus lengkap); sesudah itu hanya lewat koreksi (BR-11). Kelas terkunci tidak bisa ganti mata kuliah, periode, atau dosen.
- IPK dan KHS: hanya nilai terkunci. Mata kuliah yang diulang dihitung sekali dengan nilai terbaik; IPK dibobot SKS. Batas SKS KRS: 24 bila IPK >= 3,00, selain itu 19 (tanpa nilai: 19), tidak pernah lebih dari 24. Prasyarat mata kuliah dianggap terpenuhi bila nilai terbaiknya lulus; diperiksa saat menyimpan draf dan saat mengajukan KRS.
- KRS belum: blokir tagihan (menunggu modul tagihan), override Staf Akademik, pembatalan KRS yang sudah disetujui.
- Nilai hanya dikelola dosen pengampu (BR-09). Bobot komponen berjumlah 100%. Setelah dikunci, perubahan hanya lewat koreksi Staf Akademik dengan alasan dan persetujuan Kaprodi (BR-11).
- Presensi (v1.18.0): dosen pengampu membuka pertemuan dari slot jadwal hanya pada hari dan selama jam slot (jam server, zona `ACADEMIC_TIMEZONE`), atau menjadwalkan kelas pengganti atau tambahan pada tanggal dan jam bebas (hari ini atau nanti; baru bisa diisi saat jam mulai tiba; boleh dipindah ke hari lain, juga setelah jamnya lewat bila kelas tidak jadi berlangsung; status kembali dijadwalkan dan presensinya dihapus, dengan alasan wajib bila sudah ada catatan hadir, izin, atau sakit dan tercatat di audit. Pembatalan hanya sebelum mulai). Nomor pertemuan harus mengikuti urutan waktu: pertemuan berikutnya tidak boleh lebih awal dari yang sebelumnya dan sebaliknya. Maks 16 pertemuan per kelas, satu pertemuan per slot per hari. Peserta adalah mahasiswa dengan KRS `disetujui`. Status hadir, izin, sakit, alpa. Dosen boleh menutup (yang belum dicatat menjadi alpa) lalu membuka lagi selama jam belum lewat; begitu jam selesai lewat presensi terkunci dan hanya Staf Akademik yang mengoreksi dengan alasan (tercatat di audit). Kehadiran = hadir / pertemuan selesai (ditutup atau jam lewat); izin dan sakit tidak dihitung hadir; layak ujian bila minimal 75%.
- Laporan (v1.19.0): ringkasan per prodi dan periode (jumlah mahasiswa, KRS per status, keterisian kuota kelas, rata-rata dan kelulusan nilai terkunci, sebaran huruf, mahasiswa layak ujian). Hanya agregat; Pimpinan tidak melihat kelompok kurang dari 5 orang.
- Reset password oleh Admin dicatat di audit log (BR-14). Token reset acak, sekali pakai, 30 menit.
- Hanya satu periode akademik berstatus `aktif` pada satu waktu.
- Berkas unggahan: maks 10 MB, tipe di allowlist, SVG ditolak, nama diacak, disimpan di luar folder publik.
- Login Google hanya untuk email yang sudah terdaftar. Role tetap ditentukan sistem.
- Kunci perubahan mengikuti waktu, diputuskan di server dengan jam server (bukan jam klien):
  - Kelas pada periode berstatus `selesai` tidak dapat diubah (409 `period_closed`) dan tidak bisa dipakai untuk kelas baru.
  - Pertemuan dan presensi (v1.18.0): selama jam kuliah yang dijadwalkan belum lewat, dosen boleh menutup pertemuan lalu melanjutkannya lagi (misalnya PBO 08.00 sampai 10.00, ditutup 09.00, lupa absen, boleh dibuka lagi). Setelah jam selesai lewat, kelas selesai otomatis dan presensinya terkunci. Perubahan sesudah itu hanya lewat koreksi Staf Akademik dengan alasan dan tercatat di audit log.

## Di luar kontrak v1 saat ini
Login Google, 2FA, logout-all, dan beberapa endpoint (jadwal, presensi, nilai, kelas pembelajaran) belum ada di `openapi.yaml`. Tambahkan ke kontrak sebelum dibangun.
