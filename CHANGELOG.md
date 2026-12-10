# Changelog SIA ITI T4

Format: `jam tanggal (WIB) · versi · judul`, diikuti ringkasan dan status. Terbaru di atas.
Versi mengikuti MAJOR.MINOR.PATCH: MINOR untuk fitur baru, PATCH untuk perbaikan.
Waktu entri yang sudah merge diambil dari riwayat git. Status "belum diuji" berarti belum dijalankan oleh tim di lokal atau CI.

## Belum dirilis

### 05:30 11/12/2026 · v1.24.0 · Satu hari per mata kuliah, kelas A dan B (STRIDE T-01)
- Jadwal mingguan kelas dibatasi satu slot (satu hari per minggu); `PUT /class-offerings/{id}/schedules` menolak lebih dari satu slot (422 `slots`). Jadwal berbeda untuk mata kuliah yang sama dibuat sebagai kelas lain (A, B), dan Mahasiswa hanya boleh satu kelas per mata kuliah (aturan lama, tetap ditolak server 422 `classIds.N`). Halaman Pilih mata kuliah otomatis mengganti kelas A dengan B bila Mahasiswa mencentang kelas lain dari mata kuliah yang sama.
- Data demo: tidak ada lagi kelas dua pertemuan; UM101, IF101, IF301, dan IF302 punya kelas A dan B dengan dosen dan jadwal berbeda. Jalankan `php artisan migrate:fresh --seed` agar data lama (dua slot) hilang.
- Asumsi: kelas yang sudah terlanjur punya lebih dari satu slot di database tetap terbaca, tetapi tidak bisa disimpan ulang sebelum dikurangi menjadi satu; tidak ada migrasi data.
- Perubahan tes lama: `ScheduleTest` (tiga tes menyesuaikan satu slot, satu tes baru untuk batas satu slot), `CalendarAndKrsOptionsTest` (tes enam slot diganti satu slot mingguan).

### 06:10 11/12/2026 · v1.23.0 · KRS dua halaman, semester dan prasyarat, kalender akademik dan pembelajaran, data demo (STRIDE E-01, T-01, R-01)
- KRS Mahasiswa dipecah: KRS saya (`/krs`, isi tersimpan, status, Ajukan, Tarik, Batalkan) dan Pilih mata kuliah (`/krs/pilih`, kelas tersimpan tercentang, kolom semester dan prasyarat lulus atau belum, alasan tidak bisa dipilih). Tombol Perbarui kembali ke halaman pilih. Label status: Menunggu validasi Dosen PA, Menunggu validasi Staf Prodi.
- Aturan semester: kolom `users.entry_year` (angkatan, diisi Admin lewat form akun atau API). Semester = (tahun mulai periode dikurangi angkatan) kali 2 tambah 1 (ganjil) atau 2 (genap). Mata kuliah yang semester terendahnya di kurikulum aktif lebih tinggi dari semester mahasiswa ditolak server (422 `classIds.N`). `GET /krs/mine/options` mengirim kelas, prasyarat, `minSemester`, `eligible`, dan alasan.
- Kalender akademik: tabel `academic_events` (kegiatan, seminar, libur, cuti_bersama, ujian, lainnya), endpoint `/academic-events` (baca semua role, tulis hanya Staf Akademik, audit `calendar.event.*`), halaman Kalender akademik berbentuk kalender bulanan.
- Jadwal pembelajaran: `GET /schedule/learning` untuk Mahasiswa dan Dosen, pertemuan 1 sampai 16 per kelas dihitung dari slot mingguan (sampai 6 slot) pada rentang perkuliahan periode, libur dan cuti bersama dilewati. Tab Kalender pembelajaran di halaman Jadwal. Mengulang mata kuliah memakai kelas periode berjalan.
- Seeder: `DatabaseSeeder` dan `MasterDataSeeder` idempoten (memperbaiki galat unique `study_programs_code_unique` pada `db:seed` kedua), `DemoSeeder` baru khusus `APP_ENV=local` (lihat `docs/demo-data.md`).
- Asumsi (perlu disetujui tim): tanpa angkatan, aturan semester tidak diterapkan; jadwal pembelajaran adalah rencana hasil hitung, bukan baris `class_meetings` (presensi tetap lewat alur pertemuan yang ada); setiap kemunculan slot dihitung satu pertemuan; Mahasiswa melihat kelas dari KRS berstatus diajukan, disetujui_pa, atau disetujui; kalender dikelola Staf Akademik saja; tanggal libur pada data demo bukan tanggal resmi.
- Tidak ada perubahan pada tes lama. Sandbox: 518 tes lulus (3844 assertion), Pint bersih, build frontend berhasil, OpenAPI valid (75 path, tanpa `$ref` rusak). Dua kesalahan yang disisipkan (cek semester, pelewatan libur) digagalkan tes. Status: belum diuji tim di lokal atau CI.

### 04:30 11/12/2026 · v1.22.0 · Tagihan, pembayaran, dan role Staf Keuangan (STRIDE T-01, E-01, I-01, I-02, R-01, R-02)
- Dasar: usulan TGH-1 sampai TGH-9 di dokumen rancangan, belum semuanya dikonfirmasi tim. Keputusan yang saya ambil dicatat di Asumsi di bawah.
- Role baru `staf_keuangan` (akun seed `stafkeuangan`, tanpa prodi). Izin baru: `billing.manage` (Staf Keuangan), `billing.own` (Mahasiswa), `billing.status` (Staf Akademik, Staf Prodi), `billing.summary` (Staf Keuangan, Pimpinan). Admin tidak punya akses data tagihan.
- Migrasi `2026_12_11_100000_create_billing_tables`: `billing_rates`, `invoices` (status draf, terbit, dibatalkan; indeks unik parsial satu tagihan aktif per mahasiswa per periode), `invoice_items`, `payments` (jenis bayar atau pembalikan, `reference` unik, `reverses_id` unik, CHECK nominal > 0), `billing_waivers`.
- Endpoint: `/billing/rates` (GET, PUT), `/billing/invoices/generate`, `/billing/invoices/issue`, `/billing/invoices` (+ `/{id}`, `/{id}/cancel`, `/{id}/payments`), `/billing/payments/{id}/reverse`, `/billing/waivers` (GET, POST, DELETE), `/billing/mine`, `/billing/status`, `/billing/summary`. Nominal bulat rupiah, sisa dan status bayar dihitung server dari pembayaran. Pembayaran tidak pernah diubah atau dihapus; salah catat dibalik sekali dengan alasan.
- KRS: `POST /krs/mine/submit` ditolak 409 `billing_unpaid` bila ada tagihan terbit periode itu yang belum lunas dan tanpa dispensasi; `GET /krs/mine` menambah `billingBlocked`.
- Semua aksi diaudit (`billing.rates.save`, `billing.invoice.generate`, `billing.invoice.issue`, `billing.invoice.cancel`, `billing.payment.record`, `billing.payment.reverse`, `billing.waiver.grant`, `billing.waiver.revoke`, `billing.summary.view`).
- Frontend: halaman Tagihan dan pembayaran untuk Staf Keuangan (tagihan, tarif, dispensasi, ringkasan), Tagihan saya untuk Mahasiswa, Status pembayaran untuk Staf Akademik dan Staf Prodi, Ringkasan tagihan untuk Pimpinan, peringatan dan tombol Ajukan KRS nonaktif saat diblokir.
- Asumsi (perlu disetujui tim): tarif per prodi dan periode, bukan per angkatan (akun belum punya angkatan); pembayaran dicatat manual tanpa unggah bukti; tidak ada cicilan terjadwal atau denda; blokir KRS hanya bila sudah ada tagihan terbit; periode selesai mengunci tarif, tagihan, dan dispensasi; Staf Keuangan hanya punya `master.read` selain izin tagihan.
- Perubahan tes lama: `UserManagementTest` menyesuaikan jumlah akun seed (7 akun).
- Tidak ada perubahan pada tes lama selain jumlah akun seed. Sandbox: 492 tes lulus (3713 assertion), grup stride 461 lulus (3402 assertion), Pint bersih, build frontend berhasil, OpenAPI valid (71 path, tanpa `$ref` rusak). Tiga kesalahan yang disisipkan (cek sisa tagihan, cek dispensasi, cek pembatalan berpembayaran) digagalkan tes. Status: belum diuji tim di lokal atau CI.

### 03:35 11/12/2026 · v1.21.0 · Tahap kedua KRS dan koreksi nilai oleh Staf Prodi, buka kunci nilai (STRIDE E-01, E-03, T-02, R-01)
- Permintaan tim dari dokumen rancangan (11/12/2026): tahap kedua persetujuan KRS dan keputusan koreksi nilai dipindah dari Kaprodi ke Staf Prodi prodi terkait; Staf Akademik boleh membuka kunci nilai kelas dengan alasan; hanya dosen pengampu yang memindah atau membatalkan pertemuan presensi (sudah demikian, tanpa perubahan kode).
- KRS: izin `krs.decide` kini Dosen dan Staf Prodi. Dosen PA tetap memutuskan tahap `diajukan`; Staf Prodi dengan `study_program_id` sama dengan prodi mahasiswa memutuskan tahap `disetujui_pa`. Dosen lain, Kaprodi (Dosen), dan Staf Prodi prodi lain dijawab 404. `myStage` kini `pa` atau `prodi` (sebelumnya `kaprodi`). `needsAction` berlaku untuk Dosen PA (tahap 1) dan Staf Prodi (tahap 2). Nama field `head` dan audit `krs.head_decision` dipertahankan agar kontrak tidak pecah; artinya keputusan tahap kedua.
- Koreksi nilai: `grade.correction.decide` dan `grade.correction.read` kini Staf Prodi (prodi kelas), bukan Dosen. Aturan "pengampu tidak boleh memutuskan kelasnya sendiri" dihapus karena Dosen tidak lagi punya izin ini. Staf Prodi prodi lain atau tanpa prodi 404; Dosen 403.
- Baru `POST /class-offerings/{id}/grades/unlock` (izin `grade.unlock`, Staf Akademik): alasan wajib 5-500 karakter, nilai akhir (`class_grades`) kelas dihapus sehingga KHS, IPK, dan laporan tidak memakainya, nilai mentah tetap, dosen pengampu bisa mengubah lalu mengunci ulang. 409 `grades_not_locked`, `period_closed` (periode selesai), dan `correction_exists` (kelas pernah dikoreksi, karena riwayat koreksi menunjuk nilai akhir). Audit `grade.unlock`.
- Kaprodi tetap ada sebagai relasi (penetapan, BR-16, hak baca KRS dan KHS prodinya), tetapi tidak lagi punya keputusan.
- Frontend: halaman persetujuan KRS untuk Staf Prodi (menu dan label), halaman Koreksi nilai untuk Staf Prodi, tombol dan dialog Buka kunci nilai untuk Staf Akademik, teks status "Menunggu Staf Prodi".
- Asumsi (perlu disetujui tim): buka kunci ditolak bila kelas pernah dikoreksi atau periode sudah selesai; satu Staf Prodi per prodi cukup untuk menyetujui (tidak ada persetujuan ganda).
- Tidak ada migrasi baru. Sandbox: 457 tes lulus (3310 assertion), grup stride 426 lulus, Pint bersih, build frontend berhasil. Status: belum diuji tim di lokal atau CI.

### 23:55 10/12/2026 · v1.20.0 · Pembatalan KRS dan override Staf Akademik (STRIDE T-01, E-01, E-03, R-01)
- `POST /krs/mine/cancel` (izin `krs.cancel`, Mahasiswa): membatalkan KRS berstatus `disetujui_pa` atau `disetujui`, hanya pada jendela KRS atau jendela perubahan KRS (409 `krs_closed`), alasan wajib 5-500 karakter. Kursi dilepas, persetujuan dihapus, KRS kembali `draf` dengan pilihan kelas tetap. Ditolak bila sudah ada presensi atau nilai pada salah satu kelasnya (409 `krs_in_use`). Audit `krs.cancel`.
- `POST /krs/{id}/override` (izin `krs.override`, hanya Staf Akademik): `add` atau `remove` satu kelas pada KRS `disetujui` di periode aktif, alasan wajib. Tambah boleh melewati jendela KRS, prasyarat, dan kuota penuh (kuota kelas naik satu, sebab database menjaga filled <= quota); tidak pernah melewati 24 SKS, bentrok jadwal, duplikasi mata kuliah, atau prodi mahasiswa (422). Lepas menyisakan minimal satu kelas dan ditolak bila kelas sudah berjalan. Audit `krs.override` memuat kelas lama dan baru, alasan, `overQuota`, `quotaBefore`, `prerequisitesMet`.
- `GET /krs/mine` menambah `krsChangeOpen`.
- Frontend: tombol Batalkan KRS di halaman KRS Mahasiswa; bagian Override Staf Akademik di detail KRS (tambah kelas dari kelas prodi mahasiswa, lepas kelas).
- Asumsi (perlu disetujui tim): jendela perubahan KRS (`krs_change_open_at` sampai `krs_change_close_at`) dipakai untuk pembatalan; override hanya pada KRS yang sudah disetujui penuh; kuota dinaikkan satu saat override ke kelas penuh.
- Tidak ada migrasi baru. Sandbox: 453 tes lulus (3247 assertion), grup stride 422 lulus, Pint bersih, build frontend berhasil. Status: belum diuji tim di lokal atau CI.

### 23:40 10/12/2026 · v1.19.0 · Laporan agregat per prodi (STRIDE I-02, R-01)
- `GET /reports/overview?periodId=&prodiId=` (izin `report.view`): per prodi jumlah mahasiswa, KRS per status, kelas dan keterisian kuota, rata-rata dan kelulusan serta sebaran huruf dari kelas yang nilainya terkunci, dan jumlah mahasiswa layak ujian (kehadiran minimal 75%). Hanya angka agregat, tanpa id, nama, atau username orang. Tanpa `periodId` dipakai periode aktif.
- Cakupan: Pimpinan, Staf Akademik, dan Admin lintas prodi; Staf Prodi hanya prodinya (prodi lain 404); Mahasiswa dan Dosen 403. Untuk Pimpinan, kelompok kurang dari 5 orang disamarkan (`suppressed`, angka null). Setiap pembukaan laporan dicatat di audit `report.view`.
- Frontend: halaman Laporan (menu Pimpinan, Staf Akademik, Staf Prodi, Admin) dengan pilihan periode, tabel per prodi, dan sebaran nilai.
- Asumsi (perlu disetujui tim): batas kelompok minimal 5 untuk Pimpinan; nilai hanya dari kelas terkunci; layak ujian memakai batas 75% yang sama dengan presensi.
- Tidak ada migrasi baru. Sandbox: 435 tes lulus (3137 assertion), grup stride 404 lulus, Pint bersih, build frontend berhasil. Status: belum diuji tim di lokal atau CI.

### 23:10 10/12/2026 · v1.18.0 · Pertemuan dan presensi dengan kunci jam server (STRIDE T-02, E-01, I-01, R-01)
- Dosen pengampu membuka pertemuan dari slot jadwal: `POST /class-offerings/{id}/meetings` (izin `attendance.manage`). Tanggal dan jam tidak dikirim klien: tanggal hari ini dan jam slot diambil dari jam server pada zona kampus (`ACADEMIC_TIMEZONE`, bawaan Asia/Jakarta; berkas `config/academic.php`). Hanya pada hari slot dan selama jam slot (422 `slotId`), satu pertemuan per slot per hari (409 `meeting_exists`), nomor berurutan maks 16 (422), periode selesai 409 `period_closed`, dosen lain 404. Audit `attendance.meeting.open`.
- Mengisi presensi: `PUT /class-meetings/{id}/attendance` (maks 500 baris, atomik; status hadir, izin, sakit, alpa; hanya peserta dengan KRS `disetujui`, tanpa dobel). `POST /class-meetings/{id}/close` mencatat alpa untuk yang belum dicatat, `POST /class-meetings/{id}/reopen` membuka lagi. Keduanya hanya selama jam belum lewat. Begitu jam selesai lewat (jam server) presensi terkunci: 409 `meeting_locked`; ditutup 409 `meeting_closed`. Audit `attendance.save`, `attendance.close`, `attendance.reopen`.
- Koreksi setelah terkunci: `POST /class-meetings/{id}/attendance/correction` (izin `attendance.correct`, hanya Staf Akademik). Hanya setelah jam selesai (sebelumnya 409 `meeting_open`), alasan wajib 5-500 karakter, status harus berbeda (tanpa catatan dianggap alpa). Alasan dan pelaku tersimpan di baris presensi; status lama dan baru ada di audit `attendance.correction` (R-01).
- Membaca: `GET /class-offerings/{id}/meetings` (pertemuan dan slot dengan `openNow`), `GET /class-meetings/{id}`, `GET /class-offerings/{id}/attendance` (rekap) dengan izin `attendance.class.read`: pengampu kelasnya, Staf Prodi prodinya (lainnya 404), Staf Akademik dan Admin semua. `GET /attendance/mine` (izin `attendance.own`): kehadiran Mahasiswa per kelas dari KRS yang disetujui pada periode aktif atau `periodId`.
- Rekap: persen = hadir / pertemuan selesai (ditutup dosen atau jam lewat) x 100; izin dan sakit tidak dihitung hadir; pertemuan selesai tanpa catatan dihitung alpa; layak ujian bila minimal 75% (null bila belum ada pertemuan selesai).
- Frontend: Presensi (Mahasiswa: kehadiran per kelas dan layak ujian), Presensi (Dosen: daftar kelas, buka pertemuan dari slot yang aktif menurut jam server, isi dan simpan, tutup, buka lagi, rekap), Akademik > Presensi kelas (Staf Akademik, Staf Prodi, Admin memantau; Staf Akademik mengoreksi dengan alasan).
- Kelas pengganti dan tambahan: `POST /class-offerings/{id}/meetings` juga menerima `date`, `startTime`, `endTime` (alternatif dari `slotId`) agar dosen bisa menjadwalkan pertemuan pada tanggal dan jam bebas, hari ini atau nanti (mis. kelas pengganti karena dosen sakit). Tanggal atau jam yang sudah lewat ditolak. Status baru `dijadwalkan` (belum mulai): presensi belum bisa diisi, ditutup, atau dibuka lagi (409 `meeting_not_started`) dan belum dihitung di rekap. Penanda `extra` pada pertemuan.
- Urutan nomor mengikuti waktu (dua arah): pertemuan ke-N tidak boleh mulai lebih awal dari selesainya pertemuan ke-(N-1), dan tidak boleh selesai melewati mulainya pertemuan ke-(N+1). Berlaku saat membuka maupun mengubah jadwal (422).
- `PATCH /class-meetings/{id}` memindahkan tanggal dan jam pertemuan, termasuk pertemuan yang terlewat (mis. kelas Selasa 08-10 tidak berlangsung karena dosen sakit dan dikabari Rabu, dipindah ke Sabtu): status kembali menjadi dijadwalkan dan catatan presensinya dihapus. Bila ada catatan hadir, izin, sakit, atau koreksi, `reason` 5-500 karakter wajib dan jumlah yang terhapus per status masuk audit (R-01); `DELETE /class-meetings/{id}` membatalkannya dan menurunkan nomor pertemuan sesudahnya. Keduanya hanya dosen pengampu (izin `attendance.manage`), audit `attendance.meeting.reschedule` dan `attendance.meeting.cancel`. Dosen tidak boleh bentrok dengan pertemuan lain atau slot kelas lain miliknya.
- Asumsi (perlu disetujui tim): kelas pengganti tidak mencatat ruang; pembatalan hanya untuk pertemuan yang belum mulai; memindahkan pertemuan yang sudah punya presensi hadir, izin, atau sakit diizinkan dengan alasan wajib dan jejak audit (dosen pengampu saja).
- Migrasi tambahan `2026_12_10_280000_add_extra_to_class_meetings` (kolom `is_extra`). Jalankan `php artisan migrate`.
- Migrasi baru `2026_12_10_270000_create_attendance_tables`: tabel `class_meetings` dan `attendances` dengan CHECK nomor 1-16, jam, status, serta unik (kelas, nomor), (kelas, tanggal, jam mulai), (pertemuan, mahasiswa). Jalankan `php artisan migrate`. Tambahkan `ACADEMIC_TIMEZONE=Asia/Jakarta` di `.env` bila zona kampus lain (bawaan sudah Asia/Jakarta). Bergantung pada v1.16.0 (jadwal) dan v1.17.0 sudah merge.
- Asumsi yang perlu disetujui tim (keputusan saya, belum dikonfirmasi): pertemuan hanya bisa dibuka selama jam slot (bukan sebelum atau sesudahnya); zona kampus Asia/Jakarta; izin dan sakit tidak dihitung hadir untuk batas 75%; peserta hanya KRS disetujui penuh; Staf Prodi dan Admin hanya membaca; kehadiran tidak otomatis memblokir ujian (hanya ditampilkan).
- Tes baru `AttendanceTest` (32 tes, grup `stride`): izin 6 role x 9 endpoint, buka menurut jam server (tepat jam mulai lolos, tepat jam selesai ditolak, hari lain, zona UTC), tanggal klien diabaikan, slot kelas lain, satu per slot per hari, maks 16, pengampu saja, validasi dan atomik, kunci tepat jam selesai, tutup dan buka lagi, koreksi, rekap 75%, presensi saya, cakupan baca, CHECK database. Diuji dengan menyisipkan tiga kesalahan (kunci jam dimatikan, cek jam buka dimatikan, koreksi sebelum kunci dibolehkan): masing-masing digagalkan tes.
- Belum: pembukaan pertemuan oleh jadwal otomatis, presensi mandiri lewat QR atau lokasi, notifikasi kehadiran rendah, pemblokiran peserta ujian dari batas 75%, ekspor rekap, pertemuan pengganti di luar jadwal, izin dengan lampiran.
- Status: diuji di sandbox: `php artisan test` 406 lulus (2926 assertion), grup `stride` 375 lulus, Pint tanpa temuan, `migrate:fresh --seed` lulus, YAML OpenAPI valid, build frontend lulus, lint tanpa peringatan baru. Belum diuji manual di browser.

### 21:30 10/12/2026 · v1.17.0 · Nilai, KHS, koreksi nilai, prasyarat dan batas SKS dari IPK (STRIDE T-01, T-02, E-01, E-02, I-01, I-02, R-01, R-02)
- Komponen penilaian: `PUT /class-offerings/{id}/grade-components` (izin `grade.manage`, hanya dosen pengampu; dosen lain 404). 1 sampai 8 komponen, nama unik, bobot bulat 1-100 dan total harus 100. Komponen yang membawa `id` dipertahankan beserta nilainya, komponen yang dibuang menghapus nilai mentahnya (jumlah nilai terhapus dicatat di audit `grade.components`).
- Nilai mentah: `GET /class-offerings/{id}/grades` (izin `grade.class.read`: pengampu kelasnya, Staf Prodi kelas prodinya, Staf Akademik dan Admin semua) dan `PUT /class-offerings/{id}/grades` (maks 2000 baris, atomik, 0-100 maks dua desimal, `null` menghapus). Peserta hanya mahasiswa dengan KRS `disetujui` pada kelas itu (T-01, I-01); nilai untuk bukan peserta atau komponen kelas lain ditolak 422 per baris. Audit `grade.save`.
- Kunci: `POST /class-offerings/{id}/grades/lock` hanya bila bobot 100, ada peserta, dan semua peserta lengkap di semua komponen (422 menyebut nama yang belum lengkap). Nilai akhir, huruf, dan bobot dihitung server dalam satu transaksi, pelaku dan waktu kunci disimpan, audit `grade.lock`. Kunci tidak bisa dibuka lagi oleh dosen; komponen dan nilai ditolak 409 `grades_locked`. Kelas terkunci tidak bisa ganti mata kuliah, periode, atau dosen (409 `grades_locked`).
- KHS dan IPK: `GET /grades/mine` (izin `grade.own`) dan `GET /students/{id}/transcript` (izin `grade.student.read`; Dosen PA mahasiswa itu, Kaprodi prodinya, Staf Prodi prodinya, Staf Akademik, Admin; di luar cakupan 404). Hanya nilai terkunci. IPK memakai nilai terbaik per mata kuliah (mengulang dihitung sekali) dan bobot SKS. Detail KRS memuat `studentGpa` untuk peninjau.
- Koreksi pasca-kunci (BR-11): Staf Akademik mengajukan `POST /grade-corrections` (alasan wajib, nilai harus berbeda, satu koreksi menunggu per nilai: 409 `correction_pending`, dijaga juga oleh indeks unik parsial di database). Hanya Kaprodi prodi kelas yang memutuskan `POST /grade-corrections/{id}/decision` (setuju memperbarui nilai akhir, huruf, dan bobot sehingga IPK ikut berubah; tolak wajib catatan; sudah diputuskan 409). Dosen lain 404; Kaprodi yang juga pengampu kelas itu tidak boleh memutuskan koreksi kelasnya sendiri (403). Daftar `GET /grade-corrections` (filter `status`, `needsAction`). Audit `grade.correction.request` dan `grade.correction.decision` (nilai lama, baru, alasan).
- KRS memakai nilai: prasyarat mata kuliah (dari `course_prerequisites`) harus sudah lulus dengan nilai terbaik minimal D, diperiksa saat menyimpan draf dan saat mengajukan (422 pada `classIds.N`, "Prasyarat belum lulus: ..."). Batas SKS kini 24 bila IPK 3,00 atau lebih, selain itu 19 (tanpa nilai 19), tidak pernah lebih dari 24; tetap dihitung server lewat `CreditLimit`.
- `GET /class-offerings?lecturerId=` untuk daftar kelas yang diampu; respons kelas memuat `gradesLocked`.
- Frontend: Nilai dan KHS (Mahasiswa: nilai per periode, IPS, IPK, SKS lulus), Nilai (Dosen: daftar kelas, halaman komponen, input nilai, kunci dengan konfirmasi), Akademik > Koreksi nilai (Staf Akademik mengajukan, Kaprodi memutuskan, Admin melihat), IPK pada tinjauan KRS.
- Migrasi baru `2026_12_10_260000_create_grades_tables`: tabel `grade_components`, `grade_scores`, `class_grades`, `grade_corrections`, kolom kunci pada `class_offerings`, CHECK (bobot 1-100, nilai 0-100, huruf, bobot huruf, status) dan indeks unik parsial. Jalankan `php artisan migrate`. Bergantung pada v1.16.0 (jadwal) dan v1.15.0 (KRS) sudah merge.
- Asumsi yang perlu disetujui tim (keputusan saya, belum dikonfirmasi): skala >=85 A (4,0), >=80 AB (3,5), >=70 B (3,0), >=65 BC (2,5), >=56 C (2,0), >=40 D (1,0), selain itu E; lulus mulai D; IPK >= 3,00 mendapat 24 SKS; mengulang dihitung sekali dengan nilai terbaik; prasyarat mensyaratkan nilai terkunci yang lulus (mengambil bersamaan tidak cukup); kunci nilai tidak bisa dibuka dosen; koreksi hanya disetujui Kaprodi dan bukan pengampu kelas itu; batas IPK dihitung dari semua nilai terkunci.
- Tes baru `GradeTest` (47 tes, grup `stride`): skala dan perhitungan, hak akses 6 role x 9 endpoint, hanya pengampu mengelola, validasi komponen, ID dipertahankan dan nama bertukar, peserta hanya KRS disetujui, nilai atomik, kunci dan hitungan nilai akhir, kunci ulang 409, kelas terkunci, KHS dan IPK (mengulang), cakupan transkrip, prasyarat, batas SKS 24 atau 19, alur koreksi lengkap, audit, CHECK database. `KrsTest` disesuaikan (`studentGpa`).
- Belum: remedial atau nilai tunda (T), skala nilai per prodi, ekspor KHS PDF, pembukaan kunci oleh Kaprodi, notifikasi nilai terbit, pengiriman nilai massal dari berkas, tampilan transkrip untuk Dosen PA di halaman sendiri (data sudah tersedia di API).
- Status: diuji di sandbox: `php artisan test` 374 lulus (2625 assertion), grup `stride` 343 lulus, Pint tanpa temuan, `migrate:fresh --seed` lulus, YAML OpenAPI valid tanpa referensi putus, build frontend lulus, lint tanpa peringatan baru. Tiga kesalahan disisipkan (prasyarat dimatikan, cek pengampu dimatikan, pengampu boleh menyetujui koreksinya sendiri): masing-masing digagalkan tes. Belum diuji manual di browser.

### 20:10 10/12/2026 · v1.16.0 · Jadwal kelas dan bentrok di KRS (STRIDE T-01, E-01, I-02, R-01)
- Jadwal mingguan per kelas: `GET /class-offerings/{id}/schedules` (semua role login; Mahasiswa hanya kelas prodinya), `PUT /class-offerings/{id}/schedules` (izin `class.write`; mengganti seluruh jadwal secara atomik; maks 6 slot; hari 1-7, jam HH:MM, ruang). Respons kelas memuat ringkasan `schedule`. Audit `class_schedule.update` (jadwal lama dan baru).
- Aturan di server: jam selesai setelah jam mulai; slot sekelas tidak beririsan (berurutan boleh, mis. 08-10 lalu 10-12); ruang harus aktif dan kapasitasnya tidak di bawah kuota; tidak ada dua kelas di ruang yang sama atau dosen yang sama pada jam beririsan dalam satu periode. Pesan kesalahan menyebut kelas yang bertabrakan (422 per slot, `slots.N.roomId` atau `slots.N.startTime`). Pemeriksaan berjalan dalam transaksi dengan kunci per periode (`pg_advisory_xact_lock`) supaya dua permintaan serentak tidak sama-sama lolos. CHECK database untuk hari dan jam; ruang yang dipakai jadwal tidak bisa dihapus.
- Staf Prodi hanya menyusun jadwal kelas prodinya (prodi lain 404). Periode selesai 409 `period_closed`.
- Fleksibel (arahan tim): hari, jam, dan ruang kelas boleh diubah kapan saja, termasuk saat kelas sudah dipilih di KRS (mis. dosen sakit atau ruang berubah). Syarat yang dijaga server: bentrok ruang dan dosen seperti biasa, serta jadwal baru tidak boleh bentrok dengan kelas lain di KRS mahasiswa yang sudah memilih kelas itu (409 `class_in_use`, jadwal lama tetap). Kuota kelas tidak boleh melebihi kapasitas ruang terkecil yang dipakai, dan mengganti dosen pengampu diperiksa bentroknya dengan kelas lain dosen itu. Belum ada notifikasi ke mahasiswa saat jadwal berubah.
- KRS: bentrok jadwal antar kelas pilihan ditolak (422 pada `classIds.N`, "Jadwal bentrok dengan K1 kelas A (Senin 08:00-10:00)") saat menyimpan draf dan diperiksa ulang saat mengajukan. Kelas tanpa jadwal tidak bisa bentrok (jadwal bisa menyusul). Detail KRS memuat jadwal tiap kelas.
- `GET /schedule/mine` (izin baru `schedule.mine`: Mahasiswa dan Dosen): Mahasiswa dari KRS yang menahan kursi (dengan status KRS), Dosen dari kelas yang ia ampu.
- Frontend: halaman Jadwal kuliah (Mahasiswa) dan Jadwal mengajar (Dosen), Akademik > Jadwal kelas (Staf Akademik dan Staf Prodi menyusun, Admin melihat), kolom jadwal pada pemilih kelas dan tinjauan KRS.
- Migrasi baru `2026_12_10_250000_create_class_schedules`: jalankan `php artisan migrate`. Seeder lokal memberi tiga kelas contoh jadwal (kuota contoh diturunkan ke 30 agar muat di ruang terkecil) dan hanya berlaku pada database baru.
- Tes baru `ScheduleTest` (28 tes, grup `stride`) dan penyesuaian `KrsTest` (field `schedule` pada kelas KRS): hak akses 6 role, validasi bentuk, bentrok ruang dan dosen, periode berbeda, cakupan prodi, kunci KRS, kuota dan kapasitas, ganti dosen, bentrok di KRS, jadwal saya, audit, CHECK database. Diuji dengan menyisipkan empat kesalahan (cek ruang, cek dosen, cek bentrok KRS, cek bentrok KRS pemilih kelas dimatikan): masing-masing digagalkan tes.
- Belum: jadwal ujian, ruang berdasarkan jenis (teori atau lab), pengelolaan hari libur, tampilan kalender mingguan.
- Status: diuji di sandbox: `php artisan test` 327 lulus (2212 assertion), grup `stride` 296 lulus, Pint tanpa temuan, `migrate:fresh --seed` lulus, YAML OpenAPI valid, build frontend lulus, lint tanpa peringatan baru. Belum diuji manual di browser.

### 19:01 10/12/2026 · v1.15.0 · KRS dua tahap: Mahasiswa, Dosen PA, Kaprodi (STRIDE T-01, E-01, E-02, I-01, I-02, R-02, D-01)
- Alur: Mahasiswa memilih kelas (draf), mengajukan, Dosen PA memutuskan, lalu Kaprodi prodi mahasiswa memutuskan. Status `draf`, `diajukan`, `disetujui_pa`, `disetujui`, `ditolak`; satu KRS per mahasiswa per periode (unik di database). Menolak wajib beralasan (maks 500 karakter) dan mengembalikan KRS ke Mahasiswa (diperbaiki lalu diajukan ulang; keputusan lama dihapus). Mahasiswa bisa menarik KRS hanya saat `diajukan`.
- Endpoint baru: `GET /krs/mine`, `PUT /krs/mine/classes`, `POST /krs/mine/submit`, `POST /krs/mine/withdraw` (izin `krs.own`, Mahasiswa); `GET /krs`, `GET /krs/{id}` (izin `krs.read`: Dosen, Staf Akademik, Staf Prodi, Admin); `POST /krs/{id}/decision` (izin `krs.decide`, Dosen). Filter daftar: `status`, `periodId`, `studyProgramId`, `needsAction`, `q`. Draf tidak pernah tampil di daftar.
- Aturan di server (urutan): jendela dan periode aktif (409 `krs_closed`, `no_active_period`), kelas milik prodi mahasiswa pada periode aktif dan maks 15 kelas (422 per kelas `classIds.N`), satu kelas per mata kuliah, batas SKS lewat satu fungsi `CreditLimit` (sementara 19 tetap, tidak pernah lebih dari 24; klien tidak bisa menaikkan), butuh Dosen PA aktif (409 `no_advisor`), kuota atomik (409 `quota_full`, seluruh pengajuan gagal tanpa kursi setengah). Kursi ditahan sejak `diajukan` dan dilepas saat ditarik atau ditolak. Baris KRS dikunci (`lockForUpdate`) selama perubahan.
- Hak memutuskan ditentukan relasi per request (bukan role saja): Dosen PA mahasiswa untuk tahap `diajukan`, Kaprodi prodi mahasiswa untuk tahap `disetujui_pa`; dosen lain dan KRS di luar cakupan 404, status tidak sesuai tahap 409 `invalid_status`. Pergantian Dosen PA di tengah alur memindahkan hak memutuskan. Audit: `krs.save`, `krs.submit`, `krs.withdraw`, `krs.pa_decision`, `krs.head_decision` (pelaku, status lama dan baru, alasan).
- Kelas: `courseCredits` ditambahkan pada respons kelas. Mahasiswa hanya melihat kelas prodinya (daftar disaring, detail prodi lain 404). Periode atau mata kuliah kelas tidak bisa diubah bila sudah dipilih di KRS (409 `class_in_use`).
- Migrasi baru `2026_12_10_240000_create_krs_tables`: tabel `krs`, `krs_items`, CHECK status, dan CHECK `class_offerings.filled <= quota`. Jalankan `php artisan migrate`. Seeder lokal menambah `dosen02` (Kaprodi TI) dan menjadikan `dosen01` Dosen PA `mahasiswa01` (hanya pada database baru), sehingga dua tahap bisa dicoba; periode contoh sudah membuka KRS 1 sampai 15 Desember 2026.
- Frontend: halaman KRS (Mahasiswa: pilih kelas, total SKS terhadap batas, simpan draf, ajukan, tarik, catatan keputusan) dan Akademik > Persetujuan KRS (Dosen: tinjau, setujui, tolak dengan catatan; Staf Akademik, Staf Prodi, Admin: pantau saja).
- Tes baru `KrsTest` (34 tes, grup `stride`): hak akses 6 role, KRS orang lain, jendela, kuota atomik dan pelepasan kursi, relasi Dosen PA dan Kaprodi, cakupan baca, audit, CHECK database. Tes lama `ProgramScopeTest` disesuaikan (Mahasiswa kini hanya melihat kelas prodinya).
- Asumsi yang perlu disetujui tim: dua tahap penuh (Dosen PA lalu Kaprodi); penolakan di tahap mana pun mengembalikan KRS ke Mahasiswa; batas 19 SKS tetap sampai ada nilai; tarik KRS hanya saat `diajukan`; Dosen tetap bisa membaca kelas semua prodi (dosen bisa mengajar lintas prodi).
- Belum: prasyarat dan bentrok jadwal (menunggu modul nilai dan jadwal), batas 19 atau 24 dari IPK, blokir tagihan, override Staf Akademik (tetap maks 24 SKS), pembatalan KRS yang sudah disetujui, mahasiswa nonaktif dengan KRS diajukan belum ditangani, kurikulum belum dihubungkan ke mahasiswa, uji beban k6 (D-01).
- Status: diuji di sandbox (PHP 8.4, PostgreSQL 16): `php artisan test` 299 lulus (2056 assertion), grup `stride` 268 lulus, Pint tanpa temuan, `migrate:fresh --seed` lulus, YAML OpenAPI valid, build frontend lulus, lint: 3 peringatan lama ditambah satu sejenis di `KrsPage` (`set-state-in-effect`, pola yang sama dengan `MasterPage`). Tes KRS diuji dengan menyisipkan tiga kesalahan ke controller (kursi tidak dilepas saat ditolak, cek relasi PA dilonggarkan, kuota tidak atomik) dan masing-masing digagalkan tes. Uji manual di browser berhasil oleh pengembang pada 10/12/2026 (alur KRS Mahasiswa, Dosen PA, dan Kaprodi).

### 17:20 10/12/2026 · v1.14.0 · Prodi pada mata kuliah dan kelas, kurikulum (STRIDE I-02 temuan 9, E-01, E-02, T-02, R-01)
- Pembatasan prodi (I-02): `courses.study_program_id` (kosong = mata kuliah umum, hanya dikelola Staf Akademik) dan `class_offerings.study_program_id` (wajib). Staf Prodi hanya menambah dan mengubah mata kuliah dan kelas prodinya sendiri: menambah untuk prodi lain atau mata kuliah umum 403, mengubah milik prodi lain 404 (sama seperti tidak ada), Staf Prodi tanpa prodi tidak bisa menulis. Aturan bersama ada di `App\Support\ProgramScope`.
- Aturan kelas: prodi kelas diambil dari Staf Prodi yang membuat, atau `studyProgramId` (Staf Akademik), lalu prodi mata kuliah, lalu prodi dosen; mata kuliah milik prodi lain tidak bisa dibuka sebagai kelas prodi ini (422), mata kuliah umum boleh; prodi kelas tidak bisa diubah setelah dibuat. Mata kuliah tidak bisa dipindah ke prodi lain bila sudah dipakai kelas atau kurikulum prodi lain. Respons mata kuliah dan kelas memuat `studyProgramId` dan `studyProgramCode`; `GET /courses?studyProgramId=` mengembalikan mata kuliah prodi itu ditambah yang umum; `GET /class-offerings?studyProgramId=`.
- Kurikulum (izin baru `curriculum.write`: Staf Akademik, Staf Prodi): `GET /curricula`, `GET /curricula/{id}` (semua role login; Staf Prodi, Dosen, dan Mahasiswa hanya melihat kurikulum prodi pada akunnya: daftar disaring di server, detail prodi lain 404, tanpa prodi tidak melihat apa pun; Staf Akademik, Admin, dan Pimpinan semua prodi), `POST /curricula`, `PATCH /curricula/{id}`, `PUT /curricula/{id}/courses` (mengganti seluruh susunan secara atomik). Status draf, aktif, arsip (arsip terkunci 409; aktif tidak kembali ke draf; kurikulum kosong tidak bisa diaktifkan). Satu prodi satu kurikulum per tahun. Isi hanya mata kuliah prodi itu atau umum, semester 1-14, jenis wajib atau pilihan; prasyarat yang ikut dalam kurikulum harus di semester lebih awal. Audit: `curriculum.create`, `curriculum.update`, `curriculum.courses.update`.
- Frontend: halaman Akademik > Kurikulum (daftar, filter prodi dan status, buat, ubah status, susun mata kuliah per semester; Admin hanya lihat; Staf Prodi tidak melihat filter prodi karena daftarnya sudah terbatas pada prodinya). Halaman Mata kuliah dan Kelas: kolom Prodi, field prodi untuk Staf Akademik, tombol ubah disembunyikan untuk data prodi lain, pilihan mata kuliah di form kelas Staf Prodi hanya prodinya dan yang umum.
- Migrasi baru `2026_12_10_230000_add_study_program_to_courses_and_create_curricula`: jalankan `php artisan migrate`. Kelas lama diisi prodi dosen pengampunya (bila kosong, prodi pertama menurut kode). Seeder lokal menambah mata kuliah umum (UM101) dan Kurikulum TI 2026 contoh (hanya pada database baru).
- `ProgramScope::limitToOwn` dan `hideUnlessReadable` dipakai untuk baca kurikulum. Tes baru `ProgramScopeTest` dan `CurriculumTest` (grup `stride`): hak akses 6 role, scope prodi tulis dan baca (403, 404, daftar disaring, Staf Prodi tanpa prodi), aturan prodi kelas, mata kuliah umum, pindah prodi, prasyarat dan semester, status dan arsip, audit.
- `bootstrap/app.php`: callback 403 juga menangkap `AccessDeniedHttpException` (Laravel mengubah `AuthorizationException` menjadi itu sebelum callback jalan), supaya penolakan prodi memakai envelope `forbidden`.
- Asumsi yang perlu disetujui tim: mata kuliah umum hanya dikelola Staf Akademik; kelas selalu punya satu prodi; kurikulum aktif boleh direvisi susunannya (tercatat di audit) sedangkan arsip terkunci.
- Belum: kurikulum belum dihubungkan ke mahasiswa atau angkatan (paket semester dan syarat lulus menunggu modul KRS dan KHS), Policy baca per prodi untuk mata kuliah dan kelas (baca tetap terbuka untuk semua role login karena dipakai sebagai referensi lintas prodi).
- Status: diuji (PHP 8.4, PostgreSQL 16). `php artisan migrate` dan `php artisan test` dijalankan pengembang di lokal (264 lulus, 1657 assertion, sebelum pembatasan baca Dosen dan Mahasiswa); sesudahnya dijalankan di sandbox: `php artisan test` 265 lulus (1681 assertion), grup `stride` 234 lulus, Pint (file repo) tanpa temuan. Backfill migration diuji pada data lama, `migrate:fresh --seed` dan rollback lulus, lint (3 peringatan lama) dan build frontend lulus. Uji manual di browser berhasil oleh pengembang pada 10/12/2026: halaman Kurikulum sebagai Staf Prodi dan Staf Akademik

### 07:40 10/12/2026 · v1.13.0 · Halaman Dosen PA dan Kaprodi (STRIDE I-02, I-03, E-01)
- Frontend: halaman Akademik > Dosen PA (Staf Akademik, Staf Prodi, Admin): daftar mahasiswa aktif beserta Dosen PA, cari nama atau NRP, filter "belum punya Dosen PA" dan program studi, tetapkan atau ganti Dosen PA, akhiri penugasan (Admin hanya melihat). Halaman Program studi: kolom Kaprodi dan tombol atur Kaprodi (Staf Akademik, Admin) dengan opsi "Tanpa Kaprodi" untuk melepas. Semua aturan (BR-16, prodi sama, scope) tetap diputuskan server; pesan 422 server ditampilkan di form.
- Backend: `GET /students` (izin `advisor.read`): mahasiswa aktif dengan `advisorAssignmentId`, `advisorId`, `advisorName`; Staf Prodi dibatasi ke prodinya (Staf Prodi tanpa prodi tidak melihat siapa pun); filter `q`, `studyProgramId`, `advisor=ada|tanpa`. Respons hanya 7 field tanpa email atau telepon. `GET /lecturers` menerima filter `studyProgramId` (output tetap id dan nama). Tanpa migrasi baru.
- Tes baru `StudentListTest` (13 tes, grup `stride`): hak akses 6 role, login wajib, scope prodi, Staf Prodi tanpa prodi, hanya mahasiswa aktif, filter dan pencarian, bentuk respons, filter dosen per prodi.
- Status: diuji oleh pengembang pada 10/12/2026: `php artisan test` 221 lulus (1400 assertion), grup `stride` 190 lulus (1090 assertion), Pint lulus (84 file). Uji manual di browser berhasil: Kaprodi TI ditetapkan, BR-16 ditolak dengan pesan di dialog (Kaprodi tidak bisa jadi Dosen PA), Dosen PA ditetapkan dan diakhiri. Dialog Kaprodi dan Dosen PA menampilkan petunjuk bila prodi belum punya dosen aktif.

### 07:00 10/12/2026 · v1.12.0 · Ruang, Kaprodi, Dosen PA, dan BR-16 (STRIDE I-02, E-01, E-02, R-01)
- Ruang: `GET /rooms`, `GET /rooms/{id}` (semua role), `POST/PATCH /rooms` (Staf Akademik, Admin). Kode unik, kapasitas 1-1000, status aktif/nonaktif, tidak ada hapus. Halaman Master data > Ruang di frontend.
- Kaprodi: `PUT /study-programs/{id}/head` (Staf Akademik, Admin). Dosen aktif dari prodi itu; kolom `head_id` tidak bisa diisi lewat POST/PATCH program studi. Respons program studi memuat `headId` dan `headName`.
- Dosen PA: `GET/POST /advisor-assignments`, `POST /advisor-assignments/{id}/end`. Satu mahasiswa satu Dosen PA aktif (juga indeks unik di database); mengganti dosen mengakhiri penugasan lama dan menyimpan riwayat. Staf Prodi hanya melihat dan menugaskan mahasiswa prodinya (I-02); mahasiswa prodi lain dijawab sama seperti tidak ada.
- BR-16 ditegakkan dua arah di server dengan kunci baris dosen dalam transaksi: Dosen PA tidak bisa jadi Kaprodi dan sebaliknya.
- `relations.isKaprodi` dan `relations.isDosenPa` dihitung server pada `GET /me`, login, refresh, dan `PATCH /me` (tidak di token, tidak di daftar akun).
- Pengelolaan akun: dosen yang Kaprodi atau masih Dosen PA tidak bisa dinonaktifkan, diganti role, atau dipindah prodi (422); mahasiswa yang dinonaktifkan atau diganti role kehilangan Dosen PA aktifnya.
- Izin baru: `study_program.head`, `room.write`, `advisor.read`, `advisor.manage` (lihat `docs/rbac.md`). Audit: `room.create`, `room.update`, `study_program.head_set`, `advisor.assign`, `advisor.end`.
- Migrasi baru `2026_12_10_220000_create_rooms_and_advisors`: jalankan `php artisan migrate`. Tes baru `RoomTest` dan `AcademicRelationTest` (grup `stride`). Seeder lokal menambah 3 ruang contoh (hanya pada database baru).
- Asumsi yang perlu disetujui tim: Dosen PA harus satu prodi dengan mahasiswa; Staf Prodi boleh menetapkan Dosen PA prodinya; hanya Staf Akademik dan Admin menetapkan Kaprodi.
- Belum: halaman frontend untuk menetapkan Kaprodi dan Dosen PA (API sudah ada), pemakaian relasi pada KRS dan nilai (modul belum ada), 2FA.
- Status: backend diuji oleh pengembang pada 10/12/2026: `php artisan test` 208 lulus (1362 assertion), grup `stride` 177 lulus (1052 assertion), Pint lulus (82 file). Satu temuan saat uji pertama (status ruang `null` pada respons buat) sudah diperbaiki. Halaman Ruang di frontend: lint dan build lulus, belum dicoba ke backend asli.

### 06:25 10/12/2026 · v1.11.1 · CI frontend
- Workflow `.github/workflows/frontend.yml`: `npm ci`, `npm run lint`, `npm run build` (Node 22, cache npm) pada setiap PR dan push ke `main` yang mengubah `frontend/`. Berdiri sendiri, tidak mengubah workflow backend.
- `docs/workflow.md` diperbarui. Lint lokal punya 3 peringatan lama (`only-export-components` di `AuthContext` dan `MasterPage`, `set-state-in-effect` di `MasterPage`); peringatan tidak menggagalkan job.
- Status: belum diuji di GitHub Actions (lint dan build sudah lulus di lokal).

### 06:10 10/12/2026 · v1.11.0 · Lupa dan reset password (STRIDE S-03, bagian reset)
- `POST /auth/forgot-password`: respons selalu sama (email terdaftar atau tidak), email hanya dikirim ke akun aktif. Token acak 64 karakter, hanya hash SHA-256 yang disimpan (`password_resets`), berlaku 30 menit, permintaan baru membatalkan tautan lama. Dibatasi 5 per menit per IP dan 3 per jam per email.
- `POST /auth/reset-password`: token, password minimal 8, `passwordConfirmation` harus sama. Token salah, kedaluwarsa, bekas, atau akun nonaktif dibalas 422 `token` dengan pesan sama. Berhasil: password diganti, token ditandai terpakai, semua sesi (access dan refresh) dicabut. Dibatasi 10 per menit per IP.
- Audit log: `auth.password_reset_requested`, `auth.password_reset_completed`, `auth.password_reset_failed` (tanpa token dan password).
- Frontend: halaman `/forgot-password` dan `/reset-password?token=...`, tautan "Lupa password?" di halaman masuk, notifikasi setelah berhasil.
- Migrasi baru `password_resets`: jalankan `php artisan migrate`. Mail lokal memakai `MAIL_MAILER=log` (tautan ada di `storage/logs/laravel.log`); `FRONTEND_URL` ditambahkan ke `.env.example`. Tes baru `PasswordResetTest` (grup `stride`).
- Belum: Google OAuth (sisa S-03), pengiriman email lewat SMTP sungguhan di staging, antrean email (pengiriman sinkron bisa membuat waktu respons berbeda antara email terdaftar dan tidak).
- Status: diuji oleh pengembang pada 10/12/2026: `php artisan test` 162 lulus (1049 assertion), grup `stride` 131 lulus (739 assertion), Pint lulus (73 file). Uji manual halaman lupa/reset password di browser belum dilakukan.

### 08:00 10/12/2026 · v1.10.0 · Refresh token, logout, dan pencabutan sesi (STRIDE S-02)
- `POST /auth/refresh`: access token baru dari refresh token di cookie httpOnly. Refresh token acak 64 karakter, hanya hash SHA-256 yang disimpan (`refresh_tokens`), dirotasi setiap dipakai, 7 hari, satu rantai sesi paling lama 30 hari.
- Memakai ulang refresh token lama mencabut seluruh rantai (refresh dan access token) dan dicatat `auth.refresh_reuse_detected`; permintaan ganda dalam 10 detik (dua tab) ditolak tanpa mencabut. Akun nonaktif tidak bisa refresh.
- `POST /auth/logout` (cukup cookie, access token boleh kedaluwarsa, selalu 200, cookie dihapus) dan `POST /auth/logout-all` (semua perangkat).
- Cookie: httpOnly, SameSite strict, path `/api/v1/auth`, Secure otomatis di luar local/testing. Header Origin di luar daftar CORS ditolak 403 pada refresh dan logout.
- Role berubah, akun dinonaktifkan, reset password oleh Admin, dan ganti password sendiri (sesi lain) kini mencabut refresh token terkait, bukan hanya access token. Login mengeluarkan cookie refresh; body tidak memuat refresh token.
- Konfigurasi `config/session_tokens.php`; `.env.example` diberi `REFRESH_COOKIE_*`. Lokal: buka `http://localhost:5173` dan arahkan API ke `http://localhost:8000` (SameSite strict tidak mengirim cookie antara `localhost` dan `127.0.0.1`).
- Migrasi baru `refresh_tokens`: jalankan `php artisan migrate`. Tes baru `SessionTest` (grup `stride`). `UserData` dipindah ke `App\Support\UserPayload`.
- Frontend: `AuthContext` memulihkan sesi lewat `POST /auth/refresh` saat halaman dibuka (reload tidak lagi meminta login ulang), memperbarui access token 60 detik sebelum habis, dan mengulang sekali request yang dibalas 401. Refresh dijalankan satu per satu (single-flight) agar StrictMode atau request bersamaan tidak terbaca sebagai pemakaian ulang. `VITE_API_BASE_URL` lokal: `http://localhost:8000/api/v1`.
- Belum: lupa/reset password.
- Status: backend diuji oleh pengembang pada 10/12/2026: `php artisan test` 146 lulus (932 assertion), grup `stride` 115 lulus (622 assertion), Pint lulus (68 file). Frontend: lint dan build lulus; dicoba pengembang ke backend asli: login berhasil dan sesi tetap ada setelah F5.

### 07:10 10/12/2026 · v1.9.1 · Halaman admin Akun pengguna di frontend
- Menu Administrasi > Akun pengguna (hanya Admin; role lain diarahkan ke beranda). Tabel akun dengan cari, filter role dan status, tambah, ubah, dan atur ulang password.
- Form memakai pola halaman master: username terkunci saat ubah, password hanya saat membuat, role dan status akun sendiri dikunci (server tetap yang memutuskan), kolom opsional yang dikosongkan dikirim `null`, program studi dipilih dari API.
- `MasterPage` diperluas: `listFilters`, `createOnly`, `lockOnEdit`, `lockForSelf`, `nullable`, `resetPassword`, `readRoles`; `Select` dan `RefSelect` menampilkan `hint`.
- Frontend: lint dan build lulus; halaman dicoba di browser sandbox terhadap server tiruan (muatan POST sesuai kontrak). Belum dicoba ke backend asli.
- Status: belum diuji ke backend asli.

### 06:30 10/12/2026 · v1.9.0 · Pengelolaan akun oleh Admin dan PATCH /me (STRIDE E-01, E-02, E-03, S-01)
- `GET/POST /users`, `GET/PATCH /users/{id}`, `PUT /users/{id}/password` (izin `user.manage`, hanya Admin). Daftar mendukung `q`, `role`, `status`, `studyProgramId`. Kontrak ditambahkan di `openapi.yaml`.
- Aturan: username huruf kecil dan tidak bisa diubah; email dan nomor identitas unik; program studi wajib untuk Staf Prodi, Dosen, Mahasiswa; password minimal 8 dan disimpan sebagai hash; tidak ada hapus akun (pakai `status: nonaktif`).
- Keamanan: role berubah atau akun dinonaktifkan atau password direset oleh Admin mencabut semua token akun itu; Admin tidak bisa mengubah role atau menonaktifkan akunnya sendiri; dosen yang masih mengampu kelas tidak bisa dipindah role; field asing (`id`, `googleEmail`, `photoUrl`, `remember_token`) diabaikan.
- `PATCH /me` (sesuai kontrak): hanya `phone`, `currentPassword`, `newPassword`. Ganti password wajib password lama benar, password baru harus beda, sesi lain dicabut, dibatasi 5 permintaan per menit. `role`, `status`, `username`, `studyProgramId`, `email` diabaikan.
- Audit log: `user.create`, `user.update` (nilai lama dan baru), `user.password_reset`, `auth.password_changed`, `auth.password_change_failed`, `profile.update`; password tidak pernah ikut tercatat.
- Tes baru: `UserManagementTest` (grup `stride`): hak 6 role atas 5 endpoint, filter dan pencarian aman, validasi, mass assignment (E-02), token dicabut, proteksi diri sendiri (E-03), reset password, audit tanpa password, `PATCH /me`, batas percobaan (S-01). `PATCH /me` didaftarkan sebagai route "cukup login" di `AuthorizationTest`.
- Belum: penetapan Kaprodi dan Dosen PA serta BR-16 (menunggu tabel relasi), 2FA, halaman admin akun di frontend.
- Status: diuji oleh pengembang pada 10/12/2026: `php artisan test` 128 lulus (801 assertion), grup `stride` 97 lulus (491 assertion), Pint lulus (61 file). Belum di-commit.

### 06:00 10/12/2026 · v1.8.1 · Form kelas di frontend, daftar dosen, kunci periode selesai
- Frontend: halaman Kelas ditawarkan bisa tambah dan ubah (pilih mata kuliah, periode, dosen; cari dosen; mata kuliah dan periode terkunci saat ubah), kolom nama mata kuliah, dosen, dan periode, filter periode (bawaan periode aktif). Komponen `RefSelect` untuk pilihan dari API.
- Backend: `GET /lecturers` (dosen aktif, hanya `id` dan `name`; izin `lecturer.read` untuk Staf Akademik, Staf Prodi, Admin). Respons kelas memuat `courseCode`, `courseName`, `periodLabel`, `lecturerName` (hanya baca).
- Kelas pada periode `selesai` terkunci: ubah dibalas 409 `period_closed`, buat atau pindah ke periode selesai ditolak 422.
- Aturan kunci jam kuliah untuk pertemuan dan presensi dicatat di `docs/domain.md` dan daftar uji `docs/stride.md` (dibangun bersama modul presensi).
- Tes baru: nama terbaca, kunci periode selesai (T-02), matriks `lecturer.read` (E-01), daftar dosen hanya id dan nama (I-03). Frontend: lint dan build lulus; form dicoba terhadap mock Prism di sandbox.
- Status: diuji oleh pengembang pada 10/12/2026: `php artisan test` 97 lulus (592 assertion), grup `stride` 66 lulus (282 assertion), Pint lulus (59 file). Form kelas diuji manual ke backend asli (`migrate:fresh --seed`): daftar, filter periode, tambah, dan ubah berjalan. Belum di-commit.

### 05:20 10/12/2026 · v1.8.0 · Backend master data (MST-01)
- Tabel dan model: `academic_periods`, `courses` (+ `course_prerequisites`), `class_offerings`; `study_programs` sudah ada. Indeks unik parsial: hanya satu periode `aktif`.
- Endpoint sesuai `openapi.yaml`: daftar (cari `q`, `perPage` maks 100), detail, tambah, ubah (PATCH) untuk program studi, periode akademik, mata kuliah, dan kelas. Respons lewat `ApiResponse`.
- Izin: baca `master.read` (semua role); tulis `study_program.write`, `period.write`, `course.write`, `class.write` (matriks di `config/permissions.php`, `docs/rbac.md`). `master.write` diganti izin per sumber daya.
- Aturan: kode unik; SKS 1 sampai 8; prasyarat tidak boleh diri sendiri atau melingkar; tahun akademik berurutan dan jendela buka sebelum tutup; satu dosen aktif per kelas; kuota 1 sampai 500 dan tidak di bawah jumlah terisi; `filled` tidak bisa diisi dari request.
- Semua tulis master tercatat di audit log dengan nilai lama dan baru. Pencarian memakai parameter terikat dan karakter `%` `_` dianggap biasa.
- `MasterDataSeeder` (data dummy) hanya jalan di lingkungan `local`.
- Tes baru: `MasterDataTest` (hak tulis tiap role x sumber daya, mass assignment E-02, validasi, siklus prasyarat, audit R-01, pencarian aman, 404).
- Status: diuji oleh pengembang pada 10/12/2026: `php artisan test` 87 lulus (556 assertion), grup `stride` 57 lulus (251 assertion), Pint lulus (58 file). Digabung ke PR yang sama dengan v1.8.1.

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
