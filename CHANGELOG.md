# Changelog SIA ITI T4

Format: `jam tanggal (WIB) · versi · judul`, diikuti ringkasan dan status. Terbaru di atas.
Versi mengikuti MAJOR.MINOR.PATCH: MINOR untuk fitur baru, PATCH untuk perbaikan.
Waktu entri yang sudah merge diambil dari riwayat git. Status "belum diuji" berarti belum dijalankan oleh tim di lokal atau CI.

## Belum dirilis

### 24/12/2026 · v1.110.0 · Pindah akun demo untuk data versi 2
- Daftar pindah akun memuat stafprodi02, prodiXX, kaprodi dan kaprodiXX, serta dosen06 sampai dosen08 dan dosensi.
- Perbaikan: kaprodi prodi lain tidak lagi menjadi Dosen PA (BR-16).
- Perbaikan: akun dosen07 sebelumnya tidak terbentuk karena tertimpa dosen08.

### 24/12/2026 · v1.109.0 · Data demo versi 2 untuk semua prodi
- Tiap prodi punya akun `prodiXX`, lima mahasiswa dengan Dosen PA, jadwal, KRS, nilai, presensi, SKKM, surat, dan tugas akhir. Sistem Informasi ditambahkan dengan 12 mata kuliah contoh.
- Teknik Informatika: akun dosen03 sampai dosen08, tugas kelas, forum, UTS/UAS, konsultasi, dan antrean layanan.
- Data Master: filter program studi juga di Ruang dan Akun pengguna.

### 24/12/2026 · v1.108.0 · Data demo versi 2 dan filter prodi
- Versi 2: dosen01 dan dosen02 Dosen PA (NIM ganjil dan genap), akun kaprodi, stafprodi02, mahasiswa01-20, jadwal, KRS, presensi, nilai, tagihan SPP, pengumuman.
- Data Master: filter program studi di Mata kuliah dan Penawaran kelas untuk Staf Akademik dan Admin.
- Nama asli staf dibaca dari `database/seeders/data/staf-demo.local.json` (tidak di-commit).

### 24/12/2026 · v1.107.0 · UI F1a: hitungan presensi sebelum disimpan
- Presensi pertemuan menampilkan jumlah per status, termasuk pilihan yang belum disimpan (desain A4).
- Berkas: `AttendanceMeetingPage.jsx`, `attendanceCount.js`, `attendanceCount.test.js`. Tanpa perubahan backend.

### 24/12/2026 · v1.106.0 · Data contoh versi 2 dari SK dosen pengampu

- `SkDosenSeeder` dan `data/sk-dosen.json`: pilih dengan `SEED_VERSION=2` (bawaan tetap versi 1).
- Nama dosen disamarkan di repo; nama asli hanya dari berkas lokal yang diabaikan git.

### 24/12/2026 · v1.105.0 · Temuan: presensi ke nilai, materi dan tugas, ujian per prodi, koreksi nilai, ruang

- Nilai kelas: tombol tambah komponen presensi dan isi nilainya dari persen hadir (dosen tetap menyimpan sendiri).
- Materi dan tugas: tampilan kartu baru dengan status tenggat.
- Jadwal ujian: filter dan kolom program studi (`GET /exam-sessions?programId=`).
- Koreksi dan buka kunci nilai: daftar kelas hanya yang nilainya terkunci (`GET /class-offerings?gradesLocked=1`).
- Pengatur ruang: tampilan 30 hari dan semua (`GET /rooms/{id}/day?days=30|all`).
- Pinjam dan pengajuan ruang: tanggal sebelum hari ini tidak bisa dipilih (server sudah menolak).

### 24/12/2026 · v1.104.0 · UI Q9: penyisiran akhir
- Endpoint, izin, dan aturan tidak berubah.
- `AppShell`: di layar sempit (maks. 720 px) menu tertutup sejak awal, tampil menimpa isi saat dibuka, dan menutup setelah dipilih.
- `KhsPage`, `CurriculumPage`, `KrsReviewPage`: filter dalam `Card`; `JadwalPage` memakai `Tabs`; `KrsPage` tombol aksi memakai `.row-actions`.
- `PrintPages`: gaya inline statis pindah ke kelas.

### 24/12/2026 · v1.103.0 · UI Q7: master data, audit log, laporan
- Tampilan saja; endpoint, izin, dan aturan tidak berubah (paket Q7 selesai).
- `MasterPage`: pencarian dan filter dalam `Card`; tombol aksi baris tersusun rapi.
- `AuditLogPage`: filter dalam `Card`, tombol memakai `Button`; gaya inline dihapus.
- `ReportPage`: ekspor di kepala halaman, filter dalam `Card`, total memakai `StatTile`; gaya inline dihapus.

### 24/12/2026 · v1.102.0 · UI Q6: surat dan pengumuman
- Tampilan saja; endpoint, izin, dan aturan tidak berubah (paket Q6 selesai). Templat cetak surat tidak diubah.
- `LettersPage`: form dan jenis surat dalam `Card`, filter dalam `Card`, rincian dialog memakai `.kv-grid`; gagal ekspor CSV kini tampil sebagai pesan kesalahan.
- `AnnouncementsPage`: tiap pengumuman dalam `Card`, skeleton dan `EmptyState`; gagal hapus tampil sebagai `Alert`, bukan dialog browser; gaya inline dihapus.

### 24/12/2026 · v1.101.0 · UI Q5c: evaluasi, status semester, registrasi, kegiatan pendukung, Dosen PA
- Tampilan saja; endpoint, izin, dan aturan tidak berubah (paket Q5 selesai).
- `EvaluationPage`, `StatusSemesterPage`, `SupportPages`: form dan bagian dalam `Card`, keadaan memuat dan kosong; gaya inline dihapus.
- `RegistrationPage`, `AdvisorPage`, `SupportPages`: filter dalam `Card`.
- `AdvisoryPage`: percakapan dalam `Card`; isian pesan dikosongkan saat berpindah mahasiswa.

### 24/12/2026 · v1.100.0 · UI Q5b: tugas akhir dan yudisium
- Tampilan saja; endpoint, izin, dan aturan tidak berubah.
- `FinalProjectPages`: bagian memakai `Card`, rincian memakai `.kv-grid`, filter dalam `Card`, keadaan memuat dan kosong; gaya inline dihapus.
- `GraduationPages`: daftar syarat memakai `.check-list`, filter dalam `Card`, keadaan memuat; gaya inline dihapus.

### 24/12/2026 · v1.99.0 · UI Q5a: SKKM dan biodata
- Tampilan saja; endpoint, izin, dan aturan tidak berubah.
- `ActivitiesPage`: ringkasan poin memakai `StatTile` dan `.progress`; filter dalam `Card`; rincian di dialog memakai `.kv-grid`; `SkpiPage` (cetak) tidak diubah.
- `SkkmKindsPage`, `SkkmRulesPage`: keterangan dalam `Card`; tombol aksi baris tersusun rapi.
- `SkkmReportPage`: filter dalam `Card`, ringkasan hasil filter memakai `StatTile`.
- `BiodataPage`: `Tabs`, `Card`, skeleton; gaya inline dihapus.

### 24/12/2026 · v1.98.0 · UI Q4b: keuangan sisi Staf Keuangan
- Tampilan saja; endpoint, izin, dan aturan tagihan tidak berubah (paket Q4 selesai).
- `BillingPage`: tab memakai `Tabs`; filter dalam `Card`; rincian tagihan memakai `StatTile` dan tab Rincian, Cicilan, Pembayaran; tab Tarif punya keadaan memuat dan kosong.
- `BillingProofsTab`: filter dan keterangan dalam `Card`; alasan penolakan memakai `Field`.
- `BillingSummary`: jarak keterangan periode dirapikan.

### 24/12/2026 · v1.97.0 · UI Q4a: tagihan mahasiswa dan status pembayaran
- Tampilan saja; endpoint, izin, dan aturan tagihan tidak berubah.
- `BillingMinePage`: tiap tagihan menampilkan `StatTile` (total, terbayar, sisa) dan `Tabs` (Rincian, Cicilan, Pembayaran, Bukti transfer); skeleton dan `EmptyState`; dialog transfer memakai `.kv-grid` dan `Field` dengan tombol di kaki dialog; gaya inline dihapus.
- `BillingInstallments`: judul bisa disembunyikan saat tampil di dalam tab.
- `BillingStatusPage`: pencarian dalam `Card`.

### 24/12/2026 · v1.96.0 · UI Q3b: ruang
- Tampilan saja; endpoint, izin, dan aturan tidak berubah (paket Q3 selesai).
- `RoomPlannerPage`: filter dan pilihan tanggal dalam `Card`; tombol "Lihat jadwal" menjadi tautan teks (sebelumnya teks di tombol ikon sempit).
- `RoomLoansPage`: filter dalam `Card`; tombol aksi baris tersusun rapi.
- `RoomRequestsPanel`: form pengajuan dalam `Card`; "Terapkan ke pertemuan" menjadi tombol sekunder; gaya inline dan satu impor tak terpakai dihapus (peringatan lint 25 menjadi 24).
- `RoomRequestOfferModal`: jam mulai dan selesai berdampingan.

### 24/12/2026 · v1.95.0 · UI Q3a: jadwal dan ujian
- Tampilan saja; endpoint, izin, dan aturan tidak berubah.
- `AcademicSchedulePage`: filter dalam `Card`, navigasi minggu memakai tombol sekunder, penanda bentrok ditumpuk rapi; subjudul tidak lagi menulis "Belum ada periode aktif" saat data masih dimuat.
- `ClassSchedulePage`: filter periode dalam `Card`; baris jadwal di dialog memakai grid, gaya inline dihapus.
- `ExamSchedulePage`, `ExamFullScheduleModal`: tombol "Jadwal lengkap" pindah ke kepala halaman, filter dalam `Card`, form dialog lebih rapi, gaya inline dihapus.
- Perbaikan dari v1.94.0: kotak centang di dalam filter ("Hanya yang menunggu keputusan saya" pada Koreksi nilai) tidak lagi melebar penuh.

### 24/12/2026 · v1.94.0 · UI Q2b: nilai dosen dan koreksi nilai
- Tampilan saja; endpoint, izin, dan aturan nilai tidak berubah (paket Q2 selesai).
- `GradeEntryPage`: `breadcrumb`, "Komponen penilaian" dan "Nilai peserta" dalam `Card`, skeleton dan `EmptyState`. "Simpan komponen" menjadi sekunder setelah komponen ada.
- `GradeLaterSections`: nilai tunda dan remedial dalam `Card`; form remedial memakai `Select`/`Input` berlabel; gaya inline dihapus.
- `GradeCorrectionPage`: filter dalam `Card`, detail koreksi memakai `.kv-grid`, isian alasan memakai `Field`; gaya inline dihapus.
- `GradeClassesPage`: filter periode dalam `Card`.

### 24/12/2026 · v1.93.0 · UI Q2a: presensi dosen dan kelas saya
- Tampilan saja; endpoint, izin, dan aturan tidak berubah.
- `AttendanceClassPage`: `breadcrumb`, tiga `StatTile` (pertemuan selesai, peserta, ditahan) dari rekap yang sudah ada, "Pertemuan" dan "Rekap kehadiran" menjadi `Tabs`, form ganti jadwal di `Modal` dengan tombol Batal; skeleton saat memuat. Tombol "Tambah pertemuan" menjadi sekunder.
- `AttendanceMeetingPage`: `breadcrumb`, daftar hadir dalam `Card`, status baca-saja memakai `Badge`, skeleton dan `EmptyState`.
- `AttendanceClassesPage`, `TeachingClassesPage`: filter periode dalam `Card`; gaya inline dihapus.
- `AttendanceScanPage`, `AttendanceQrPanel`: tampilan memuat.
- `ui.css`: tabel lebar kini bisa digulir mendatar di dalam `.table-card` (berlaku untuk semua tabel).

### 24/12/2026 · v1.92.0 · UI Q1b: detail pertemuan, log pengumpulan, pengajuan, berkas bukti
- Tampilan saja; endpoint, izin, dan aturan tidak berubah (paket Q1, selesai).
- `MeetingModal`: 20 gaya inline dan 1 hex cadangan dihapus; info pertemuan memakai `.kv-grid`, form ganti jadwal memakai `.form-cols` dengan `Input`/`Select`, komentar memakai kelas `.comment-list`; skeleton saat memuat; `EmptyState` bila belum ada komentar. Selagi form ganti jadwal terbuka, tombol "Kirim" komentar menjadi sekunder.
- `AssignmentLogPage`: `breadcrumb`, tiap riwayat dalam `Card`, skeleton, dan `EmptyState`.
- `SubmissionsPage`: pilihan jenis pengajuan dari dropdown menjadi `Tabs`.
- `EvidenceFile(s)`: keterangan batas berkas (PDF, JPG, PNG, maks. 5 MB) di dekat tombol unggah.
- Panduan: batas unggah diperbaiki menjadi 5 MB (sesuai backend).

### 24/12/2026 · v1.91.0 · UI Q1a: materi, tugas, komentar, dan forum kelas
- Tampilan saja; endpoint, izin, dan aturan tidak berubah (acuan: `docs/PANDUAN-LANJUTAN-UI-TANPA-FIGMA.md`, paket Q1).
- `ClassMaterialsPage` (halaman dosen dan mahasiswa): tiap materi atau tugas menjadi `Card` dengan kepala (lencana jenis dan judul); filter di dalam `Card`; "Kembali ke Kelas saya" diganti `breadcrumb` (Beranda / Kelas saya / Materi dan tugas); teks "Memuat..." menjadi skeleton; keadaan kosong (belum ada pertemuan, belum ada materi, tidak cocok filter, belum ada periode) memakai `EmptyState`. Kasus "belum ada pertemuan" dan "belum ada materi" tidak lagi tampil bersamaan.
- `ClassForumPage`: form topik baru dan tiap topik memakai `Card`; skeleton saat topik dimuat; `EmptyState` bila belum ada topik.
- `ClassComments` dan `AssignmentSubmissions`: gaya inline diganti kelas.
- Semua gaya inline di keempat berkas dihapus (kelas baru di `ui.css`: `.item-head`, `.pre-wrap`, `.stack`, `.stack-lg`, `.mt-8`, `.block`, `.check-line`, `.weight-input`). Lint 0 error (25 peringatan lama), build lulus.
- Belum dikerjakan di paket ini (Q1b): `MeetingModal`, `AssignmentLogPage`, `SubmissionsPage`, `EvidenceFile(s)`.

### 24/12/2026 · v1.90.1 · Perbaikan: editor jawaban tugas menjadi ganda setelah "Kirim ulang"
- Penyebab: `RichEditor` dan `<input type="file">` di `AssignmentSubmissions` memakai `key` yang sama (`submittedAt`) dalam satu induk. Saat `key` berganti setelah kirim ulang, React tidak membuang editor lama, sehingga editor bertambah satu tiap kali kirim ulang (input berkas tetap satu).
- Perbaikan: `key` dibuat berbeda per elemen (`editor-<waktu>` dan `file-<waktu>`). Diuji dengan reproduksi kecil: sebelum perbaikan tiga kali kirim ulang menghasilkan 4 editor, sesudahnya 1. Perilaku pengumpulan tugas tidak berubah. Lint 0 error (25 peringatan lama), build lulus.

### 24/12/2026 · v1.90.0 · UI Q0: kebersihan fondasi
- Tampilan saja; perilaku, endpoint, dan izin tidak berubah. Acuan: `docs/PANDUAN-LANJUTAN-UI-TANPA-FIGMA.md` (berkas baru: pola baku dan paket Q0 sampai Q9, memakai sistem desain yang sudah ada tanpa menunggu Figma).
- `DemoSwitcher`: 9 gaya inline dan 2 hex mentah diganti kelas (`.demo-*`, memakai ulang `.bell` dan `.bell-panel`) dan token.
- `LetterVerifyPage` (halaman publik verifikasi surat) memakai `AuthLayout`; teks "Memeriksa surat..." menjadi skeleton. Tiga hasil (Sah, Tidak sah, Dicabut) tetap sama.
- `Soon`: memakai `EmptyState` ("Halaman ini belum tersedia").
- `RichEditor`: gaya inline statis dipindah ke kelas `.rich-tool` dan `.rich-area`.
- `ui.css`: kelas lama yang tidak lagi dipakai dihapus (`.login-page`, `.login-card`, `.stat`).
- Sengaja tetap inline: warna dinamis per kelas di `CalendarView` (nilai datang dari data) dan ukuran dinamis di `Avatar` serta `Skeleton`. Lint 0 error (25 peringatan lama), build lulus.

### 21/12/2026 · v1.89.0 · UI P8: nilai dan KHS sesuai Figma
- Tampilan saja; endpoint `/grades/mine`, aturan nilai terkunci, nilai T, EDOM, dan impor CSV tidak berubah.
- `KhsPage` (Hasil Studi): `Tabs` KHS dan Transkrip menggantikan tombol bertab, ubin IPS, SKS semester, IPK, dan SKS lulus (KHS), ubin IPK, SKS lulus, mata kuliah, dan semester (transkrip), tabel dalam `Card`, skeleton saat memuat. Cetak dan Unduh CSV pindah ke kepala halaman.
- `GradeEntryPage`: gaya inline dipindah ke kelas (`.section-block`, `.grade-input`, `.toolbar-top`, `.block-label`). Tata letak entri nilai dosen tidak diubah.
- Tidak dibuat: ubin "IP semester" per periode berjalan, halaman nilai kelas untuk mahasiswa (komponen dan skala huruf), dan tata letak lembar nilai baru di Figma, karena datanya belum ada atau perilakunya berbeda.

### 21/12/2026 · v1.88.0 · UI P7: presensi sesuai Figma
- Tampilan saja; endpoint, aturan layak ujian 75% (dihitung server), dan QR presensi (ganti tiap 5 detik) tidak berubah.
- `AttendanceMinePage`: ubin total Hadir, Sakit, Izin, Alpa (jumlah semua kelas), peringatan bila ada mata kuliah di bawah batas layak ujian, tabel Rekap per mata kuliah dalam `Card`, kartu pertemuan per kelas, skeleton dan keadaan kosong.
- Gaya inline di `AttendanceClassPage`, `AttendanceMeetingPage`, dan `AttendanceQrPanel` dipindah ke kelas (`.section-block`, `.toolbar-top`, `.qr-panel`, `.break-all`, `.meeting-list`).
- Tidak dibuat: persentase kehadiran gabungan semester (rumus resmi hanya per kelas di server) dan tata letak halaman kelas bertab untuk dosen (rute presensi dosen tetap terpisah).

### 21/12/2026 · v1.87.0 · UI P6: jadwal dan kalender sesuai Figma
- Tampilan saja; data, endpoint, dan perilaku jadwal dan kalender tidak berubah.
- `JadwalPage`: warna kelas kini dari token `--kelas-*` (8 warna, latar penuh, teks putih), menggantikan palet hex mentah. Kelas yang sama tetap satu warna.
- `calendarShared`: warna jenis kegiatan (kegiatan, seminar, libur, cuti, ujian) dari token status dan `--kelas-*`, tanpa hex.
- `CalendarView` dan `KalenderPage`: gaya inline statis dipindah ke kelas (`.cal-count`, `.cal-chip.is-button`, `.section-title`). Yang tersisa hanya warna latar per chip yang memang dinamis.
- Tidak dibuat: pemilih periode dan daftar kelas di sidebar versi Figma (tidak ada di sistem).

### 21/12/2026 · v1.86.0 · UI P5b: kurikulum sesuai Figma
- Tampilan saja; endpoint, izin (Staf Akademik dan Staf Prodi mengelola, Admin membaca), dan status draf, aktif, arsip tidak berubah.
- `CurriculumPage`: filter status diganti `Tabs` (Semua, Draf, Aktif, Arsip; parameter server `status` sama), tabel dalam `Card`, keadaan kosong per status. Filter program studi tetap untuk role non-prodi.
- Tidak dibuat karena sistem berbeda: alur pengesahan oleh Kaprodi, riwayat versi, dan perubahan antar kurikulum di Figma, serta Monitoring Prodi (belum ada data dan endpoint). `AdvisorPage` dan `AdvisoryPage` belum punya desain Figma yang cocok, jadi tidak diubah.

### 21/12/2026 · v1.85.0 · UI P5a: persetujuan KRS sesuai Figma
- Tampilan saja; endpoint, izin, tahap persetujuan (Dosen PA lalu Staf Prodi), override, dan pembatalan tidak berubah. Kurikulum dan bimbingan menyusul di P5b.
- `KrsReviewPage`: filter status dan kotak centang "menunggu keputusan saya" diganti `Tabs` (parameter server sama: `status`, `needsAction`). Dosen dan Staf Prodi: Menunggu keputusan saya, Disetujui, Ditolak, Semua. Staf dan Admin: Semua dan per status. Tabel dalam `Card`, keadaan kosong per tab.
- Dialog tinjau: identitas dalam `kv-grid` (NIM, periode, Dosen PA, IPK, status) dan riwayat keputusan berurutan. Gaya inline dihapus.
- Tidak dibuat karena datanya belum ada di backend: hitung mundur masa KRS, aktivitas terbaru, progres per Dosen PA, tahap Kaprodi.

### 21/12/2026 · v1.84.0 · UI P4: KRS mahasiswa sesuai Figma
- Tampilan saja; endpoint, izin, dan aturan KRS tidak berubah. Tetap tanpa tombol tarik atau batal KRS, dan tanpa angka IPK karena `/krs/mine` belum mengirimnya.
- `KrsPage` (Kartu Rencana Studi): kartu Identitas (NIM, nama, prodi, angkatan, Dosen PA, masa KRS dibuka atau ditutup), kartu daftar kelas dengan keterangan jumlah mata kuliah dan SKS, catatan batas SKS dan total, tombol Lihat jadwal. Alert status, validasi, dan penolakan tetap.
- `KrsPickPage` (Pilih kelas): dua kolom. Kiri daftar kelas dengan pencarian kode atau nama dan filter semester, tombol Tambah, Hapus dari draft, atau Kuota penuh, alasan bentrok atau prasyarat tidak terpenuhi. Kanan kartu SKS terpakai dengan bilah progres dan Draft KRS. Simpan pilihan dan Batal pindah ke kepala halaman.
- Semua gaya inline di kedua halaman dihapus (kelas baru di `ui.css`: `.kv-grid`, `.card-foot`, `.pick-*`, `.progress`, `.draft-row`, `.header-actions`).

### 21/12/2026 · v1.83.0 · UI P3: profil dan notifikasi sesuai Figma
- Tampilan saja; endpoint, izin, dan aturan tidak berubah. Tanpa kartu akun Google dan tanpa label 2FA (belum ada di sistem).
- `ProfilePage`: dua kolom. Kartu **Identitas** (kolom baca-saja: nama, NIM/NIP, username, email, program studi, angkatan, Dosen PA, peran akademik), kartu **Kontak** (nomor telepon, bisa diubah sendiri), kartu **Akun** (foto profil dengan Unggah/Ganti/Hapus, dan Ganti kata sandi yang kini membuka dialog). Satu kolom di layar sempit.
- `NotificationPrefs` memakai `Card`. `NotificationsPage`: daftar dengan penanda belum dibaca, skeleton saat memuat, keadaan kosong. `NotificationBell`: panel dan lencana memakai kelas CSS.
- Semua gaya inline dan hex mentah di keempat berkas itu dihapus (kelas baru di `ui.css`: `.profile-grid`, `.account-row`, `.bell-*`, `.notif-*`, `input[readonly]`). Lint 0 error (25 peringatan lama), build lulus.

### 21/12/2026 · v1.82.0 · UI P2: beranda sesuai Figma
- Tampilan saja. Data tetap dari `GET /dashboard` (tidak ada endpoint atau angka baru); angka agregat staf di Figma (mahasiswa aktif, kehadiran rata-rata, dan lainnya) belum ada di backend dan sengaja tidak ditampilkan.
- `Home.jsx` dibangun ulang dari komponen `StatTile`, `Card`, `EmptyState`, `Skeleton`: ubin angka mahasiswa (KRS, IPK, tagihan, pesan Dosen PA), kartu "Perlu tindakan" (daftar antrean dengan jumlah dan tautan Buka), "Hari ini" (mahasiswa dan dosen), dan "Pengumuman", tata letak dua kolom yang menjadi satu kolom di layar sempit.
- Keadaan baru: skeleton saat data dimuat, keadaan kosong untuk antrean, jadwal hari ini, dan pengumuman. Role selain mahasiswa selalu melihat kartu antrean (kosong bila tidak ada tugas). Gaya inline di beranda dihapus.
- `StatTile` mendapat prop `text` untuk nilai berupa teks atau badge. Lint 0 error (25 peringatan lama), build lulus.

### 21/12/2026 · v1.81.0 · UI P1: halaman masuk dan halaman error sesuai Figma
- Tampilan saja, alur login tidak berubah (username dan password, lalu kode 6 digit via email). Tanpa 2FA autentikator dan tanpa login Google (belum ada di sistem).
- Komponen baru `AuthLayout` (panel merek navy di kiri, form di kanan; satu kolom di layar sempit) dipakai `Login`, `EmailCodeStep`, `ForgotPassword`, `ResetPassword`. Tautan dan tombol teks memakai kelas `.link-btn` (gaya inline dihapus). Tombol kembali di langkah kode menjadi "Masuk dengan akun lain".
- `Login`: bila dialihkan dari halaman yang butuh sesi, tampil info "Silakan masuk untuk melanjutkan.".
- `ErrorPage` baru: 403 (role tidak punya akses, menggantikan pengalihan diam-diam ke Beranda) dan 404 (alamat tidak ada, menggantikan pengalihan ke Beranda). Tombol kembali ke Beranda.
- Lint 0 error (25 peringatan lama), build lulus.

### 21/12/2026 · v1.80.0 · UI P0: kerangka dan komponen sesuai Figma
- Tampilan saja, perilaku dan menu tidak berubah. Acuan: sistem berjalan; Figma hanya untuk visual (`docs/styleguide.md`).
- `AppShell`: brand dua baris (SIA ITI dan Institut Teknologi Indonesia), `aria-expanded` pada tombol menu, gaya inline di tautan profil dipindah ke kelas `.who` dan `.who-text`; nama dan role disembunyikan di layar sempit.
- `ui.jsx`: komponen baru `Breadcrumb` (dan prop `breadcrumb` di `PageHeader`), `Skeleton`, `StatTile`, `Card`, `Tabs`, `EmptyState`.
- `ui.css`: kelas `.card`, `.stat-grid`, `.stat-tile`, `.breadcrumb`, `.empty-state`; angka `.stat` memakai Inter tabular; tab aktif memakai biru tua. Hex dan fallback warna mentah (`#1d4ed8`, `#e0ecff`, `#fff`) diganti token.
- Sengaja tidak dibuat: pemilih periode, Bantuan, dan footer versi di sidebar (tidak ada di sistem). Lint 0 error, build lulus.

### 20/12/2026 · v1.79.0 · Data demo lengkap untuk tiap akun
- `DatabaseSeeder` (lokal) kini menjalankan `DemoRamaiSeeder` dan `DemoKelasSeeder` otomatis sesudah `DemoSeeder`, sehingga `migrate:fresh --seed` langsung menghasilkan kelas berisi peserta (sebelumnya banyak kelas 0/30 karena dua seeder opsional itu belum dijalankan).
- `DemoAntreanSeeder` baru, aman diulang: aktivitas SKKM dengan berbagai status dan berkas bukti (antrean Staf PKA dan konfirmasi dosen), surat, cuti dan berhenti studi (antrean Dosen PA dan Dekan), konsultasi Dosen PA, forum kelas, jadwal UTS dan UAS yang selaras dengan pertemuan 8 dan 16, biodata (sebagian menunggu validasi), kegiatan pendukung, bukti transfer menunggu dan ditolak, dan notifikasi untuk akun staf dan dosen. Tabel per akun di `docs/demo-data.md`.
- Sengaja tidak dibuat: presensi (pertemuan baru mulai Januari 2027), nilai terkunci periode aktif, koreksi nilai, EDOM. Tes `DemoAntreanSeederTest` (7 tes). Tes PHP belum dijalankan di sandbox.

### 20/12/2026 · v1.78.1 · Nama kolom diabaikan pada impor CSV
- Pratinjau impor nilai menampilkan kolom yang diabaikan dengan huruf kecil (`catatan`); kini memakai tulisan asli di berkas (`Catatan`). Pencocokan nama komponen tetap tidak peka huruf besar-kecil. Tes `GradeCsvImportTest` (Unit) yang merah di v1.78.0 kini sesuai. Tes PHP belum dijalankan di sandbox.

### 20/12/2026 · v1.78.0 · Impor nilai mentah dari CSV
- Dosen pengampu mengisi nilai komponen dari CSV lewat tombol **Impor CSV** di halaman nilai (kelas belum dikunci). Format sama dengan unduhan rekap kelas (`NIM` lalu satu kolom per komponen); pemisah `;`, `,`, atau tab, desimal titik atau koma, UTF-8 atau Windows-1252 (CSV Excel biasa). `POST /class-offerings/{id}/grades/import` (multipart, `file` maks 1 MB dan 250 baris, `apply`), izin `grade.manage` yang sudah ada, 20 permintaan per menit.
- Dua langkah: **pratinjau** (`apply=false`) menghitung nilai baru, berubah, tidak berubah, kolom yang diabaikan, dan semua kesalahan per baris dan kolom tanpa menulis; **terapkan** atomik, satu kesalahan menggagalkan semua (422 `import_invalid`). Sel kosong dilewati (tidak menghapus nilai lama). NIM ganda atau bukan peserta (KRS belum disetujui) menjadi kesalahan. Audit `grade.import` (jumlah saja). Kelas terkunci 409, bukan pengampu 404. Nilai akhir tetap dihitung server saat kunci.
- Teknis: `Support/GradeCsvImport` (pembaca murni), `GradeImportController`. Tes: `GradeCsvImportTest` Unit (8) dan Feature (9). openapi diperbarui. Tes PHP belum dijalankan di sandbox; lint dan build frontend lulus.

### 20/12/2026 · v1.77.0 · Notifikasi saat kunci nilai dibuka
- Saat Staf Akademik membuka kunci nilai, setiap mahasiswa yang nilai akhirnya dihapus kini menerima notifikasi "ditinjau ulang" (lonceng, jenis nilai, tautan `/nilai`); sebelumnya nilai hilang dari KHS tanpa kabar. Saat dosen mengunci ulang, notifikasi "terbit" yang sudah ada terkirim lagi. Notifikasi nilai terbit, ditunda, dilengkapi, dan remedial sudah ada sebelumnya. Tes `GradeUnlockNotifyTest` (2 tes). Tes PHP belum dijalankan di sandbox.

### 20/12/2026 · v1.76.3 · Gaya kode tes tagihan
- Pint CI gagal pada `BillingInstallmentTest` dan `PaymentProofTest` (`fully_qualified_strict_types`, `ordered_imports`): tipe kembalian `hari()` ditulis `\Illuminate\Support\Carbon`. Kini diimpor lewat `use` dengan urutan yang benar. Tidak ada perubahan perilaku. Pint belum dijalankan di sandbox (PHP tidak ada).

### 20/12/2026 · v1.76.2 · Tes tagihan tidak bergantung jam
- `BillingInstallmentTest` dan `PaymentProofTest` memakai `now()` (UTC) untuk tanggal yang divalidasi server dengan zona akademik (WIB), sehingga 6 tes gagal antara pukul 00.00 dan 07.00 WIB (tanggal UTC masih kemarin). Tes kini memakai tanggal WIB (`config('academic.timezone')`). Kode aplikasi tidak berubah dan tidak terkait v1.76.0.

### 20/12/2026 · v1.76.1 · Perbaikan tes rekap SKKM
- Tes `SkkmReportTest` mencari akun demo `mahasiswa02` dan seterusnya yang tidak ada di seeder tes (hanya `mahasiswa01` dan `dosen01`), sehingga 8 tes gagal saat setUp. Kini tes membuat sendiri mahasiswa, dosen, dan penugasan Dosen PA yang dibutuhkan. Kode aplikasi tidak berubah.

### 20/12/2026 · v1.76.0 · Progres poin, rekap dan CSV Staf PKA, pengingat, poin bimbingan Dosen PA
- **Progres mahasiswa**: halaman SKKM menampilkan bilah progres (poin dari minimal, kurang berapa) dan jumlah pengajuan menunggu beserta perkiraan tambahan poin. `GET /activities/mine` menambah `remainingPoints`, `percent`, `pendingCount`, `pendingPoints` (perkiraan: dasar x tingkat, dibatasi sisa batas total jenis; bukan janji poin).
- **Rekap Staf PKA**: halaman **Rekap poin SKKM** (`/skkm/rekap`) dan `GET /skkm/summary`: mahasiswa aktif dengan poin disetujui, minimal menurut aturan angkatan dan prodi, kurang, pengajuan menunggu, dan status; filter angkatan, prodi, status, cari nama atau NIM; yang paling kurang di atas; ringkasan hasil filter (total, memenuhi, belum, menunggu). Unduh CSV `GET /skkm/summary/export` (UTF-8 BOM, titik koma, aman CSV injection), tercatat di audit log (`skkm.export`). Izin baru `skkm.report`: Staf PKA, Staf Akademik, Staf Prodi (hanya prodinya; tanpa prodi kosong). Isinya angka saja, tanpa isi kegiatan.
- **Poin bimbingan Dosen PA**: daftar dan detail `/advisory/students` memuat `skkm` (points, pending, minPoints, remaining, met), ditampilkan di halaman Konsultasi. Tanpa izin baru; hanya mahasiswa bimbingan aktif, selain itu 404. Dosen PA tidak melihat isi kegiatan.
- **Pengingat** (`skkm:remind`, harian 07:00, aman diulang): mahasiswa aktif angkatan yang sudah minimal 2 tahun berkuliah dan poinnya kurang, sekali per bulan; dosen terkait yang belum menanggapi lebih dari 3 hari, sekali per kegiatan; Staf PKA diberi jumlah pengajuan yang menunggu lebih dari 7 hari, sekali per pekan. Ambang di `config/skkm.php` (`SKKM_REMIND_AFTER_YEARS`, `SKKM_REMIND_LECTURER_DAYS`, `SKKM_REMIND_STAFF_DAYS`).
- Teknis: `SkkmProgress` menghitung poin banyak mahasiswa sekaligus; `SkkmRule::pick` memilih aturan dari kumpulan yang sudah dimuat (tanpa query per mahasiswa), `match` memakainya.
- Tes: `SkkmReportTest` (8 tes baru: urutan dan ringkasan rekap, filter status dan cari, CSV dan audit, hak akses dan lingkup Staf Prodi, progres dan perkiraan dibatasi jenis, poin bimbingan Dosen PA, pengingat mahasiswa, pengingat dosen dan Staf PKA). Lint dan build frontend lulus; tes PHP belum dijalankan di sandbox.
- Asumsi (perlu disetujui tim): pengingat mahasiswa untuk angkatan minimal 2 tahun, sebulan sekali; dosen 3 hari; Staf PKA 7 hari; rekap hanya mahasiswa berstatus aktif; Staf Akademik dan Staf Prodi boleh melihat dan mengunduh rekap (hanya angka); Dosen PA hanya melihat total poin.

### 19/12/2026 · v1.75.2 · Perbaikan nama tabel berkas bukti SKKM
- Perbaikan galat 500 `relation "activity_evidence" does not exist` saat membuka atau mengajukan SKKM. Penyebab: pluralizer Laravel menganggap "evidence" tak terhitung, sehingga model `ActivityEvidence` mencari tabel `activity_evidence`, sedangkan migrasi membuat `activity_evidences`. Model kini menetapkan `$table = 'activity_evidences'`. Tanpa migrasi baru dan tanpa perubahan data.
- Tes: `ActivityEvidenceTest` + 1 tes (nama tabel model sama dengan tabel hasil migrasi). 23 tes yang merah di log v1.75.1 disebabkan galat yang sama. Tes PHP belum dijalankan di sandbox.

### 19/12/2026 · v1.75.1 · Banyak berkas bukti per pengajuan SKKM
- Tiap pengajuan SKKM bisa memuat sampai **3 berkas bukti** (sertifikat, foto kegiatan, surat tugas; pdf, jpg, png, 5 MB, jenis dicek dari isi). Tabel baru `activity_evidences`; endpoint `POST /activities/{id}/evidences` (berkas ke-4 ditolak 422), `DELETE /activities/{id}/evidences/{evidenceId}`, `GET /activities/{id}/evidences/{evidenceId}/file`. Respons aktivitas kini memuat `files` (id, name, size, mime) menggantikan `file`. Endpoint lama `/activities/{id}/file` dihapus; kegiatan pendukung dan tugas akhir tidak berubah.
- Migrasi memindahkan berkas tunggal lama menjadi bukti pertama dan menghapus kolom `file_*` dari `student_activities`.
- **Minimal satu bukti** untuk disetujui: Staf PKA dan konfirmasi dosen (setuju) ditolak 409 `evidence_required` bila belum ada berkas. Menolak tidak butuh bukti. Pengajuan tetap langsung berstatus diajukan (tanpa status draf), jadi syaratnya dicek saat konfirmasi dan persetujuan.
- Pengajuan yang sudah disetujui terkunci; yang ditolak boleh ditambah atau dihapus berkasnya. Menghapus pengajuan menghapus semua berkasnya dari disk. Unduh: pemilik, Staf PKA, Staf Akademik, Staf Prodi (prodinya), dan Dosen terkait; selain itu 404.
- Tampilan mahasiswa, validasi Staf PKA, dan konfirmasi dosen memakai komponen baru `EvidenceFiles` (unduh per berkas, tambah, hapus).
- Tes: `ActivityEvidenceTest` (8 tes baru: batas 3 dan nama di disk, jenis berbahaya, hapus dan beri ruang, hapus pengajuan, terkunci, hak ubah, wajib bukti, pembaca); `EvidenceFileTest` kini khusus kegiatan pendukung; `StudentRecordsTest`, `RevokeApprovalTest`, `SkkmActivityTest` disesuaikan (bukti wajib, jalur unduh baru). Lint dan build frontend lulus; tes PHP belum dijalankan di sandbox.
- Asumsi (perlu disetujui tim): bukti wajib dicek saat konfirmasi dan persetujuan, bukan saat mengajukan.

### 19/12/2026 · v1.75.0 · Katalog poin SKKM, dosen terkait, dan validasi oleh Staf PKA
- **Katalog jenis kegiatan** (tabel `skkm_kinds`, halaman **Jenis kegiatan SKKM**, `/skkm/jenis`): 13 jenis awal (organisasi 10, kepanitiaan 5, lomba peserta 8, lomba juara 15, seminar 3 dengan batas total 15, narasumber 8, pengabdian 8, publikasi 20, penelitian 15, sertifikasi 10, magang 10, wirausaha 10, lainnya 3). Staf PKA menambah, mengubah, dan menonaktifkan jenis: poin dasar, dosen wajib, batas total, penanda * (wajib diikuti sekali). Alasan wajib dan masuk audit log (`skkm.kind_create`, `skkm.kind_update`). Jenis tidak dihapus supaya data lama terbaca. Izin memakai `skkm.rule.read` dan `skkm.rule.manage`.
- **Poin** = dasar jenis x pengali tingkat (kampus 1, regional 1,5, nasional 2, internasional 3), dibulatkan, lalu dibatasi total jenis bila ada. Disimpan tetap saat disetujui; perubahan katalog tidak menghitung ulang yang sudah disetujui. Poin lama tidak berubah; kategori lama `lomba` kini berarti peserta (juara memakai `lomba_juara`).
- **Dosen terkait**: mahasiswa menunjuk dosen (`GET /activities/lecturers`); wajib untuk jenis yang ditandai (bawaan: lomba, pengabdian, publikasi, penelitian). Dosen yang ditunjuk melihat `GET /activities/assigned`, lalu mengonfirmasi atau menolak (catatan wajib saat menolak) lewat `POST /activities/{id}/confirm`, halaman **Konfirmasi kegiatan SKKM** (`/aktivitas-dosen`). Dosen tidak memberi poin dan hanya melihat kegiatan yang menunjuk dirinya (selain itu 404). Staf PKA tidak bisa menyetujui jenis yang butuh dosen sebelum dikonfirmasi (409 `lecturer_pending`). Mengubah pengajuan mengembalikan status dosen ke menunggu. Pengajuan lama yang masih menunggu untuk jenis yang kini butuh dosen harus diubah mahasiswa (pilih dosen) atau ditolak.
- **Validasi pindah ke Staf PKA**: `activity.validate` (setujui, tolak, batalkan persetujuan) kini hanya Staf PKA. Staf Akademik dan Staf Prodi (prodinya) hanya membaca (`activity.read`); Staf PKA membaca semua prodi dan boleh mengunduh bukti aktivitas. Dosen terkait boleh mengunduh bukti kegiatan yang menunjuknya. Antrean beranda: Staf PKA (pengajuan menunggu), Dosen (menunggu konfirmasi); antrean aktivitas Staf Akademik dan Staf Prodi dihapus.
- **Aturan tambahan**: tanggal kegiatan tidak boleh sebelum tahun angkatan mahasiswa; pengajuan serupa (jenis dan tanggal sama, judul mirip setelah huruf besar, spasi, dan tanda baca diabaikan, kemiripan 85% atau lebih) ditolak 422 kecuali yang sudah ditolak.
- Tampilan mahasiswa: pilihan jenis memuat penanda * dan "(butuh dosen)", kolom dosen terkait beserta statusnya, dan ringkasan poin per jenis. `GET /activities/mine` menambah `kinds`, `levelMultipliers`, dan field dosen pada tiap item.
- Data demo: `mahasiswa09` dan `mahasiswa13` kini 40 poin (juara lomba nasional 30 + organisasi 10); aturan default 10 poin tetap.
- Belum ikut (v1.75.1): banyak berkas bukti per pengajuan (maksimal 3); sekarang masih satu berkas. Rekap, ekspor, dan pengingat di v1.76.0.
- Tes: `SkkmActivityTest` (8 tes baru: poin dan pembulatan, dosen wajib dan konfirmasi, penolakan dosen dan pengajuan ulang, batas total dan poin tetap, duplikat dan tanggal angkatan, katalog dan audit, hak akses katalog, akses bukti); `StudentRecordsTest` dan `RevokeApprovalTest` disesuaikan (jenis organisasi, 20 poin, keputusan oleh Staf PKA, Staf Akademik dan Staf Prodi 403). Lint dan build frontend lulus; tes PHP belum dijalankan di sandbox.
- Asumsi (perlu disetujui tim): angka poin dasar di atas adalah asumsi awal; pengali regional 1,5; dosen terkait hanya mengonfirmasi; batas total seminar 15.

### 19/12/2026 · v1.74.0 · Role Staf PKA dan aturan minimal poin SKKM per angkatan
- Role baru `staf_pka` (Pusat Kemahasiswaan dan Alumni), akun demo `stafpka`. Halaman **Aturan SKKM** (`/skkm/aturan`): Staf PKA menambah, mengubah, dan menghapus aturan minimal poin per angkatan dan atau prodi (kosong = semua); alasan wajib dan masuk audit log (`skkm.rule_create`, `skkm.rule_update`, `skkm.rule_delete`). Staf Akademik, Staf Prodi, dan Admin hanya membaca.
- Aturan yang dipakai untuk satu mahasiswa: angkatan dan prodi, lalu angkatan, lalu prodi, lalu default. Tanpa aturan yang cocok, cadangan `SKKM_DEFAULT_MIN_POINTS` (bawaan 80). Migrasi `skkm_rules` (satu aturan per cakupan, dijaga indeks unik).
- Syarat mengajukan proposal tugas akhir kini juga meminta poin SKKM (409 `skkm_not_enough`, "kurang N poin"; SKS dicek lebih dulu). Syarat yudisium memakai aturan yang sama (label "Poin SKKM minimal N"), menggantikan `min_points = 10`. `GET /final-project/mine` menambah `minPoints` dan `points`; `GET /activities/mine` dan SKPI memuat `minPoints` sesuai aturan mahasiswa.
- Kategori Organisasi dan Publikasi ilmiah bertanda `required` di `config/activities.php`: mahasiswa melihat pemberitahuan "* wajib diikuti minimal sekali" beserta status sudah atau belum (`requiredCategories`). Hanya pemberitahuan, tidak memblokir apa pun.
- Validasi aktivitas masih di Staf Akademik dan Staf Prodi (pindah ke Staf PKA direncanakan v1.75.0). Data aktivitas dan poin lama tidak berubah.
- Data demo: `DemoGraduationSeeder` membuat aturan default 10 poin dan angkatan 2026 minimal 20. `phpunit.xml` memakai `SKKM_DEFAULT_MIN_POINTS=0` agar tes lama tidak terpengaruh.
- Tes: `SkkmRuleTest` (8 tes: kelola dan audit, hak akses, aturan paling spesifik, syarat TA per angkatan, yudisium dan aktivitas, kategori wajib, cadangan konfigurasi); `DemoSwitchTest` 25 menjadi 26 akun. Tes PHP belum dijalankan di sandbox; lint dan build frontend lulus.
- Asumsi (perlu disetujui tim): satu angka minimal untuk syarat tugas akhir dan yudisium; default 80 poin; kategori wajib hanya Organisasi dan Publikasi ilmiah; perubahan aturan berlaku langsung bagi semua mahasiswa pada cakupannya.

### 19/12/2026 · v1.73.11 · Pertemuan tidak lagi bentrok dengan pengajuan ruangnya sendiri
- Pengecekan bentrok (`ScheduleConflict`) kini mengabaikan pengajuan ruang disetujui yang tertaut ke pertemuan yang sedang dipindah. Sebelumnya, pertemuan yang sudah dipindah lewat pengajuan Staf Akademik atau Staf Prodi ditolak saat diedit lagi ("Ruang ... bentrok dengan kegiatan ... pertemuan 1"), dan pemindahan otomatis saat persetujuan gagal karena menabrak pengajuannya sendiri.
- Pengajuan dosen pengampu sendiri sudah dikecualikan sejak v1.73.x; kini berlaku untuk pengaju mana pun selama tertaut ke pertemuan itu. Bentrok dengan kegiatan lain tetap ditolak.
- Tes: `MeetingPlanTest` +1 (edit ulang pertemuan hasil pengajuan). Tes PHP belum dijalankan di sandbox.

### 19/12/2026 · v1.73.10 · Hari libur tidak lagi memblokir pindah pertemuan
- Pindah pertemuan ke tanggal libur atau cuti bersama (`PATCH /class-meetings/{id}`) tidak lagi ditolak. Respons memuat `holiday` (nama libur atau `null`) dan frontend menampilkan catatan "tanggal itu libur". Pesan merah "Tanggal itu libur, tidak ada perkuliahan" yang muncul sebelum popup Ajukan ruang kini tidak ada.
- Pengajuan ruang kegiatan (semua role) memang tidak memeriksa libur; kini ada tes yang memastikannya, termasuk pengajuan dosen yang tertaut ke pertemuan: disetujui di hari libur, pertemuan ikut pindah otomatis.
- Tidak berubah: perkuliahan yang belum dipindah tetap melewati hari libur tanpa menghabiskan nomor pertemuan, dan pengingat tidak dikirim untuk jadwal mingguan yang jatuh di hari libur.
- Tes: `MeetingPlanTest` (tes pindah ke libur diganti: boleh dengan `holiday`; +1 pengajuan di hari libur), `RoomRequestTest` +1 (mahasiswa mengajukan di hari libur). Lint dan build frontend lulus; tes PHP belum dijalankan.

### 19/12/2026 · v1.73.9 · Pengajuan ruang yang disetujui langsung memindah pertemuan
- Saat Staf Prodi pemilik (atau Staf Akademik untuk ruang umum) menyetujui pengajuan yang tertaut ke pertemuan, pertemuan **langsung dipindah** ke ruang, tanggal, dan jam pengajuan atas nama pengaju, lewat aturan ganti jadwal yang sama (bentrok, kapasitas, notifikasi mahasiswa tetap berlaku). Respons `decision` memuat `applied: true`, dan notifikasi ke pengaju menyebut pertemuan sudah dipindah.
- Bila pemindahan otomatis gagal (mis. dosen bentrok di jam itu), persetujuan tetap tersimpan, alasannya disebut di notifikasi, dan tombol **Terapkan ke pertemuan** tetap tersedia sebagai cadangan.
- Teks popup Ajukan ruang dan pesan keputusan di halaman Peminjaman ruang disesuaikan.
- Tes: `MeetingPlanTest` +1 (dosen bentrok: tidak otomatis, tombol tetap ada); 2 tes pengajuan (dosen dan Staf Akademik) kini menegaskan pertemuan pindah otomatis. Lint dan build frontend lulus; tes PHP belum dijalankan.

### 19/12/2026 · v1.73.8 · Staf Akademik dan Staf Prodi bisa mengajukan ruang prodi lain dan menerapkannya
- **Pengajuan oleh staf:** izin `room.request.create` kini juga untuk Staf Akademik dan Staf Prodi. Popup Ajukan ruang muncul di form ganti ruang (Kalender dan presensi kelas) untuk dosen, Staf Akademik, dan Staf Prodi saat memilih ruang prodi lain. `meetingId` diterima untuk kelas yang diampu (dosen), kelas prodinya (Staf Prodi), atau semua kelas (Staf Akademik).
- **Terapkan ke pertemuan:** pengajuan staf yang disetujui tertaut ke pertemuan, sehingga ganti ruang di tanggal dan jam itu diizinkan (`RoomRequest::grants` kini juga menghitung pengajuan tertaut ke pertemuan kelas) dan tombol Terapkan ke pertemuan memindahkannya.
- **Halaman Pengajuan** (`/pengajuan`) kini ada di menu Staf Akademik dan Staf Prodi (jenis Ruang). `GET /room-requests?mine=1` hanya memuat pengajuan sendiri; tanpa `mine`, staf melihat pengajuan untuk ruang yang ia putuskan ditambah pengajuannya sendiri, dan status terbaru langsung tampil.
- **Aturan:** pengaju tidak bisa memutuskan pengajuannya sendiri (404), dan staf tidak bisa mengajukan ruang yang bisa ia atur langsung (ruang umum bagi Staf Akademik, ruang prodinya bagi Staf Prodi): 422.
- Tes: `MeetingPlanTest` +1 (Staf Akademik mengajukan ruang SI, disetujui Staf Prodi SI, diterapkan; tidak bisa memutuskan sendiri; ruang umum ditolak). Lint dan build frontend lulus; tes PHP belum dijalankan.

### 19/12/2026 · v1.73.7 · Ruang dan lab prodi lain tampil di pilihan ganti ruang, wajib pengajuan
- `GET /rooms?classId=` kini memuat semua ruang aktif yang muat kuota kelas, termasuk ruang dan lab milik prodi lain. Ruang prodi lain bertanda `needsRequest: true` (dan `requestReason`) kecuali ada pinjaman disetujui untuk kelas itu; ruang umum dan ruang prodi kelas tetap bebas pengajuan.
- Memilih ruang prodi lain tetap ditolak saat disimpan kecuali ada pengajuan atau pinjaman yang disetujui, hanya untuk tanggal dan jam yang diajukan. Opsi diberi label "perlu diajukan" di form ganti ruang.
- Popup Ajukan ruang kini hanya muncul untuk peran yang boleh mengajukan (dosen, mahasiswa). Staf Akademik dan Staf Prodi melihat pesan penolakan yang mengarahkan ke Staf Prodi pemilik (pinjaman di halaman Peminjaman ruang).
- Tes: `MeetingPlanTest` (daftar ruang per kelas kini memuat ruang prodi lain dengan tanda perlu diajukan). Lint dan build frontend lulus; tes PHP belum dijalankan.

### 19/12/2026 · v1.73.6 · Jenis ruang tidak memblokir jadwal mingguan dan pindah otomatis pinjaman
- Pengecekan jenis ruang (teori/lab) dihapus dari penyusunan jadwal mingguan kelas (`PUT /class-offerings/{id}/schedules`) dan dari pemindahan pertemuan otomatis saat pinjaman ruang disetujui, sejalan dengan v1.73.5. Yang tetap: ruang aktif, kapasitas, pemilik ruang, dan bentrok.
- Memperbaiki `RoomTypeTest` yang masih menuntut penolakan jenis ruang (tes pindah ruang pertemuan rusak sejak v1.73.5): kini menguji bahwa ruang berjenis berbeda boleh dipakai.
- Tes: `RoomTypeTest` (jadwal kelas dan pindah ruang pertemuan boleh di ruang jenis berbeda). Tes PHP belum dijalankan.

### 19/12/2026 · v1.73.5 · Jenis ruang (teori/lab) tidak lagi memblokir ganti ruang
- Pemblokiran karena jenis ruang tidak cocok (mis. lab untuk mata kuliah teori) dihapus: ruang lab bisa langsung dipilih tanpa pengajuan, baik di `PATCH /class-meetings/{id}` maupun `GET /rooms?classId=` (`needsRequest` kini hanya benar bila ruang milik prodi lain).
- Yang tetap berlaku: bentrok tanggal dan jam (kelas, ujian, kegiatan; pesan menyebut siapa dan jamnya), kapasitas, ruang aktif, dan pemilik ruang. Ruang prodi lain tetap butuh pengajuan yang disetujui, hanya untuk tanggal dan jam yang diajukan.
- Tes: `MeetingPlanTest` (tes lab diganti: lab langsung bisa dipakai; tes pengajuan dan tombol terapkan kini memakai ruang prodi lain dan disetujui Staf Prodi pemilik). Tes PHP belum dijalankan.

### 19/12/2026 · v1.73.4 · Ruang yang perlu pengajuan diblokir lagi, tombol terapkan memindah hari
- **Membatalkan v1.73.3:** ruang yang jenisnya tidak cocok (mis. lab untuk mata kuliah teori) kembali wajib pengajuan yang disetujui; popup Ajukan ruang, label "perlu diajukan", `needsRequest`, dan tombol Terapkan ke pertemuan kembali.
- **Izin hanya untuk periode pengajuan:** pengajuan disetujui membuka ruang itu hanya pada tanggal dan jam yang diajukan. Ganti hari ke ruang yang sama di tanggal atau jam lain tetap ditolak dan butuh pengajuan baru.
- **Terapkan ke pertemuan memindah hari:** `POST /room-requests/{id}/apply` kini memindah pertemuan ke **tanggal, jam, dan ruang pengajuan** (sebelumnya memakai tanggal pertemuan saat ini sehingga ditolak bila hari diganti). `applied` berarti pertemuan sudah berada di ruang, tanggal, dan jam itu; 409 bila sudah diterapkan atau waktunya sudah lewat.
- **Pengajuan lama tertaut:** migrasi mengisi `room_requests.meeting_id` untuk pengajuan popup sebelum v1.73.2 (judul "Kuliah {kode} kelas {nama} pertemuan {n}", kelas dan dosen cocok), sehingga tombol Terapkan juga muncul di pengajuan pertemuan 1 yang dibuat lebih dulu.
- Tes: `MeetingPlanTest` (tes tombol terapkan diperluas: pertemuan ikut pindah hari, hari lain di ruang sama tetap 422). Lint dan build frontend lulus; tes PHP belum dijalankan.

### 19/12/2026 · v1.73.2 · Terapkan pengajuan ruang ke pertemuan dengan satu tombol
- Pengajuan ruang yang dibuat dari form ganti ruang kini tertaut ke pertemuannya (`room_requests.meeting_id`, `POST /room-requests` menerima `meetingId`, hanya pertemuan kelas yang diampu pengaju, selain itu 422). Migrasi: kolom `meeting_id`.
- `POST /room-requests/{id}/apply`: dosen pengaju menerapkan pengajuan yang disetujui ke pertemuan tertaut. Ruang diganti lewat aturan ganti jadwal yang sama (bentrok, kapasitas, notifikasi mahasiswa); 409 bila belum disetujui, tanpa pertemuan, atau sudah diterapkan; pengaju lain 404. Respons dan daftar memuat `meetingLabel`, `applied`, `canApply`.
- Halaman **Pengajuan** (tab Ruang) menampilkan kolom Pertemuan, lencana "Sudah diterapkan", dan tombol **Terapkan ke pertemuan**; daftar dimuat ulang saat tab dibuka lagi supaya status persetujuan terbaru tampil. Notifikasi persetujuan menyebut tombol itu.
- Tes: `MeetingPlanTest` +1 (ajukan dari pertemuan, disetujui, diterapkan satu tombol, tidak bisa dua kali). Lint dan build frontend lulus; tes PHP belum dijalankan.

### 19/12/2026 · v1.73.1 · Ajukan ruang langsung saat ganti ruang tidak cocok
- Saat dosen memilih ruang yang jenisnya tidak cocok (mis. lab untuk mata kuliah teori, termasuk di prodi yang sama) atau pemiliknya tidak cocok, pesan penolakan kini menyarankan pengajuan dan muncul **popup Ajukan ruang** di form ganti ruang (detail pertemuan di Kalender dan halaman presensi kelas), terisi tanggal dan jam pertemuan, langsung mengirim `POST /room-requests` tanpa pindah halaman.
- Pengajuan ruang yang **disetujui** untuk dosen pengampu pada tanggal dan jam itu membuka ketidakcocokan jenis atau pemilik untuk pertemuan tersebut (`RoomRequest::grants`); tanggal atau jam lain tetap ditolak. Kegiatan milik dosen kelas itu sendiri tidak dihitung sebagai bentrok ruang bagi pertemuannya.
- `GET /rooms?classId=` memuat `needsRequest` dan `requestReason` per ruang; opsi ruang di form diberi label "lab" dan "perlu diajukan".
- Tes: `MeetingPlanTest` +1 (lab untuk matkul teori: ditolak, diajukan, disetujui, lalu bisa dipakai hanya pada jam itu). Lint dan build frontend lulus; tes PHP belum dijalankan.

### 19/12/2026 · v1.73.0 · Dosen ganti ruang pertemuan, detail bentrok, dan peminjaman ruang oleh mahasiswa dan dosen
- **Daftar ruang per kelas:** `GET /rooms?classId=` hanya memuat ruang yang bisa dipakai kelas itu: aktif, kapasitas muat kuota, dan ruang umum, ruang prodi kelas, atau ruang prodi lain yang pinjamannya disetujui. Jenis ruang (teori/lab) tidak menyaring daftar (ruang lab prodi tetap tampil, label memuat kodenya); ketidakcocokan jenis ditolak saat disimpan. Dosen hanya untuk kelas yang ia ampu (404 bila bukan), Staf Prodi prodinya, Staf Akademik semua, role lain 403.
- **Detail bentrok:** pesan 422 pada `PATCH /class-meetings/{id}` dan pembukaan pertemuan menyebut siapa yang bentrok, jenisnya (pertemuan N, jadwal mingguan, UTS/UAS, kegiatan), tanggal, dan periode jam, misalnya "Ruang T-X bentrok dengan IF101 kelas A (pertemuan 3) pada 15/12/2026 08:00-10:00.". Ruang dan dosen dilaporkan sekaligus (`roomId` dan `startTime`). Sesi ujian kelas lain dan kegiatan disetujui kini ikut dihitung sebagai bentrok ruang. Logika di `ScheduleConflict`.
- **Pengajuan ruang kegiatan (mahasiswa dan dosen):** tabel `room_requests`, `GET/POST /room-requests`, `POST /room-requests/{id}/cancel`, `POST /room-requests/{id}/decision`. Semua ruang aktif bisa diajukan (nama kegiatan, tanggal, jam, peserta opsional, keperluan). Yang memutuskan hanya staf pemilik ruang: Staf Prodi prodi pemilik, atau Staf Akademik untuk ruang umum (selain itu 404); `tolak` dan `cabut` wajib catatan. Bentrok dengan kelas, ujian, atau kegiatan lain ditolak dengan pesan yang menyebut siapa dan jamnya, dan diperiksa ulang saat disetujui. Pengaju bisa membatalkan pengajuannya (diajukan, atau disetujui dan belum lewat). Notifikasi jenis `ruang` ke pemutus dan pengaju. Izin baru `room.request.read` (mahasiswa, dosen, staf akademik, staf prodi), `room.request.create` (mahasiswa, dosen), `room.request.decide` (staf akademik, staf prodi).
- **Jadwal ruang:** kegiatan disetujui tampil di Pengatur ruang sebagai `kind: kegiatan` (nama kegiatan di `courseName`, pengaju di `lecturerName`) dan menjadi bentrok saat kelas dipindah ke ruang itu.
- **Frontend:** halaman **Pengajuan surat** mahasiswa menjadi **Pengajuan** (`/pengajuan`, `/surat` dialihkan) dengan jenis Surat dan Ruang; dosen mendapat menu Pengajuan (hanya Ruang). Staf melihat dan memutuskan pengajuan kegiatan di bagian bawah halaman Peminjaman ruang. Tombol **Ganti hari / ruang** di detail pertemuan Kalender kini punya pilihan ruang; form ganti jadwal di presensi kelas memakai daftar ruang per kelas; keduanya menampilkan seluruh pesan bentrok.
- Asumsi (perlu disetujui tim): pengajuan kegiatan tidak memblokir jadwal kelas yang sudah ada, ia ditolak bila bentrok; kegiatan disetujui yang bentrok dengan kelas yang dibuat kemudian ditolak di sisi kelas (pesan menyebut kegiatan). Peminjaman antar kelas (v1.71) tidak berubah.
- Tes: `MeetingPlanTest` +3 tes (daftar ruang per kelas, ganti ruang saja, bentrok menyebut kelas dan jam) dan 1 tes lama menyesuaikan pesan baru; `RoomRequestTest` baru 3 tes (ajuan dan keputusan staf pemilik, validasi dan bentrok, tampil di jadwal ruang). Lint dan build frontend lulus; tes PHP baru dijalankan sebagian (Pint lulus untuk bagian pertama).

### 18/12/2026 · v1.72.0 · Jadwal ruang mengikuti pinjaman dan tampilan 7 hari
- **Jadwal ikut diperbarui:** saat Staf Prodi pemilik menyetujui pinjaman, pertemuan kelas yang belum dimulai, belum lewat, dan tanggalnya tercakup otomatis dipindah ke ruang pinjaman, sehingga langsung tampil di jadwal ruang itu. Dilewati bila ruang sudah dipakai pertemuan, ujian, atau jadwal mingguan kelas lain pada jam itu, kapasitas kurang dari kuota, atau jenis ruang tidak cocok. Mahasiswa dan dosen mendapat notifikasi jadwal berubah seperti pindah ruang biasa.
- **Pencabutan mengembalikan:** pinjaman dicabut mengembalikan pertemuan yang dipindah otomatis ke ruang asalnya (bila masih kosong; jika tidak, tetap dan dihitung `stuck` agar diatur manual). Respons `decision` memuat `data.scheduleUpdate` (`moved`, `skipped`, atau `reverted`, `stuck`) dan pesan ringkasnya tampil di halaman Peminjaman ruang. Migrasi: kolom `room_loans.applied`.
- **Jadwal per ruang lengkap:** sebelumnya hanya pertemuan dan ujian yang sudah tercatat. Kini juga memuat (1) **jadwal mingguan** kelas di ruang itu pada periode aktif (kelas tanpa pertemuan terjadwal; kemunculan dilewati bila pertemuannya sudah ada, dibatalkan, atau dipindah dari tanggal itu), dan (2) **pinjaman disetujui yang bertanggal**: tampil di ruang pinjaman pada tanggal tercakup dengan jam dari jadwal mingguan kelas hari itu (tanpa jadwal mingguan tampil "jam belum ditentukan"), dan kemunculan jadwal mingguan di ruang asal disembunyikan pada tanggal itu. Entri punya `kind`: `kuliah`, `mingguan`, `ujian`, `pinjaman`; `startTime` dan `endTime` bisa null. Pinjaman semua tanggal hanya izin dan tidak ditampilkan. Belum ada fitur peminjaman ruang oleh mahasiswa atau kegiatan lain di aplikasi; sumber baru cukup ditambahkan sebagai `kind` baru di `RoomController::day`. Pinjaman belum memblokir jadwal lain di ruang itu (hanya tampilan).
- **Pengatur ruang:** pilihan **Tampilan** Satu hari atau **7 hari ke depan** pada jadwal satu ruang, berpaginasi 15 baris per halaman, dengan kolom Tanggal. API: `GET /rooms/{id}/day` menerima `days` (1-7), `page`, `perPage`; tiap entri memuat `date`. Bawaan tetap satu hari tanpa paginasi.
- Asumsi (perlu disetujui tim): pinjaman semua tanggal hanya memindah pertemuan yang sudah ada (jadwal mingguan tetap di ruang asal, jadi pertemuan yang dibuat kemudian tidak ikut pindah); pertemuan yang dipindah manual ke ruang pinjaman tidak dikembalikan otomatis saat dicabut; jadwal 7 hari hanya memuat pertemuan dan ujian yang sudah terjadwal per tanggal.
- Tes: `RoomLoanTest` 10 tes (tambah: persetujuan memindah dan pencabutan mengembalikan, jadwal ruang 7 hari berpaginasi, jadwal ruang memuat jadwal mingguan dan pinjaman). Lint dan build frontend lulus; Pint dan tes PHP belum dijalankan.

### 18/12/2026 · v1.71.1 · Pinjaman ruang per tanggal dan perbaikan form
- **Cakupan pinjaman per tanggal (menggantikan nomor pertemuan):** `POST /room-loans` menerima `dateFrom` (satu tanggal), `dateFrom` + `dateTo` (rentang, opsional), atau `dates` (tanggal tertentu yang tidak berurutan, maksimal 31, contoh tanggal 5 dan 10). Tanpa semuanya = semua tanggal, jadwal mingguan, dan ujian. `dates` tidak boleh digabung dengan `dateFrom`/`dateTo`; `dateTo` wajib disertai `dateFrom` dan tidak boleh sebelum `dateFrom`; tanggal masa lalu 422. Respons memuat `dateFrom`, `dateTo`, `dates`, `scopeLabel` (menggantikan `meetings`).
- **Efek:** pinjaman bertanggal hanya membuka pindah ruang pertemuan yang dipindah ke tanggal itu dan jadwal ujian pada tanggal itu; jadwal mingguan tetap di ruang asal. Pengajuan aktif yang tanggalnya beririsan untuk kelas dan ruang yang sama 422; tanggal berbeda boleh diajukan terpisah (alternatif dari tanggal lompat).
- **Migrasi:** kolom `room_loans.meetings` diganti `date_from`, `date_to`, `dates` (dijaga CHECK). Pinjaman lama yang berbatas nomor pertemuan dan masih aktif (diajukan, disetujui) dibatalkan agar tidak melebar menjadi semua tanggal.
- **Perbaikan:** respons `POST /room-loans` mengembalikan `status` kosong (dan `canCancel` salah) karena status bawaan basis data belum dimuat; kini status diisi eksplisit `diajukan`. Memperbaiki tes `RoomLoanTest` yang gagal.
- **Form Ajukan pinjam ruang:** pilihan ruang hanya memuat ruang aktif milik prodi (`GET /rooms?owned=1`, parameter baru), bukan ruang umum; pilihan **Berlaku untuk**: semua tanggal, satu tanggal atau rentang, atau tanggal tertentu.
- **Data demo:** `DemoSeeder` menambah ruang `LAB-TI` (milik TI) dan `LAB-SI` (milik SI) agar peminjaman bisa dicoba; tidak dipakai jadwal demo. Muat ulang dengan `php artisan migrate:fresh --seed`, atau tambah lewat Data master > Ruang.
- Asumsi (perlu disetujui tim): ujian kini bisa dibuka oleh pinjaman bertanggal sesuai tanggal ujian.
- Tes: `RoomLoanTest` 7 tes (tes per pertemuan diganti dua tes: satu tanggal dan rentang, tanggal lompat dan semua tanggal). Lint dan build frontend lulus; Pint dan tes PHP belum dijalankan.

### 18/12/2026 · v1.71.0 · Peminjaman ruang antar prodi
- **Alur:** kelas yang prodinya bukan pemilik ruang (termasuk kelas gabungan) bisa meminta pakai ruang milik prodi lain. Pengaju: Staf Akademik (semua kelas) atau Staf Prodi (kelas prodinya). Pemutus: hanya Staf Prodi pemilik ruang (setuju atau tolak; tolak wajib catatan). Pengaju atau Staf Akademik bisa membatalkan permintaan yang belum diputuskan.
- **Prioritas pemilik:** Staf Prodi pemilik boleh mencabut pinjaman yang sudah disetujui kapan saja (catatan wajib); pengaju dan dosen kelas mendapat notifikasi. Setelah dicabut, kelas itu tidak bisa lagi menjadwalkan atau memindah ke ruang tersebut.
- **Cakupan pinjaman:** pengaju boleh mengisi nomor pertemuan (`meetings`, 1-16, contoh 4 atau 4, 6-8). Pinjaman per pertemuan hanya membuka pindah ruang pertemuan bernomor itu; jadwal mingguan tetap di ruang asal, jadi pertemuan lain otomatis "balik lagi". Kosong = semua pertemuan, jadwal mingguan, dan ujian. Pengajuan aktif yang pertemuannya beririsan untuk kelas dan ruang yang sama ditolak 422.
- **Efek:** pinjaman disetujui membuat kelas itu boleh memakai ruang tersebut di jadwal kelas, pindah ruang pertemuan, dan jadwal ujian (aturan 422 v1.69.0 melunak per kelas dan ruang), sesuai cakupan di atas. Ruang umum, ruang prodi sendiri, dan ruang nonaktif ditolak 422.
- **API:** `GET /room-loans` (memuat `meetings`; filter `status`, `roomId`, `classId`; Staf Prodi hanya yang menyangkut prodinya), `POST /room-loans`, `POST /room-loans/{id}/decision` (`setuju`, `tolak`, `cabut`), `POST /room-loans/{id}/cancel`. Izin baru `room.loan.read` (Admin, Staf Akademik, Staf Prodi), `room.loan.request` (Staf Akademik, Staf Prodi), `room.loan.decide` (Staf Prodi). Migrasi: tabel `room_loans`. Aksi tercatat di audit dan memicu notifikasi.
- **Frontend:** halaman baru **Peminjaman ruang** (`/akademik/peminjaman-ruang`) di menu Master data untuk Admin, Staf Akademik, dan Staf Prodi: daftar dengan filter status, form ajukan, serta tombol setujui, tolak, cabut, dan batalkan.
- Asumsi (perlu disetujui tim): pinjaman dihitung per nomor pertemuan, bukan per jam; ujian hanya dibuka oleh pinjaman semua pertemuan; jadwal yang sudah tersimpan tidak dibatalkan otomatis saat pinjaman dicabut (hanya perubahan berikutnya ditolak); Staf Akademik tidak bisa memutuskan atas nama Staf Prodi pemilik; Admin hanya membaca.
- Tes: `RoomLoanTest` (baru, 6 tes: ajuan dan validasi, keputusan pemilik dan efeknya, tolak dan cabut, pembatalan, cakupan daftar dan kelas gabungan, pinjaman per pertemuan). Pint dan tes PHP belum dijalankan.

### 18/12/2026 · v1.70.0 · Kelas gabungan lintas prodi
- **Data:** kelas bisa ditandai gabungan (`isJoint`) dengan daftar prodi peserta (`programIds`, minimal 2). Kelas gabungan tidak punya prodi tunggal (`studyProgramId` kosong). Migrasi: kolom `class_offerings.is_joint`, `study_program_id` boleh kosong (dijaga CHECK: gabungan jika dan hanya jika prodi kosong), tabel `class_offering_programs`. Kelas lama tidak berubah.
- **Siapa mengatur:** hanya Staf Akademik dan Admin yang membuat, mengubah, dan menjadwalkan kelas gabungan; Staf Prodi 403 saat membuat dan 404 saat mengubah atau menjadwalkan. Dosen pengampu tetap memindah pertemuan, presensi, dan nilai seperti biasa. Status gabungan dan prodi kelas tidak bisa diubah setelah dibuat; daftar prodi peserta boleh diubah, kecuali mengeluarkan prodi yang mahasiswanya sudah punya KRS aktif (diajukan, disetujui PA, disetujui): 422.
- **KRS:** Mahasiswa melihat dan memilih kelas gabungan bila prodinya peserta (`GET /krs/mine/options` memuat `isJoint` dan `jointPrograms`); prodi lain 422 "Kelas ini bukan untuk program studi Anda.". Kuota, bentrok, dan batas SKS tetap satu kelas. `GET /class-offerings` dan jadwal kelas mengikuti cakupan yang sama untuk Mahasiswa; filter `studyProgramId` juga memuat kelas gabungan prodi itu.
- **Mata kuliah dan ruang:** mata kuliah kelas gabungan umum, atau milik salah satu prodi peserta. Kelas gabungan hanya boleh memakai ruang umum (aturan ruang v1.69.0); pinjam ruang prodi menyusul di v1.71.0.
- **Data master:** form Kelas (Staf Akademik) mendapat pilihan **Gabungan lintas prodi** dan kotak pilih prodi peserta; kolom Prodi menampilkan kode prodi peserta.
- Asumsi (perlu disetujui tim): Staf Prodi belum bisa memantau presensi, EDOM, dan koreksi nilai kelas gabungan (hanya Staf Akademik dan Admin; koreksi nilai kelas gabungan menunggu keputusan siapa yang memutuskan); kelas gabungan tidak ikut hitungan laporan per prodi dari mata kuliah; mengeluarkan prodi dari kelas yang KRS-nya masih draf diizinkan.
- Tes: `JointClassTest` (baru, 5 tes: pembuatan dan validasi, pemilihan di KRS per prodi, cakupan Staf Prodi dan Staf Akademik, ruang umum saja, ubah daftar peserta). Lint dan build frontend lulus; Pint dan tes PHP belum dijalankan.

### 18/12/2026 · v1.69.0 · Pemilik ruang dan Pengatur ruang
- **Data:** ruang punya pemilik (`studyProgramId`): satu prodi, atau kosong (umum). Semua ruang lama menjadi umum; staf menandai mana yang milik prodi. Migrasi menambah satu kolom `rooms.study_program_id`.
- **Siapa mengatur:** Staf Prodi mengelola ruang prodinya dan ruang umum (tambah, ubah, nonaktifkan); Staf Akademik ruang umum; Admin semua ruang. Ruang milik prodi lain dijawab 403 dengan petunjuk menghubungi Staf Prodi pemilik. Staf Prodi membuat ruang baru otomatis milik prodinya (boleh `studyProgramId: null` untuk umum); mengganti pemilik hanya Admin, atau Staf Akademik untuk menandai ruang umum sebagai milik prodi. Izin `room.write` kini juga untuk Staf Prodi.
- **Siapa boleh memakai:** kelas prodi X boleh memakai ruang umum dan ruang milik X; ruang prodi lain ditolak 422 ("Hubungi Staf Prodi ... untuk meminjam"). Berlaku di jadwal kelas, pindah ruang pertemuan, dan jadwal ujian, termasuk saat Staf Akademik menyusun jadwal. Mata kuliah umum tanpa prodi hanya di ruang umum. Peminjaman antar prodi menyusul di v1.70.0.
- **Pengatur ruang:** halaman baru (`/akademik/pengatur-ruang`) untuk Admin, Staf Akademik, Staf Prodi: filter pemilik (umum atau prodi), jenis, status, dan cari; pilih ruang dan tanggal untuk melihat pemakaian seharian (kuliah atau pertemuan dan ujian: jam, mata kuliah, dosen, prodi). Data master Ruang mendapat kolom dan field pemilik serta filter jenis dan status.
- **API:** `GET /rooms/{id}/day?date=` (izin baru `room.schedule`); `GET /rooms` menerima filter `type` dan `studyProgramId` (`umum` atau id prodi) dan memuat `studyProgramId` dan `studyProgramCode`; pilihan ruang di `GET /exam-sessions` memuat pemilik.
- Asumsi (perlu disetujui tim): jadwal dan pertemuan yang sudah tersimpan tidak dicek ulang; Admin boleh mengatur semua ruang; jadwal harian memuat pertemuan yang tidak dibatalkan dan ujian pada ruang itu; ruang umum boleh diatur semua Staf Prodi.
- Tes: `RoomOwnerTest` (baru, 6 tes: pembuatan oleh Staf Prodi, siapa boleh mengatur, ganti pemilik, jadwal kelas, pindah ruang pertemuan dan ujian, jadwal harian dan filter). `RoomTest` disesuaikan (Staf Prodi kini boleh menulis ruang). Lint 0 error, build lulus; Pint dan tes PHP belum dijalankan.

### 18/12/2026 · v1.68.0 · Jenis ruang (teori atau lab)
- **Data:** ruang punya `type` (`teori` atau `lab`) dan mata kuliah punya `roomType` (jenis ruang yang dibutuhkan). Keduanya default `teori`, jadi data lama tidak berubah perilaku. Form **Ruang** dan **Mata kuliah** di Data master mendapat pilihan jenis; ruang LAB1 pada seeder inti berjenis lab. Migrasi: 1 kolom di `rooms`, 1 kolom di `courses`.
- **Aturan:** jenis ruang harus sama dengan kebutuhan mata kuliah, dicek di (1) jadwal kelas `PUT /class-offerings/{id}/schedules` (kesalahan di `slots.N.roomId`), (2) pindah ruang pertemuan, dan Pelanggaran 422 dengan pesan jenis ruang. Bentrok ruang dan kapasitas tidak berubah. Tanpa izin baru.
- **Respons:** `GET /rooms` dan `GET /courses` memuat `type` dan `roomType`; pilihan ruang di `GET /exam-sessions` memuat `type`.
- Asumsi (perlu disetujui tim): jadwal dan pertemuan yang sudah tersimpan tidak dicek ulang, aturan berlaku saat disimpan atau diubah; mengubah jenis ruang atau mata kuliah tidak membatalkan jadwal lama; ujian tidak dibatasi jenis ruang.
- Tes: `RoomTypeTest` (baru, 5 tes: data dan validasi ruang, data dan validasi mata kuliah, jadwal kelas, pindah ruang pertemuan, ujian bebas jenis ruang). Lint 0 error, build lulus; Pint dan tes PHP belum dijalankan.

### 18/12/2026 · v1.67.0 · Ekspor rekap KHS per prodi dan periode
- **Fitur:** halaman **Laporan** mendapat tombol **Unduh rekap KHS (CSV)** untuk Admin, Staf Akademik, dan Staf Prodi. Satu baris per mahasiswa yang punya nilai terkunci pada periode terpilih: NIM, nama, prodi, periode, SKS dan IPS periode, SKS lulus dan IPK kumulatif, jumlah nilai tunda. Format CSV sama dengan ekspor lain (titik koma, desimal koma, BOM UTF-8, anti CSV injection).
- **API:** `GET /reports/grades/export?periodId=&prodiId=` dengan izin baru `report.grades.export` dan throttle 20/menit. Tanpa `periodId` memakai periode aktif (tidak ada: 422); id periode atau prodi tidak dikenal 404. Staf Prodi hanya prodinya (`prodiId` prodi lain 404). Setiap unduhan masuk audit `report.export`. Tanpa migrasi.
- **Izin:** Pimpinan dan Dekan tidak diberi karena berkas memuat data per orang (laporan mereka sengaja agregat dan disamarkan); Dosen dan Mahasiswa 403.
- Asumsi (perlu disetujui tim): hanya mahasiswa dengan nilai terkunci pada periode itu yang dimuat; cakupan prodi mengikuti prodi mahasiswa, bukan prodi kelas; IPK dan SKS lulus memakai nilai terbaik per mata kuliah seperti KHS.
- Tes: `ReportGradesExportTest` (baru, 4 tes: login dan matriks peran, isi CSV dan audit, cakupan Staf Prodi, filter prodi dan periode tidak valid). Lint 0 error, build lulus; Pint dan tes PHP belum dijalankan.

### 18/12/2026 · v1.66.0 · Tombol samakan jadwal ujian juga untuk Dosen pengampu
- **Siapa yang bisa:** tombol **Samakan dengan pertemuan** (v1.65.0) kini dimiliki **Dosen pengampu**, **Staf Prodi** (prodinya), dan **Staf Akademik**. Sebelumnya hanya penyusun jadwal; Dosen tidak punya akses ubah jadwal sehingga tidak bisa memakainya. Dosen hanya melihat tombolnya pada kelas yang ia ampu (bukan kelas yang hanya ia awasi); Dosen lain, pengawas, dan Staf Prodi prodi lain dijawab 404.
- **API:** `POST /class-offerings/{id}/exam-sessions/{kind}/align` (tanpa body) dengan izin baru `exam.schedule.align`. Mengubah tanggal jadwal menjadi tanggal pertemuan bertanda UTS/UAS; jam, ruang, dan pengawas tetap. Memakai logika simpan jadwal yang sama dengan `PUT`, sehingga tanggal lampau (422), bentrok ruang, pengawas, atau peserta (409), periode selesai (409), notifikasi, dan audit `exam.session.set` (ditambah `aligned: true`) tetap berlaku. 404 bila belum ada jadwal; 422 bila belum ada pertemuan bertanda; sudah sama dijawab 200 tanpa perubahan. Tanpa migrasi. Tombol di halaman kini memakai endpoint ini untuk semua role.
- **Dua arah penyamaan:** klik tombol membuka pilihan **Samakan jadwal ujian dengan pertemuan** (tanggal ujian mengikuti pertemuan bertanda) atau **Samakan pertemuan dengan jadwal ujian** (`mode: pertemuan`): penanda UTS/UAS dipindah ke pertemuan kelas yang jatuh pada tanggal ujian, penanda lama dilepas, peserta dan dosen diberi notifikasi (sama dengan penanda manual), audit `attendance.meeting.exam`. Pertemuan tidak dipindah atau dihapus presensinya; ditolak 422 bila tidak ada pertemuan pada tanggal ujian atau pertemuan itu sudah bertanda ujian lain.
- Asumsi (perlu disetujui tim): "Dosen terkait" diartikan Dosen pengampu; Dosen pengawas tidak termasuk. "Samakan pertemuan dengan jadwal ujian" diartikan memindah penanda, bukan menjadwal ulang pertemuan (pemindahan pertemuan menghapus presensi dan tetap lewat halaman presensi).
- Tes: `ExamMarkerAlignTest` (baru, 10 tes: Dosen pengampu, Staf Akademik dan Staf Prodi, penolakan role dan cakupan lain, tanpa jadwal atau penanda atau sudah sama, tanggal lampau dan bentrok, dan lima tes penyamaan pertemuan: penanda pindah, tanpa pertemuan pada tanggal ujian, pertemuan sudah bertanda lain, role dan cakupan, mode tidak valid). Lint 0 error, build lulus; Pint dan tes PHP belum dijalankan.

### 18/12/2026 · v1.65.0 · Samakan jadwal ujian dengan pertemuan, dan dosen di kartu ujian
- **Tombol Samakan dengan pertemuan:** pada baris jadwal ujian yang punya peringatan penanda (v1.64.0), Staf Akademik dan Staf Prodi bisa mengubah tanggal ujian menjadi tanggal pertemuan bertanda dalam satu klik (dengan konfirmasi). Jam, ruang, dan pengawas tetap. Memakai `PUT /class-offerings/{id}/exam-sessions/{kind}` yang sudah ada, sehingga semua aturan jadwal tetap berlaku: tanggal lampau 422, bentrok ruang, pengawas, atau peserta 409, dan notifikasi serta audit seperti perubahan jadwal biasa. Tanpa endpoint baru.
- **Kolom Dosen:** halaman **Ujian UTS/UAS** Mahasiswa dan hasil cetak kartu ujian kini memuat kolom **Dosen** (pengampu) per kelas; `GET /exam-card/mine` memuat `lecturerName`. Halaman Jadwal ujian staf dan jadwal lengkap sudah punya kolom ini sebelumnya.
- Asumsi (perlu disetujui tim): yang disamakan hanya tanggal, bukan jam pertemuan; bila tanggal pertemuan sudah lewat, penyamaan ditolak dan staf mengubah penanda pertemuan atau jadwal secara manual.
- Tes: `ExamMarkerWarningTest` +2 tes (penyamaan berhasil dan menghilangkan peringatan, penyamaan ke tanggal lampau ditolak), `ExamCardLecturerTest` (baru, 1 tes). Lint 0 error, build lulus; Pint dan tes PHP belum dijalankan.

### 18/12/2026 · v1.64.0 · Peringatan penanda UTS/UAS tidak sama dengan jadwal ujian
- **Peringatan:** bila pertemuan kelas yang bertanda UTS atau UAS (v1.57.0) jatuh pada tanggal yang berbeda dari jadwal ujian kelas itu, halaman **Jadwal ujian** menampilkan lencana peringatan di kolom Tanggal (nomor dan tanggal pertemuan bertanda), dan setelah menyimpan muncul peringatan kuning. Hanya informasi: jadwal tetap tersimpan dan penanda tidak diubah otomatis; tidak ada tombol sesuaikan.
- **API:** `markerWarning` (`meetingNumber`, `meetingDate`, `examDate`, atau `null`) pada tiap item `GET /exam-sessions` dan pada respons `PUT .../exam-sessions/{kind}`. Pertemuan yang dibatalkan tidak dihitung; kelas tanpa penanda atau tanpa jadwal tidak diperingatkan. Tanpa migrasi dan tanpa izin baru.
- Asumsi (perlu disetujui tim): peringatan hanya bila penanda ada dan tanggalnya berbeda; pertemuan biasa pada tanggal ujian tidak diperingatkan; jadwal lengkap (termasuk Mahasiswa) tidak menampilkan peringatan.
- Tes: `ExamMarkerWarningTest` (baru, 5 tes). Lint 0 error, build lulus; Pint dan tes PHP belum dijalankan.

### 18/12/2026 · v1.63.0 · Jadwal ujian lengkap untuk Mahasiswa
- **Tampilan:** halaman **Ujian UTS/UAS** Mahasiswa mendapat tombol **Jadwal lengkap UTS/UAS** (jendela yang sama dengan halaman Jadwal ujian, dipisah ke `ExamFullScheduleModal`). Mahasiswa melihat semua mata kuliah prodinya, tidak hanya kelas yang ia ambil.
- **Izin:** izin baru `exam.schedule.full` (Mahasiswa, Dosen, Staf Akademik, Staf Prodi, Admin) menggantikan `exam.schedule.read` pada `GET /exam-sessions/full`. Izin lama sengaja tidak dibuka untuk Mahasiswa karena daftar `GET /exam-sessions` memuat jumlah peserta dan data penyusunan. Mahasiswa terikat prodinya (`programId` diabaikan); tanpa prodi mendapat daftar kosong. Tanpa migrasi.
- Asumsi (perlu disetujui tim): Mahasiswa boleh melihat jadwal ujian seluruh prodinya (tanggal, jam, ruang, pengawas, dosen), bukan hanya kelasnya.
- Tes: `ExamFullScheduleTest` diperbarui (6 tes; Mahasiswa kini diizinkan terbatas prodinya, Pimpinan ditolak). Lint 0 error, build lulus; Pint dan tes PHP belum dijalankan.

### 18/12/2026 · v1.62.0 · Jadwal ujian lengkap per prodi
- **Tampilan:** tombol **Jadwal lengkap** di halaman Jadwal ujian membuka semua mata kuliah satu prodi untuk UTS atau UAS: tanggal, jam, ruang, pengawas, dan dosen pengampu, urut tanggal dan jam, kelas yang belum dijadwalkan di akhir. Dosen dan Staf Prodi melihat prodinya sendiri; Staf Akademik dan Admin memilih prodi (atau semua). Baca saja.
- **API:** `GET /exam-sessions/full?kind=&programId=` memakai izin `exam.schedule.read` yang sudah ada. Dosen dan Staf Prodi tidak bisa memilih prodi lain (`programId` diabaikan); akun tanpa prodi mendapat daftar kosong. Tanpa migrasi dan tanpa izin baru.
- Asumsi (perlu disetujui tim): jadwal lengkap hanya untuk periode aktif; Dosen boleh melihat jadwal seluruh prodinya, bukan hanya kelas yang diampu atau diawasinya.
- Tes: `ExamFullScheduleTest` (baru, 5 tes). Lint 0 error, build lulus; Pint dan tes PHP belum dijalankan.

### 18/12/2026 · v1.61.0 · Peserta ujian berpresensi kurang: tampil semua, diblokir default, bisa diizinkan
- **Aturan:** mahasiswa berpresensi di bawah 75% diblokir secara default (kartu ujian tidak menghitungnya sebagai boleh mengikuti), tetapi **tidak dipaksa**: Dosen pengampu, Staf Prodi (prodinya), dan Staf Akademik boleh mengizinkannya ikut, per kelas dan per jenis ujian (UTS tidak menular ke UAS). Presensi dihitung dari **pertemuan yang sudah selesai saja**: saat UTS hanya pertemuan 1-8 yang dihitung, bukan 16; kelas tanpa pertemuan selesai tidak diblokir.
- **Daftar peserta (baru):** tombol *Lihat* di halaman Jadwal ujian membuka semua peserta kelas dengan rekap H/I/S/A, persen, dan keterangan: Memenuhi, Presensi kurang (diblokir), Diizinkan ikut (beserta alasan dan pemberi izin), atau Belum ada pertemuan selesai. Dosen pengampu, Staf Prodi, Staf Akademik, dan Admin (baca saja) melihat; Dosen pengawas hanya membaca; Dosen lain 404.
- **Izin ikut:** `PUT` dan `DELETE /class-offerings/{id}/exam-sessions/{kind}/exemptions/{studentId}`; `GET .../exam-sessions/{kind}/participants`. Alasan wajib (3-255 karakter). Hanya untuk peserta yang presensinya benar-benar di bawah batas (422 bila sudah memenuhi), bukan peserta atau di luar cakupan 404, periode selesai 409. Mengubah alasan tidak mengirim notifikasi baru; menyimpan alasan yang sama tidak mengubah apa pun. Izin dicabut = kembali diblokir.
- **Kartu ujian:** `GET /exam-card/mine` memuat `belowMinimum` dan `exempt` per kelas; `eligible` benar bila memenuhi syarat atau diizinkan, sehingga `printable` ikut berubah. Kartu menampilkan "Diblokir: presensi di bawah 75%" atau "Boleh mengikuti (izin khusus)".
- **Notifikasi:** mahasiswa diberi tahu saat izin diberikan atau dicabut. Audit `exam.exemption.set` dan `exam.exemption.delete`. Izin baru `exam.exemption.manage` (Dosen, Staf Akademik, Staf Prodi; cakupan kelas dan prodi dicek di controller). **Migrasi baru:** `exam_exemptions` (unik per kelas, mahasiswa, jenis).
- Asumsi (perlu disetujui tim): izin hanya untuk yang presensinya kurang (tidak ada larangan ikut bagi yang memenuhi syarat); Dosen pengawas yang bukan pengampu tidak bisa memberi izin; peserta = KRS disetujui, sama dengan kartu ujian; izin tetap berlaku walau presensi kemudian naik di atas batas.
- Tes: `ExamExemptionTest` (baru, 10 tes: semua peserta dan keterangan, hanya pertemuan selesai, belum ada pertemuan selesai, kartu diblokir lalu terbuka, per jenis ujian, validasi alasan dan yang memenuhi syarat, ubah/tanpa perubahan/cabut, pengawas dan dosen lain, Staf Prodi dan Admin dan Mahasiswa, periode selesai). Lint 0 error (22 peringatan lama), build lulus; Pint, migrasi, dan tes PHP belum dijalankan.

### 18/12/2026 · v1.60.0 · Jadwal ujian UTS/UAS, ruang, dan pengawas
- **Halaman ujian mahasiswa:** menu **Kartu ujian** menjadi **Ujian UTS/UAS**. Tiap kelas menampilkan tanggal, jam, ruang, dan pengawas, ikut tercetak di kartu ujian. Kelas tanpa jadwal tetap tampil (Belum dijadwalkan) dan diurut paling akhir; peringatan muncul bila ada kelas yang belum dijadwalkan. `GET /exam-card/mine` memuat `session` per kelas dan `scheduledCount`.
- **Halaman jadwal ujian (baru):** menu **Jadwal ujian** untuk Staf Akademik (semua kelas), Staf Prodi (prodinya), Dosen (kelas yang diampu atau diawasi, baca saja), dan Admin (baca saja). Penyusun menetapkan tanggal, jam, ruang, dan pengawas per kelas per jenis ujian (satu UTS dan satu UAS per kelas).
- **API:** `GET /exam-sessions?kind=`, `PUT` dan `DELETE /class-offerings/{id}/exam-sessions/{kind}`. Izin baru `exam.schedule.read` dan `exam.schedule.manage`. Kelas di luar prodi Staf Prodi dijawab 404.
- **Aturan server:** tanggal tidak boleh lampau, jam selesai setelah jam mulai, ruang harus aktif dan kapasitasnya cukup untuk peserta, pengawas harus Dosen aktif. Bentrok ruang, pengawas, dan peserta (mahasiswa yang punya ujian lain pada jam beririsan) ditolak 409 (`room_conflict`, `proctor_conflict`, `student_conflict`); jam bersambung tidak dianggap bentrok. Periode selesai menolak perubahan (409). Simpan tanpa perubahan tidak mengirim notifikasi dan tidak diaudit.
- **Notifikasi:** peserta (KRS menahan kursi), dosen pengampu, dan pengawas diberi tahu saat jadwal dibuat, diubah, atau dihapus; pengawas lama diberi tahu saat dialihkan. Audit `exam.session.set` dan `exam.session.delete`.
- **Data:** migrasi baru tabel `exam_sessions` (unik per kelas dan jenis, ruang dan pengawas boleh kosong). Penanda UTS/UAS pada pertemuan (v1.57.0) tetap dipakai untuk kalender kuliah dan tidak disinkronkan otomatis.
- Asumsi (perlu disetujui tim): satu sesi per kelas per jenis ujian (belum ada pembagian peserta ke banyak ruang atau sesi); jadwal berlaku untuk seluruh peserta kelas; pengawas satu orang per kelas; pemblokiran peserta di bawah 75% presensi tetap hanya tampilan; periode yang dilihat hanya periode aktif.
- Tes: `ExamSessionTest` (baru, 17 tes: tetapkan dan audit, notifikasi tiga pihak, ubah dan pengawas lama, tanpa perubahan, validasi tanggal dan jam, bentrok ruang dan jam bersambung, bentrok pengawas, bentrok peserta, kapasitas, cakupan prodi 404, hak akses, tampilan Dosen, daftar staf, hapus, periode selesai, kartu ujian dengan jadwal, kartu tanpa jadwal). Lint 0 error (22 peringatan lama), build lulus; Pint, migrasi, dan tes PHP belum dijalankan.

### 18/12/2026 · v1.59.0 · Nilai tunda (T) dan remedial UTS/UAS
- **Nilai T (tunda):** saat mengunci, Dosen boleh menandai mahasiswa bernilai belum lengkap sebagai **T** (body `deferred` pada `POST .../grades/lock`; tanpa itu aturan lama tetap: nilai harus lengkap). Mahasiswa T tidak dibuatkan nilai akhir, tidak masuk IPK dan SKS lulus, KRS-nya tidak bisa dibatalkan, dan KHS menampilkan peringatan beserta batas waktu. Dosen melengkapinya lewat `PUT /class-offerings/{id}/grades/deferred` dalam **14 hari** sejak kunci; begitu semua komponen terisi, nilai akhir terbit dan mahasiswa diberi tahu (isi EDOM seperti biasa).
- **Kedaluwarsa:** command `grades:expire-deferred` (harian 03:00) menyelesaikan nilai T yang lewat batas: komponen kosong dihitung 0, mahasiswa diberi tahu. Idempoten.
- **Remedial:** `POST /class-offerings/{id}/remedials` (Dosen pengampu, kelas terkunci, periode belum selesai), hanya komponen bernama **UTS** atau **UAS**, ada atau tidaknya remedial terserah Dosen. Hasil dipilih Dosen: `ganti` (nilai remedial menggantikan), `rata` (rata-rata nilai lama dan remedial), atau `manual` (nilai komponen hasil hitungan Dosen sendiri). Nilai remedial bebas, tanpa batas huruf. Nilai akhir dihitung ulang, riwayat nilai lama dan baru tersimpan, mahasiswa diberi tahu, audit `grade.remedial`.
- **Aturan:** remedial satu kali per mahasiswa per komponen (selebihnya lewat koreksi); ditolak bila nilai pernah dikoreksi atau mahasiswa masih bernilai T. Kunci nilai tidak bisa dibuka setelah ada remedial; membuka kunci menghapus nilai T yang belum selesai. Rekap CSV memberi status "Tunda (T)". **Migrasi baru:** `grade_deferrals`, `grade_remedials`. Tanpa izin baru (memakai `grade.manage`).
- **Tampilan:** halaman nilai kelas: pilihan T saat kunci, bagian *Nilai tunda (T)* dan *Remedial UTS/UAS*; KHS Mahasiswa menampilkan nilai T.
- Asumsi (perlu disetujui tim): "jumlah keduanya" diartikan rata-rata (penjumlahan melewati 100); nilai T lewat batas dihitung dari nilai yang ada dengan komponen kosong 0 (bisa E); notifikasi kedaluwarsa hanya ke mahasiswa.
- Tes: `GradeDeferredTest` (10 tes) dan `GradeRemedialTest` (11 tes), pembantu `Tests\Concerns\GradeFixtures`. Lint 0 error, build lulus; Pint dan tes PHP belum dijalankan.

### 18/12/2026 · v1.58.1 · Notifikasi pergantian dosen pengampu
- **Notifikasi:** saat dosen pengampu kelas diganti (`PATCH /class-offerings/{id}` dengan `lecturerId` baru), mahasiswa peserta (KRS menahan kursi) diberi tahu nama pengampu baru dan lama, dosen lama diberi tahu kelasnya dialihkan, dan dosen baru diberi tahu ditetapkan sebagai pengampu. Jenis `pembelajaran` (selalu aktif), dikirim setelah commit sehingga kegagalan kirim tidak membatalkan perubahan.
- **Aturan:** hanya terkirim bila pengampu benar-benar berubah. Ubah kuota atau `lecturerId` yang sama tidak mengirim apa pun; pergantian yang ditolak (nilai terkunci, bentrok jadwal) juga tidak. Tanpa migrasi, endpoint, atau izin baru.
- Tes: `ClassLecturerNoticeTest` (baru, 5 tes: tiga penerima, KRS belum menahan kursi, ubah kuota saja, pengampu sama, pergantian ditolak). Lint 0 error, build lulus; Pint dan tes PHP belum dijalankan.

### 18/12/2026 · v1.58.0 · Ekspor KHS dan rekap nilai (CSV)
- **Tombol unduh:** halaman **Nilai** Mahasiswa mendapat **Unduh CSV** (KHS per semester dengan IPS dan IPK kumulatif). Halaman nilai kelas (Dosen, Staf Prodi, Staf Akademik, Admin) mendapat **Unduh rekap CSV** (NIM, nama, tiap komponen, nilai akhir, huruf, bobot, status Final, Pratinjau, atau Belum lengkap).
- **Format:** CSV UTF-8 dengan BOM, pemisah titik koma, desimal koma, supaya langsung terbuka benar di Excel berlokal Indonesia. Sel berawalan `=`, `+`, `-`, `@` diberi apostrof (cegah CSV injection).
- **API:** `GET /class-offerings/{id}/grades/export`, `GET /grades/mine/export`, `GET /students/{id}/transcript/export`. Memakai izin yang sudah ada (`grade.class.read`, `grade.own`, `grade.student.read`) dan cakupan data yang sama dengan endpoint JSON-nya (di luar cakupan 404). Dibatasi 20 per menit. Audit `grade.export` untuk rekap kelas dan KHS mahasiswa lain (KHS sendiri tidak diaudit). Tanpa migrasi atau izin baru.
- Asumsi (perlu disetujui tim): format CSV saja (belum Excel `.xlsx` atau PDF dari server); KHS mahasiswa untuk peninjau belum punya tombol di antarmuka (baru lewat API); KHS CSV mengikuti aturan tampilan, jadi nilai tertahan EDOM tidak ikut.
- Tes: `GradeExportTest` (baru, 10 tes: login, matriks peran, rekap pratinjau, rekap final, cakupan 404 rekap, KHS sendiri, KHS kosong, tidak bocor ke mahasiswa lain, KHS peninjau dan audit, cakupan 404 KHS) dan `CsvExportTest` (unit, 4 tes). Lint 0 error, build lulus; Pint dan tes PHP belum dijalankan.

### 18/12/2026 · v1.57.0 · Notifikasi penanda ujian
- **Penanda UTS/UAS:** saat pertemuan ditandai UTS atau UAS (`PATCH /class-meetings/{id}/exam`), seluruh peserta kelas (KRS menahan kursi) diberi notifikasi `pembelajaran` berisi pertemuan, tanggal, jam, dan ruang. Penanda yang dipindah ke pertemuan lain menyebut pertemuan sebelumnya; penanda yang dilepas diberitahukan juga (tanggal ujian belum ditetapkan). Dosen pengampu ikut diberi tahu bila yang menandai Staf Akademik atau Staf Prodi. Menandai ulang dengan jenis yang sama tidak mengirim apa pun.
- **Pindah pertemuan ujian:** judul dan isi notifikasi jadwal berubah, jadwal bentrok, dan jadwal mengajar berubah kini memuat label **(UTS)** atau **(UAS)** bila pertemuan itu penanda ujian.
- Notifikasi jadwal berubah untuk pemindahan pertemuan dan jadwal mingguan sudah ada sejak sebelumnya (`MeetingChange`); versi ini hanya menambal penanda ujian. Tanpa migrasi, endpoint, atau izin baru. Jenis `pembelajaran` selalu aktif (tidak bisa dimatikan di preferensi).
- Asumsi (perlu disetujui tim): jadwal ujian cukup berupa penanda pada pertemuan (belum ada modul jadwal ujian terpisah, ruang, atau pengawas); pergantian dosen pengampu kelas belum memberi notifikasi.
- Tes: `MeetingExamNoticeTest` (baru, 8 tes: tetapkan, tanda ulang tanpa kirim, pindah penanda, lepas, penanda oleh staf, label ujian saat pindah, pertemuan biasa tanpa label, hak akses).

### 18/12/2026 · v1.56.0 · Forum kelas
- **Forum:** menu baru **Forum kelas** (Dosen dan Mahasiswa). Pilih kelas periode aktif (Dosen: kelas yang diampu; Mahasiswa: kelas dengan KRS disetujui). Dosen pengampu menerbitkan topik (judul maksimal 150 huruf, isi maksimal 2000) dan boleh menghapus topiknya beserta komentar. Dosen dan Mahasiswa peserta berkomentar (maksimal 1000 huruf, tanpa ubah atau hapus, memakai komponen komentar materi). Mahasiswa tidak membuat topik.
- **Aturan:** hanya Dosen pengampu dan Mahasiswa peserta; kelas lain dijawab 404. Periode selesai menutup topik dan komentar baru (422), bacaan tetap terbuka. Maksimal 200 topik per kelas. Teks disimpan apa adanya dan di-escape klien.
- **Notifikasi:** topik baru ke seluruh peserta (jenis `pengumuman`); komentar Dosen ke peserta dan komentar Mahasiswa ke Dosen pengampu (jenis `komentar`). Keduanya mengikuti preferensi notifikasi v1.55.0.
- **API:** `GET /forum/classes`, `GET|POST /class-offerings/{id}/forum`, `DELETE /class-forum/{id}`, `GET|POST /class-forum/{id}/comments` (kirim dibatasi 20 per menit). Izin baru `class_forum.read`, `class_forum.comment` (Dosen, Mahasiswa) dan `class_forum.manage` (Dosen). Audit `class_forum.post`, `.delete`, `.comment`. **Migrasi baru:** tabel `class_forum_posts` dan `class_forum_comments`.
- Asumsi (perlu disetujui tim): hanya Dosen pengampu yang menulis dan menghapus topik; Staf dan Admin belum punya akses; komentar tidak bisa dihapus; tanpa lampiran, sematan topik, atau pencarian.
- Tes: `ClassForumTest` (baru: login, role lain ditolak, Mahasiswa tidak membuat topik, topik dan notifikasi dan audit, daftar kelas, 404 di luar kelas, komentar dua arah, validasi, periode selesai, hapus topik beserta komentar). Lint 0 error, build lulus.

### 18/12/2026 · v1.55.0 · Preferensi notifikasi per jenis
- **Pengaturan:** di halaman Profil, bagian **Notifikasi**, pengguna mengatur jenis **Komentar**, **Pengumuman**, dan **Kalender akademik**: *Lonceng dan email* (bawaan), *Lonceng saja*, atau *Matikan*. Tersimpan saat diubah. Berlaku untuk semua role.
- **Aturan:** jenis lain (KRS, nilai, tagihan, surat, presensi dan kuliah, konsultasi, status, tugas akhir, yudisium, dan seterusnya) tidak bisa diatur dan selalu aktif karena memuat keputusan atau tenggat. `Notifier::send` menghormati pilihan penerima: *Matikan* tidak membuat baris lonceng maupun email, *Lonceng saja* tidak mengirim email. Preferensi hanya milik sendiri.
- **API:** `GET` dan `PUT /notifications/preferences` (izin `notification.own`, tanpa izin baru). Jenis yang tidak boleh diatur dijawab 422 `invalid_kind`. **Migrasi baru:** tabel `notification_preferences`.
- Asumsi (perlu disetujui tim): daftar jenis yang boleh diatur ada di `Notifier::MUTABLE_KINDS`; saluran dipilih per jenis, bukan per saluran terpisah; perubahan preferensi tidak dicatat di audit.
- Tes: `NotificationPreferenceTest` (baru, 4 tes: bawaan dan simpan, jenis penting ditolak, mati dan lonceng saja, tidak memengaruhi akun lain). Lint 0 error, build lulus.

### 18/12/2026 · v1.54.0 · Peringatan kehadiran rendah
- **Peringatan:** perintah harian `attendance:warn-low` (06:00) memberi notifikasi (lonceng dan email bila ada) ke mahasiswa peserta kelas periode aktif yang kehadirannya di bawah 75% (`Attendance::MIN_PERCENT`), yaitu batas layak ujian yang sama dengan kartu ujian dan rekap. Isinya nama mata kuliah, persentase, dan pengingat tidak layak ujian; tautan ke halaman Presensi.
- **Aturan:** baru dikirim setelah minimal 3 pertemuan selesai (`Attendance::WARN_AFTER_MEETINGS`) dan sekali per kelas (kunci `low-attendance:{kelas}`), jadi aman dijalankan berulang dan tidak membanjiri. Kehadiran tepat 75% tidak diperingatkan. Persentase memakai `AttendanceStats::summarize` sehingga sama dengan tampilan presensi. Akun nonaktif dilewati.
- Tanpa migrasi, tanpa endpoint, tanpa izin baru, tanpa perubahan tampilan (jenis notifikasi `pembelajaran`).
- Asumsi (perlu disetujui tim): peringatan hanya ke mahasiswa (belum ke Dosen PA atau pengampu); tidak diulang bila kehadiran pulih lalu turun lagi.
- Tes: `AttendanceWarnLowTest` (baru, 3 tes: di bawah batas dan sekali per kelas, belum 3 pertemuan, tepat 75%).

### 18/12/2026 · v1.53.0 · Cicilan dan denda tagihan
- **Cicilan:** Staf Keuangan membuka tagihan terbit lalu **Atur cicilan**: jumlah (2-6), jatuh tempo pertama, dan jarak antar cicilan (7-120 hari). Sisa tagihan dibagi rata, sisa rupiah ke cicilan pertama (nominal cicilan ke-1 sudah memuat pembayaran yang masuk). Pembayaran tetap bebas nominal dan dialokasikan berurutan ke cicilan; status cicilan (lunas, menunggu, terlambat) dihitung server. Bisa diganti atau dihapus selama belum ada denda. Mahasiswa diberi notifikasi dan melihat tabel Cicilan di Tagihan saya.
- **Denda:** satu kali per cicilan yang lewat jatuh tempo dan masih ada sisa, besarnya `billing.late_fee_percent` (bawaan 2%, env `BILLING_LATE_FEE_PERCENT`) dari bagian yang belum dibayar, dibulatkan ke atas. Masuk tagihan sebagai komponen **Denda cicilan ke-N** dan menambah total (status lunas dan blokir KRS mengikuti). Diterapkan lewat tombol **Terapkan denda** atau perintah harian `billing:apply-late-fees` (02:00). Periode selesai tidak didenda.
- **API:** `POST|DELETE /billing/invoices/{id}/installments`, `POST /billing/invoices/{id}/late-fees`; `installments` ada di detail tagihan dan `GET /billing/mine`. Tanpa izin baru (`billing.manage`). Audit `billing.installments.set|clear`, `billing.late_fee.apply`. **Migrasi baru:** tabel `invoice_installments`.
- Asumsi (perlu disetujui tim): denda persen tetap, sekali per cicilan, tidak berbunga; denda yang sudah terbit tidak bisa dibatalkan (rencana dikunci); mahasiswa tidak mengajukan cicilan sendiri.
- Tes: `BillingInstallmentTest` (baru, 5 tes: rencana dan tampilan mahasiswa, alokasi pembayaran dan hak akses, denda sekali dan penguncian, perintah terjadwal, validasi dan hapus). Lint 0 error, build lulus.

### 18/12/2026 · v1.52.0 · Bukti transfer tagihan
- **Rekening tujuan:** di halaman Tagihan saya, tombol **Transfer bank dan kirim bukti** menampilkan rekening contoh (BNI `0123456789` a.n. Institut Teknologi dan Informasi (CONTOH)), sisa tagihan, dan berita transfer. Bawaan hanya contoh demo dengan peringatan; isi rekening sungguhan lewat `BILLING_BANK_NAME`, `BILLING_BANK_ACCOUNT`, `BILLING_BANK_HOLDER`, `BILLING_BANK_DEMO=false` di `.env` (config baru `billing.php`).
- **Mahasiswa:** mengirim bukti (jumlah, tanggal transfer, nama dan bank pengirim, catatan, berkas pdf/jpg/png maksimal 5 MB, jenis dari isi berkas) untuk tagihan terbit miliknya. Maksimal 3 bukti menunggu per tagihan, nominal tidak boleh melebihi sisa tagihan, tagihan lunas ditolak. Bukti yang masih menunggu bisa ditarik (berkas ikut terhapus). Status bukti dan alasan penolakan terlihat di bawah tagihan.
- **Staf Keuangan:** tab baru **Bukti transfer** (bawaan menunggu verifikasi; filter diterima, ditolak, semua), unduh bukti, **Terima** atau **Tolak** (alasan wajib). Menerima membuat pembayaran metode transfer (nomor bukti `TF-...`, tanggal = tanggal transfer) sehingga status lunas, blokir KRS, dan laporan ikut berubah; bila nominal bukti melebihi sisa tagihan saat diterima dijawab 409 `exceeds_remaining`. Mahasiswa diberi notifikasi; Staf Keuangan diberi tahu saat ada bukti baru.
- **Keamanan:** nama berkas di disk dibuat server (disk privat), selalu diunduh dengan `nosniff`, bukti milik orang lain 404, kirim dibatasi 10 per menit, respons tanpa path. Audit `billing.proof.submit`, `.approve`, `.reject`, `.withdraw`. Pembayaran tetap tidak pernah diubah atau dihapus (salah catat tetap lewat pembalikan).
- **API:** `GET /billing/mine/bank`, `POST /billing/mine/{id}/proofs`, `DELETE /billing/mine/proofs/{id}`, `GET /billing/mine/proofs/{id}/file`, `GET /billing/proofs`, `GET /billing/proofs/{id}/file`, `POST /billing/proofs/{id}/approve|reject`; `GET /billing/mine` memuat `proofs` per tagihan. Tanpa izin baru (`billing.own`, `billing.manage`). **Migrasi baru:** tabel `payment_proofs`.
- Tes: `PaymentProofTest` (baru, 8 tes: kirim dan rekening, validasi dan batas menunggu, terima membuat pembayaran, melebihi sisa, tolak wajib alasan, tarik, akses berkas dan peran, tagihan tidak terbit atau lunas). Lint 0 error, build lulus.

### 18/12/2026 · v1.51.0 · Seeder kelas ramai: peserta, tugas per pertemuan, dan kiriman
- **`DemoKelasSeeder` (baru, opsional):** `php artisan db:seed --class=DemoKelasSeeder`. Aman dijalankan ulang. Tidak dipanggil oleh `DatabaseSeeder`, jadi tes dan produksi tidak terpengaruh.
- **Peserta:** setiap kelas periode aktif berdosen diisi sampai paling sedikit 6 peserta (menghormati kuota) dari 24 akun baru (`mhsklsti01-12`, `mhsklssi01-12`, sandi `password`) dengan KRS disetujui.
- **Tugas:** 10 tugas per kelas di pertemuan 1, 2, 3, 4, 6, 7, 9, 11, 13, 15, bobot 0-10 (dua terakhir berbobot 0), tenggat dari masa lalu sampai masa depan, sebagian boleh terlambat.
- **Kiriman:** enam kondisi peserta (rajin, sering telat, setengah-setengah, tidak pernah kirim, belum dinilai, nilai campuran) lengkap dengan riwayat kiriman; sengaja tidak penuh.
- Dokumen: `docs/demo-data.md` bagian baru. Tanpa tes (data demo saja) dan tanpa migrasi. Belum dijalankan di sandbox karena PHP tidak ada.

### 18/12/2026 · v1.50.0 · Ganti hari dari kalender pembelajaran dan bobot tugas 0-10
- **Ganti hari di kalender:** Dosen pengampu membuka pertemuan di kalender pembelajaran (halaman Jadwal) lalu menekan **Ganti hari** untuk memindahkan pertemuan itu: tanggal baru (nama hari ditampilkan), jam mulai, jam selesai (otomatis mulai + SKS x 50 menit, tetap bisa diubah), dan alasan. Memakai `PATCH /class-meetings/{id}` yang sama dengan halaman presensi, jadi semua aturan lama berlaku (bentrok, libur, presensi tercatat butuh alasan, pertemuan lain tidak bergeser, mahasiswa diberi tahu). Mahasiswa tidak melihat tombol ini. Kalender langsung diperbarui.
- **Bobot tugas 0-10:** rentang bobot tugas kini 0 sampai 10 (sebelumnya 1-10). Tugas baru yang bobotnya tidak diisi bernilai **0**. Kolom bobot punya placeholder `0 = tidak dinilai` dan keterangan bahwa bobot 0 tidak masuk perhitungan nilai komponen tugas.
- **Perhitungan:** tugas berbobot 0 dilewati saat menghitung nilai tugas (tidak mengubah rata-rata dan tidak membuat nilai berstatus sementara). Bila semua tugas berbobot 0, nilai tugas kosong.
- Tugas lama tetap memakai bobot yang sudah tersimpan. Saat mengubah tugas tanpa mengirim `weight`, bobot lama dipertahankan. Tanpa migrasi.
- Login memakai email tetap seperti sekarang (tidak ada perubahan).
- Tes: `test_bobot_tugas_bawaan_nol_dan_batas_nol_sampai_sepuluh` (ClassMaterialTest), 2 tes bobot 0 (AssignmentScoreTest), `test_dosen_ganti_hari_dari_kalender_pembelajaran` (MeetingPlanTest). Lint 0 error, build lulus.

### 18/12/2026 · v1.49.0 · Berkas proposal dan naskah tugas akhir
- **Berkas TA:** Mahasiswa bisa mengunggah satu berkas proposal atau naskah (pdf, jpg, png; maksimal 5 MB; jenis dari isi berkas) dan menggantinya selama TA belum lulus atau tidak lulus sidang. Memakai mekanisme berkas bukti v1.47.0: nama di disk dibuat server, selalu diunduh dengan `nosniff`, berkas lama terhapus saat diganti atau dihapus.
- **Pembaca:** pemilik, Dosen yang ditugaskan (pembimbing atau penguji) pada TA itu, Staf Prodi (prodi mahasiswa), Staf Akademik, Admin, dan Dekan. Selain itu 404.
- **API:** `POST`, `DELETE`, `GET /final-projects/{id}/file`; detail TA memuat `file`. Izin baru `final.file` untuk unduh (unggah memakai `final.own`). Audit `final.file_upload` dan `final.file_delete` tanpa path. **Migrasi baru:** kolom `file_*` pada `final_projects`.
- **Tampilan:** panel Berkas proposal atau naskah di halaman TA Mahasiswa (unggah, ganti, hapus, unduh) dan tombol unduh di jendela detail TA untuk Staf dan Dosen.
- Tes: `FinalProjectFileTest` (baru, 5 tes: unggah dan detail, kunci setelah hasil sidang, ganti dan hapus, akses pembaca, hanya Mahasiswa). Lint 0 error, build lulus.

### 18/12/2026 · v1.48.0 · Batalkan persetujuan aktivitas dan kegiatan pendukung
- **Batal validasi:** Staf Akademik dan Staf Prodi (prodi mahasiswa) bisa membatalkan persetujuan yang keliru: **dikembalikan ke diajukan** (dinilai ulang) atau **ditolak**. Alasan wajib (3-500 karakter), tercatat di audit (`activity.revoke`, `support.revoke`, termasuk poin atau pembimbing lama) dan mahasiswa diberi notifikasi.
- **Aktivitas:** poin direset ke 0 sehingga total poin mahasiswa ikut turun; mahasiswa bisa mengubah data dan berkas buktinya lagi. **Kegiatan pendukung:** hanya yang masih disetujui; yang sudah selesai, diajukan, atau ditolak dijawab 409. Dosen pembimbing dilepas dan dipilih ulang saat disetujui lagi.
- **API:** `POST /activities/{id}/revoke` dan `POST /support-activities/{id}/revoke` (`action`: kembalikan atau tolak, `note`). Izin tidak berubah (`activity.validate`, `support.manage`). Tanpa migrasi.
- **Tampilan:** jendela validasi aktivitas dan kegiatan memuat kolom alasan serta tombol Kembalikan ke diajukan dan Batalkan dan tolak untuk data yang disetujui.
- Catatan: syarat poin yudisium dibaca langsung dari poin terbaru saat dicek, tetapi pengajuan yudisium yang sudah ada tidak diubah otomatis oleh pembatalan ini.
- Tes: `RevokeApprovalTest` (baru, 7 tes). Lint 0 error, build lulus.

### 18/12/2026 · v1.47.0 · Berkas bukti aktivitas dan kegiatan pendukung
- **Berkas bukti:** aktivitas dan prestasi serta kegiatan pendukung (KKN, KP, PKL, PKM) kini bisa diberi satu berkas bukti (pdf, jpg, png; maksimal 5 MB; jenis diperiksa dari isi berkas). Nama di penyimpanan dibuat server, disimpan di disk privat, selalu diunduh dengan `nosniff`. Berkas lama terhapus saat diganti, saat berkas dihapus, dan saat aktivitas dihapus atau kegiatan dibatalkan.
- **Siapa yang boleh:** Mahasiswa pemilik mengunggah, mengganti, atau menghapus selagi data belum diputuskan (aktivitas: selain disetujui, jadi bukti bisa ditambahkan setelah ditolak; kegiatan: hanya diajukan). Pembaca: pemilik, Staf Akademik, Staf Prodi (prodi mahasiswa), dan Dosen pembimbing (hanya kegiatan pendukung). Selain itu 404.
- **API:** `POST`, `DELETE`, `GET` pada `/activities/{id}/file` dan `/support-activities/{id}/file`; respons aktivitas dan kegiatan memuat `file` (nama, ukuran, tipe; tanpa path). Izin baru `evidence.upload` (Mahasiswa) dan `evidence.download` (Mahasiswa, Dosen, Staf Akademik, Staf Prodi). Audit `activity.file_upload`, `activity.file_delete`, `support.file_upload`, `support.file_delete` tanpa path. **Migrasi baru:** kolom `file_*` pada `student_activities` dan `support_activities`.
- **Tampilan:** kolom Bukti di daftar Mahasiswa (unggah, ganti, hapus, unduh) dan tombol Unduh bukti di jendela validasi Staf serta Dosen pembimbing.
- Tes: `EvidenceFileTest` (baru, 10 tes: unggah, jenis berbahaya dan batas 5 MB, ganti dan hapus, pembersihan disk, kunci setelah diputuskan, akses pemilik, staf, dan pembimbing, audit tanpa path). Lint 0 error, build lulus.
- Belum ada: bukti untuk tugas akhir.

### 18/12/2026 · v1.46.0 · Durasi bawaan jadwal: 1 SKS = 50 menit
- Aturan 1 SKS = 50 menit dipakai sebagai nilai awal. Saat jam mulai diubah, jam selesai terisi otomatis (mulai + SKS x 50 menit; MK 2 SKS dari 13:30 jadi 15:10). Jam selesai tetap boleh diubah bebas dan server tidak membatasinya.
- Berlaku di tiga form: jadwal kelas (Staf), ganti jadwal satu pertemuan, dan kelas pengganti atau tambahan (Dosen). Baris jadwal baru juga memakai durasi SKS.
- API: `defaultMinutes` ditambahkan di `GET /class-offerings` dan `GET /class-offerings/{id}/meetings`.
- Tanpa migrasi. Tes: `ClassDurationTest` (baru, 2 tes), `MeetingPlanTest` (tambah 1 tes).

### 18/12/2026 · v1.45.1 · Masa berlaku token QR presensi
- Token QR yang sudah dipindai kini berlaku sekitar **1 menit** (sebelumnya 10-15 detik) supaya jeda buka link dan muat halaman tidak membuat scan ditolak. QR di layar dosen tetap berganti tiap 5 detik.
- Tanpa migrasi, tanpa perubahan API selain keterangan masa berlaku di `docs/openapi.yaml`.
- Tes: `AttendanceTest` (tes kedaluwarsa disesuaikan: diterima di detik 50, ditolak di 1 menit 10 detik).

### 18/12/2026 · v1.45.0 · Presensi QR untuk dosen
- Di halaman presensi pertemuan (pertemuan terbuka), Dosen pengampu menekan **Tampilkan QR**. QR berganti tiap **5 detik** dan memuat link `/presensi/scan/{token}`; link juga ditampilkan di bawah QR untuk uji tanpa HP.
- Mahasiswa memindai, login bila perlu (setelah login kembali ke link tadi), lalu langsung tercatat **Hadir** dari akun yang login. Token HMAC berlaku sekitar 10-15 detik, bukan tabel baru.
- Server menolak: token salah atau kedaluwarsa (422), bukan peserta kelas (404), pertemuan belum mulai, ditutup, terkunci, atau dibatalkan (409). Izin, Sakit, dan Alpa dari dosen tidak ditimpa (409). Scan ulang tetap Hadir tanpa data ganda. Tercatat di audit `attendance.scan`.
- Layar dosen menyegarkan centang tiap 5 detik; pilihan manual yang belum disimpan tidak hilang. Presensi manual dan **Semua hadir** tidak berubah.
- API baru `GET /class-meetings/{id}/qr` dan `POST /attendance/scan`; izin baru `attendance.scan` (Mahasiswa).
- Tanpa migrasi. Tes: `AttendanceTest` (tambah 10 tes `test_qr_*`).

### 17/12/2026 · v1.44.0 · Editor teks berformat untuk jawaban tugas
- Mahasiswa menulis jawaban dengan tebal, miring, garis bawah, judul, serta daftar poin dan nomor. Tempelan masuk sebagai teks polos.
- Server membersihkan HTML: hanya tag format dasar, semua atribut dibuang. Log kiriman tetap teks.
- **Migrasi baru:** kolom `assignment_submissions.body_format`; jawaban lama tetap teks polos.
- Tes: `RichTextTest` (baru, 2 tes), `AssignmentSubmissionTest` (tambah 1 tes).

### 17/12/2026 · v1.43.0 · Bobot tugas dan isi nilai komponen
- Tiap tugas punya bobot 1-10 (bawaan 1).
- Di halaman Nilai, **Isi dari nilai tugas** mengisi komponen pilihan dengan jumlah (nilai x bobot) / jumlah bobot. Dosen bisa mengubahnya sebelum disimpan.
- Tidak mengumpulkan pada tugas yang tertutup dihitung 0; yang belum dinilai atau masih terbuka belum dihitung dan ditandai sementara.
- API `GET /class-offerings/{id}/assignment-scores`.
- **Migrasi baru:** kolom `class_assignments.weight`.
- Tes: `AssignmentScoreTest` (baru, 3 tes).

### 17/12/2026 · v1.42.0 · Log kiriman tugas
- Setiap kirim dan kirim ulang tugas tercatat per tugas per Mahasiswa: waktu, tanda Terlambat, teks jawaban, dan nama berkas (teks saja, berkas lama tidak disimpan).
- Hanya Dosen pengampu yang bisa melihat, di `/kelas-saya/{kelas}/pertemuan/{no}/tugas/{tugas}/{mahasiswa}`.
- API `GET /class-assignments/{id}/submissions/{studentId}/log`.
- **Migrasi baru:** tabel `assignment_submission_logs`; pengumpulan lama dicatat sebagai kiriman pertama (versi terakhirnya).
- Tes: `AssignmentSubmissionTest` (tambah 2 tes).

### 17/12/2026 · v1.41.0 · Pengumpulan dan penilaian tugas
- Mahasiswa peserta mengumpulkan teks dan/atau satu berkas (maksimal 5 MB), boleh mengganti sampai tenggat selama belum dinilai.
- Opsi **Boleh terlambat** per tugas; kiriman lewat tenggat diberi tanda Terlambat.
- Dosen pengampu melihat pengumpulan, memberi nilai 0-100 dan feedback; Mahasiswa diberi tahu.
- Tugas yang sudah ada pengumpulannya tidak bisa dihapus.
- API `GET`/`POST /class-assignments/{id}/submission`, `GET /class-assignments/{id}/submissions`, `PUT /assignment-submissions/{id}/grade`, `GET /assignment-submissions/{id}/file`; izin baru `assignment.submit`.
- **Migrasi baru:** tabel `assignment_submissions`.
- Tes: `AssignmentSubmissionTest` (baru, 6 tes).
- Belum: editor teks berformat dan kaitan ke komponen nilai.

### 17/12/2026 · v1.40.0 · Komentar pada materi dan tugas
- Tiap materi dan tugas punya kolom komentar untuk Dosen pengampu dan Mahasiswa peserta (KRS disetujui), maksimal 1000 karakter. Selain mereka 404 (staf 403). Tidak bisa diubah atau dihapus; ikut terhapus bila materi atau tugasnya dihapus; ditutup di periode selesai.
- Notifikasi: komentar Dosen ke peserta, komentar Mahasiswa ke Dosen. Dibatasi 20 kiriman per menit.
- API `GET`/`POST /class-materials/{id}/comments`, respons materi memuat `commentCount`, izin baru `class_material.comment`, audit `class_material.comment` (tanpa isi).
- **Migrasi baru:** tabel `class_comments`.
- Tes: `ClassCommentTest` (baru, 7 tes).

### 17/12/2026 · v1.39.0 · Materi dan tugas terikat pertemuan, pertemuan tidak bisa dibatalkan
- **Pertemuan:** pembatalan dihapus (tombol dan `DELETE /class-meetings/{id}`, kini 405). Pertemuan hanya bisa dipindah. Migrasi mengaktifkan lagi pertemuan yang sebelumnya dibatalkan.
- **Materi dan tugas:** wajib menempel pada pertemuan di kelas yang sama (`meetingId`, 422 bila kosong atau milik kelas lain). Respons memuat `meetingId` dan `meetingNumber`. Form Dosen punya pilihan pertemuan; daftar menampilkan "Pertemuan N".
- **Data lama:** migrasi memindahkan materi dan tugas yang sudah ada ke pertemuan pertama kelasnya. Kelas tanpa jadwal tetap tanpa pertemuan sampai diubah Dosen.
- **Jadwal mingguan:** pertemuan yang sudah punya materi atau tugas tidak ikut dibuang saat jadwal disusun ulang.
- **Tabel terpisah:** tugas pindah ke `class_assignments` (id dan lampiran tetap), disiapkan kolom `allow_late` dan `grade_component_id` yang belum dipakai. API tetap sama; jenis tidak bisa diubah (422).
- **Filter dan rute:** filter pertemuan 1-16, jenis (materi atau tugas), dan kelas (Mahasiswa). Rute per pertemuan `/kelas-saya/{kelas}/pertemuan/{no}/{materi|tugas}` dan `/materi-kelas/{kelas}/pertemuan/{no}/{materi|tugas}`.
- **Migrasi baru:** kolom `meeting_id` pada `class_materials` dan tabel `class_assignments`.
- **CI:** perbaikan gaya Pint (urutan import dan spasi operator) yang membuat CI backend v1.38.0 gagal; tanpa perubahan perilaku. `DemoRamaiSeeder` menyebar materi ke pertemuan 1 sampai 3.
- **Tes:** `ClassMaterialTest` +6, tes pembatalan di `MeetingPlanTest` dan `AttendanceTest` diganti menjadi penolakan.
- Belum ada: komentar (v1.40), pengumpulan dan penilaian tugas (v1.41).

### 17/12/2026 · v1.38.0 · Lampiran berkas materi dan tugas, data demo ramai, perbaikan tes v1.37.0
- **Lampiran berkas:** materi atau tugas kini bisa diberi satu berkas (maksimal 5 MB; pdf, doc, docx, ppt, pptx, xls, xlsx, zip, txt, png, jpg). Jenis diperiksa dari isi berkas, bukan nama; nama di penyimpanan dibuat server (nama asli hanya untuk tampilan dan unduhan); disimpan di disk privat. Hanya Dosen pengampu yang mengunggah, mengganti, atau menghapus; Dosen pengampu dan Mahasiswa peserta (KRS disetujui) mengunduh, selalu sebagai unduhan dengan `nosniff`. Selain itu 404. Berkas lama ikut terhapus saat diganti atau materinya dihapus. Kelas di periode selesai terkunci.
- **API:** `POST`, `DELETE`, `GET /class-materials/{id}/file`; respons materi memuat `file` (nama, ukuran, tipe; tanpa path). Izin baru `class_material.file` (Dosen, Mahasiswa). Audit `class_material.file_upload` dan `.file_delete` tanpa path. **Migrasi baru:** kolom `file_*` pada `class_materials`.
- **Tampilan:** form materi punya pilihan berkas (cek ukuran di klien) dan kotak hapus berkas; daftar Dosen dan Mahasiswa memuat tombol unduh.
- **Data demo ramai:** `DemoRamaiSeeder` (opsional, `php artisan db:seed --class=DemoRamaiSeeder`) menambah 48 mahasiswa (3 nonaktif) dengan KRS berbagai status di kelas periode aktif, tagihan beragam, materi dan tugas di semua kelas, notifikasi, tujuh pengumuman, dan enam kegiatan akademik. Ringkasan di `docs/demo-data.md`. Presensi belum diisi karena pertemuan periode aktif baru mulai Januari 2027.
- **Perbaikan tes v1.37.0:** 10 tes validasi di `ClassMaterialTest` gagal karena memeriksa galat dengan struktur bawaan Laravel; proyek ini memakai `error.details`. Hanya tesnya yang diperbaiki, kode tidak berubah. Empat kegagalan 404 pada satu kali jalan penuh tidak muncul lagi pada jalan ulang; mohon dilaporkan bila muncul kembali.
- Tes: `ClassMaterialTest` +10 tes lampiran (unggah, ganti, hapus, jenis berbahaya, batas 5 MB, unduh, akses, periode terkunci, audit), `DemoRamaiSeederTest` (baru, 7 tes). Lint 21 peringatan lama 0 error, build lulus. **`php artisan test` belum dijalankan dan belum diuji di browser.**
- Belum ada: pengumpulan dan penilaian tugas, lampiran untuk kegiatan pendukung dan tugas akhir.

### 17/12/2026 · v1.37.0 · Materi dan tugas per kelas
- **Dosen:** halaman `/kelas-saya/{kelas}/materi` (ikon buku di Kelas saya) untuk menambah, mengubah, dan menghapus materi atau tugas. Hanya teks dan tautan https; tugas wajib bertenggat (jam WIB), materi tidak boleh. Kelas lain dijawab 404, kelas di periode selesai terkunci, maksimal 200 per kelas.
- **Mahasiswa:** menu Akademik > Materi dan tugas (`/materi-kelas`) menampilkan materi dan tugas dari kelas KRS-disetujui pada periode aktif.
- **Notifikasi:** peserta diberi tahu saat materi atau tugas baru terbit dan saat tenggat tugas berubah (bukan saat judul atau isi saja diubah).
- **API:** `GET` dan `POST /class-offerings/{id}/materials`, `PUT` dan `DELETE /class-materials/{id}`, `GET /materials/mine`. Izin baru `class_material.manage` (Dosen) dan `class_material.mine` (Mahasiswa). Audit `class_material.create`, `.update`, `.delete`. **Migrasi baru:** tabel `class_materials` dengan CHECK jenis dan tenggat hanya untuk tugas. Jalankan `php artisan migrate`.
- **Perubahan kecil:** kolom rekap presensi kelas yang bernama "Ujian" diganti "Kelayakan ujian" agar tidak tertukar dengan kolom penanda UTS/UAS di tabel pertemuan.
- Belum ada: pengumpulan dan penilaian tugas, unggah berkas (lampiran dan bukti), pemblokiran per tugas.
- Tes: `ClassMaterialTest` (baru, 20 tes atau 31 kasus dengan data provider: izin, validasi, tenggat WIB, cakupan Dosen dan Mahasiswa, periode terkunci, notifikasi, audit, field asing, batasan database). Lint 21 peringatan lama 0 error, build lulus. **`php artisan test` belum dijalankan (PHP sandbox 8.3, proyek 8.4) dan belum diuji di browser.**

### 17/12/2026 · v1.36.0 · Penahanan ujian otomatis di rekap kelas, rapikan form audit log
- **Penahanan ujian otomatis:** rekap presensi kelas (`GET /class-offerings/{id}/attendance`) kini memuat per peserta `examAllowed` dan `examBlockReasons`, serta `examBlockedCount`. Peserta ditahan bila kehadiran di bawah 75% (kelas tanpa pertemuan selesai tidak ditahan). Alasan `tagihan` (tagihan periode belum lunas dan tanpa dispensasi, aturan yang sama dengan kartu ujian) hanya dihitung dan terlihat untuk Staf Akademik dan Staf Prodi yang memang boleh melihat status tagihan; Dosen dan Admin hanya melihat alasan presensi. Kartu ujian mahasiswa sudah menolak kelas di bawah batas sejak sebelumnya, jadi aturannya kini sama di kedua sisi.
- **Tampilan:** halaman Presensi kelas menampilkan badge "Ditahan: presensi di bawah 75%" dan jumlah yang ditahan.
- **Perbaikan tampilan Audit log:** form filter tidak lagi menyempit (kelas `.toolbar` dibatasi 480 px sehingga input dan label terhimpit). Kini grid kolom sama lebar dengan tombol sejajar (`.filter-grid`).
- Tanpa migrasi, tanpa izin baru. Tes: 3 tambahan di `CampusServicesTest` (ditahan karena presensi, tanpa pertemuan selesai tidak ditahan, tagihan hanya terlihat staf yang berhak). Lint 21 peringatan lama 0 error, build lulus. **`php artisan test` belum dijalankan dan belum diuji di browser.**
- Belum dikerjakan: materi dan tugas per kelas, unggah berkas bukti.

### 17/12/2026 · v1.35.1 · Perbaikan tes daftar kelas Dosen
- Tes `test_dosen_melihat_kelas_yang_diampunya_lewat_filter_dosen` salah mengira `dosen01` sudah punya kelas; di lingkungan tes seeder hanya membuat akun inti. Kini tes membuat dua kelas (milik `dosen01` dan dosen lain) dan memastikan filter `lecturerId` hanya mengembalikan milik `dosen01`. Tanpa perubahan kode aplikasi.
- Hasil lokal sebelum perbaikan: 821 lulus, 1 gagal (tes ini).

### 17/12/2026 · v1.35.0 · Halaman Audit log Admin dan menu Kelas saya Dosen
- **Audit log (Admin):** halaman baru `/admin/audit-log` (menu Administrasi > Audit log), hanya baca. Filter aksi, pelaku, jenis objek, dan rentang tanggal; baris bisa dibuka untuk melihat alasan, IP, nilai lama, dan nilai baru. Waktu ditampilkan WIB.
- **API:** `GET /audit-logs` menambah filter `objectType`, `actor` (sebagian username, tidak peka huruf besar kecil), `from` dan `to` (hari WIB, `to` tidak boleh sebelum `from`). Izin tetap `audit.read` (Admin saja). Tanpa migrasi, tanpa izin baru.
- **Kelas saya (Dosen):** menu tidak lagi "Segera hadir". Halaman `/kelas-saya` menampilkan kelas yang diampu per periode (terisi/kuota, jadwal) dengan pintasan ke presensi, nilai, dan jadwal. Memakai API yang sudah ada (`GET /class-offerings?lecturerId=`). **Materi dan tugas per kelas belum dibangun**, begitu juga unggah berkas bukti dan pemblokiran ujian otomatis (presensi di bawah 75%).
- Tes: `AuditLogFilterTest` (baru, 7: filter objek, pelaku, wildcard, tanggal WIB, validasi tanggal, izin, daftar kelas Dosen). Lint 21 peringatan lama 0 error, build lulus. **`php artisan test` belum dijalankan** (sandbox hanya PHP 8.3, lock file butuh 8.4) dan belum diuji di browser.

### 10:29 17/12/2026 · v1.34.3 · Panduan demo masuk repo
- Panduan demo di `docs/panduan-demo/`, beserta tes `DemoGuideTest` dan penyesuaian `docs/README.md` serta `docs/demo-data.md`.
- Disusun sebelum v1.34.2 tetapi belum ikut di-commit. Tanpa migrasi, tanpa perubahan API atau frontend. Belum diuji ulang terhadap v1.34.2.

### 10:09 17/12/2026 · v1.34.2 · Antrean beranda lengkap dan zona waktu jendela periode
- **Perbaikan beranda:** pengajuan yudisium memunculkan notifikasi Staf Akademik tetapi tidak tampil di kotak "Perlu tindakan". Antrean lain yang juga terlewat ditambahkan:
  - Staf Akademik: yudisium, biodata, aktivitas, kegiatan pendukung.
  - Staf Prodi: KRS tahap 2, koreksi nilai, proposal tugas akhir, sidang menunggu hasil, aktivitas, kegiatan pendukung (prodinya saja).
  - Dosen: KRS mahasiswa bimbingan.
- **Perbaikan zona waktu:** jendela KRS demo disimpan sebagai jam WIB padahal dibaca sebagai UTC, sehingga buka dan tutup terlambat 7 jam. Seeder kini mengonversi ke UTC, begitu juga API periode bila klien mengirim offset.
- **Perbaikan form periode:** membuka lalu menyimpan periode menggeser semua jam mundur 7 jam. Input kini menampilkan jam perangkat; "Kuliah mulai" dan "Kuliah selesai" menjadi input tanggal.
- Tanpa migrasi. Database demo yang sudah ada: `php artisan db:seed --class=MasterDataSeeder`. Jendela yang pernah disimpan lewat form perlu diperiksa ulang.
- Tes: `DashboardTasksTest` (baru, 5) dan `PeriodTimezoneTest` (baru, 2). Sandbox PHP 8.5, PostgreSQL 16: 799 lulus, 11 gagal (`ProfileTest`, ekstensi GD tidak ada di sandbox). Pint bersih, lint 21 peringatan lama 0 error, build lulus. **Belum diuji di browser.**

### 05:10 17/12/2026 · v1.34.1 · Data demo tugas akhir dan yudisium, dokumen demo dirapikan
- **Data demo baru** (`DemoGraduationSeeder`, dipanggil dari `DemoSeeder`): `mahasiswa09` sampai `mahasiswa13` (TI, angkatan 2023, Dosen PA `dosen03`) dengan riwayat nilai terkunci enam semester dan KRS disetujui per semester. `mahasiswa09` siap yudisium dan belum mengajukan (144 SKS, TA lulus, poin 11, tagihan lunas); `mahasiswa13` sudah mengajukan yudisium dan menunggu Staf Akademik; `mahasiswa10` sidang sudah lewat dan menunggu hasil; `mahasiswa11` proposal diajukan; `mahasiswa12` proposal disetujui dengan pembimbing dan catatan bimbingan. Penguji tidak sama dengan pembimbing. Semua lolos syarat server (100 SKS untuk proposal; 144 SKS, IPK 2,00, poin 10 untuk yudisium), jadi alurnya bisa dijalankan sungguhan di browser tanpa mengisi dari nol.
- **Mata kuliah pilihan pengisi** `IFP01` sampai `IFP31` (kelas periode lampau tanpa jadwal) dibuat hanya agar SKS riwayat mencukupi; tidak masuk kurikulum, jadi tidak muncul di pilihan KRS. `mahasiswa01` sampai `mahasiswa08` tidak berubah.
- **Pindah akun demo:** lima akun baru ditambahkan ke `config/demo.php` (daftar menjadi 25).
- **Dokumen:** `docs/demo-data.md` memuat skenario tugas akhir, yudisium, registrasi ulang, dan QRIS demo; baris yang usang diperbaiki (mahasiswa tidak lagi menarik atau membatalkan KRS sejak v1.33.0, kini Staf Akademik yang membatalkan). `docs/domain.md` dan `docs/README.md` tidak lagi menyebut registrasi ulang hanya draf, karena versi ringan sudah ada sejak v1.34.0.
- Tanpa migrasi, tanpa perubahan API atau frontend. Database demo yang sudah ada: `php artisan migrate:fresh --seed` (atau `php artisan db:seed --class=DemoSeeder`, aman diulang).
- Tes: `DemoGraduationSeedTest` (baru, 13: idempoten, SKS dan IPK, riwayat KRS, status TA dan penugasan, alur setuju, jadwal, dan hasil sidang lewat API, yudisium diajukan, diputuskan, dan ditolak, registrasi Terdaftar); `DemoSwitchTest` disesuaikan menjadi 25 akun. Belum diuji tim.

### 04:23 17/12/2026 · v1.34.0 · Registrasi ulang ringan dan QRIS demo
- **Registrasi ulang:** tanpa tombol daftar ulang. Status periode aktif dihitung server: `terdaftar` (tagihan lunas atau dispensasi), `cuti`, atau `belum`. Pembayaran yang dibalik langsung mengubah status.
- **Staf Akademik:** halaman `Akademik → Registrasi ulang` (default yang belum terdaftar, filter status dan prodi, cari), tanpa nominal. API `GET /registration`, izin baru `registration.read`.
- **Mahasiswa:** status registrasi tampil di Tagihan saya (`GET /registration/mine`).
- **QRIS demo:** tombol "Bayar dengan QRIS (demo)" pada tagihan yang belum lunas (`GET /billing/mine/{id}/qris`). QR berisi teks bertanda DEMO, bukan format QRIS, jadi tidak bisa dibayar dan tidak mengubah tagihan.
- Tanpa migrasi. Tes: `RegistrationTest` (baru, 6). PHP 8.5, PostgreSQL 16: 780 lulus, 11 gagal (`ProfileTest`, ekstensi GD tidak ada di sandbox). Pint bersih, lint 21 peringatan lama 0 error, build lulus. Dicoba di Chromium pada data demo: modal QRIS (QR terbaca pemindai) dan halaman Registrasi ulang. Belum diuji tim.

### 04:23 17/12/2026 · v1.33.1 · Notifikasi cuti menyebut pembatalan KRS
- Notifikasi cuti yang disetujui Dekan kini menyebut bahwa KRS semester itu ikut dibatalkan, hanya bila memang ada KRS yang dibatalkan.
- Tes: 1 tambahan dan 1 diperluas di `StatusSemesterTest`.

### 01:00 17/12/2026 · v1.33.0 · Mahasiswa tidak bisa membatalkan KRS
- **Aturan baru:** KRS yang sudah diajukan tidak bisa ditarik atau dibatalkan mahasiswa. Endpoint `/krs/mine/withdraw`, `/krs/mine/cancel`, izin `krs.cancel`, dan tombolnya dihapus. Konfirmasi saat mengajukan mengingatkan hal ini.
- **Staf Akademik:** tombol "Batalkan KRS" (`POST /krs/{id}/cancel`, alasan wajib) untuk KRS diajukan, disetujui_pa, atau disetujui pada periode aktif. Ditolak bila sudah ada nilai.
- **Cuti:** pengajuan cuti tidak lagi ditolak karena KRS aktif. Saat Dekan menyetujui, KRS periode itu dibatalkan otomatis; bila sudah ada nilai, persetujuan ditolak (409 `krs_in_use`). Kehadiran yang sudah tercatat tidak dihapus.
- Tanpa migrasi. Tes KRS, override, dan status semester disesuaikan. Sandbox PHP 8.4, PostgreSQL 16: 773 lulus, 11 gagal (`ProfileTest`, ekstensi GD tidak ada, sama dengan sebelumnya). Pint bersih, lint 21 peringatan lama 0 error, build lulus. **Belum diuji di browser.**

### 23:30 16/12/2026 · v1.32.0 · Jadwal seluruh akademik untuk Staf Akademik
- **Halaman baru** `Akademik → Jadwal akademik`: seluruh pertemuan lintas prodi per minggu pada periode aktif, filter prodi, hari, ruang, dan dosen. Nama mata kuliah menuju halaman kelas untuk mengganti jadwal.
- **Penanda bentrok:** ruang atau dosen sama pada waktu beririsan. Dihitung dari semua kelas, jadi tetap terlihat saat difilter. Ada jumlah bentrok seperiode dan pilihan "Hanya bentrok".
- API baru `GET /schedule/academic`, izin `schedule.academic.read` (hanya Staf Akademik). Hanya membaca, tanpa migrasi.
- Tes: `AcademicScheduleTest` (baru, 5). Sandbox PHP 8.4, PostgreSQL 16: 773 lulus, 11 gagal (`ProfileTest`, ekstensi GD tidak ada, sama dengan sebelumnya). Pint bersih, lint 21 peringatan lama 0 error, build lulus. **Belum diuji di browser.**

### 23:00 16/12/2026 · v1.31.1 · Presensi mahasiswa langsung terbarui, notifikasi dan peringatan bentrok
- **Perbaikan:** presensi yang sudah disimpan dosen tidak muncul di halaman mahasiswa sampai pertemuan ditutup atau jam kuliah lewat. Kini catatan langsung tampil (diberi tanda "berlangsung") dan ikut dihitung di rekap, beranda, kartu ujian, dan laporan. Mahasiswa yang belum dicatat tidak dihitung alpa sebelum pertemuan selesai. Halaman memuat ulang saat tab dibuka kembali.
- **Notifikasi:** mahasiswa kelas diberi tahu saat pertemuan diganti jadwalnya atau dibatalkan, dan saat jadwal mingguan berubah. Dosen pengampu diberi tahu bila staf yang mengganti.
- **Bentrok:** perubahan tetap jalan; mahasiswa yang bentrok dengan kelas lain di KRS-nya mendapat peringatan di notifikasi, kalender, dan detail pertemuan (`conflictWith`), Staf Akademik diberi tahu, dan pengubah melihat jumlahnya (`studentConflicts`).
- **Jadwal mingguan:** menyimpan jadwal yang menimpa pertemuan pindahan kelas lain (ruang atau dosen sama) ditolak 422.
- Tanpa migrasi. Tes: tambahan 4 di `MeetingPlanTest`. Sandbox PHP 8.4, PostgreSQL 16: 768 lulus, 11 gagal (`ProfileTest`, ekstensi GD tidak ada, sama dengan sebelumnya). Pint bersih, lint 21 peringatan lama 0 error, build lulus. **Belum diuji di browser.**

### 22:00 16/12/2026 · v1.31.0 · Pertemuan 1-16 terjadwal dan ganti jadwal per pertemuan
- **Pertemuan otomatis:** pertemuan 1 sampai 16 dibuat dari slot jadwal kelas (mulai `class_start_at`, libur dilewati). Dibuat saat jadwal disimpan, saat daftar pertemuan dibuka, atau lewat `php artisan meetings:generate` (opsi `--dry-run`). Jadwal mingguan hanya patokan awal.
- **Ganti jadwal per pertemuan:** tombol di tiap baris halaman presensi kelas (tanggal, jam, ruang). Pertemuan lain tidak bergeser; nomor tidak harus urut waktu. Dosen pengampu, Staf Akademik, dan Staf Prodi prodinya (izin baru `attendance.reschedule`); staf hanya selama belum ada presensi. Bentrok dicek berdasarkan dosen dan ruang.
- **UTS dan UAS:** penanda, awalnya pertemuan 8 dan 16, bisa dipindah (`PATCH /class-meetings/{id}/exam`).
- **Perubahan perilaku:** pertemuan terjadwal yang lewat tanpa presensi berstatus `terlewat` dan tidak dihitung alpa. Membatalkan pertemuan terjadwal hanya menandainya `dibatalkan` (nomor 1-16 tetap). Tombol slot membuka pertemuan terjadwal hari itu, bukan membuat baru.
- Kalender pembelajaran, detail pertemuan, dan pengingat kuliah mengikuti tanggal, jam, dan ruang hasil pindahan; pertemuan batal tidak diingatkan.
- Data lama: pertemuan yang sudah ada tidak diubah. Migrasi `add_plan_to_class_meetings` (tujuh kolom di `class_meetings`).
- Belum ada (v1.31.1): notifikasi ke mahasiswa saat jadwal diganti dan peringatan bentrok dengan kelas lain di KRS mahasiswa. Menyimpan jadwal mingguan juga belum memeriksa pertemuan kelas lain yang sudah dipindah.
- Tes: `MeetingPlanTest` (baru, 15); satu tes izin di `AttendanceTest` disesuaikan karena staf kini boleh mengganti jadwal. Uji mutasi empat kerusakan sengaja membuat tes gagal. Sandbox PHP 8.4, PostgreSQL 16: 764 lulus, 11 gagal (`ProfileTest`, ekstensi GD tidak ada, sama dengan sebelum perubahan). Pint bersih, lint 21 peringatan lama 0 error, build lulus. **Belum diuji di browser.**

### 20:00 16/12/2026 · v1.30.4 · KRS menunggu keputusan milik mahasiswa nonaktif
- **Celah yang ditutup:** KRS yang sedang `diajukan` atau `disetujui_pa` tetap hidup setelah mahasiswanya dinonaktifkan. Kursi kelas tertahan selamanya, Dosen PA sudah tidak berwenang (penugasan diakhiri) sehingga KRS macet, dan Staf Prodi masih bisa menyetujuinya menjadi `disetujui` untuk akun yang sudah nonaktif.
- **Otomatis saat nonaktif:** menonaktifkan akun mahasiswa (Admin), mengganti rolenya, berhenti studi yang disetujui Dekan, dan yudisium yang disetujui kini menarik KRS yang menunggu menjadi `draf`, melepas kursi, dan membersihkan keputusan tahap sebelumnya. Audit baru `krs.auto_withdraw` (pelaku, status asal, alasan "Akun mahasiswa tidak aktif"), tampil di riwayat KRS. KRS `disetujui`, `draf`, dan `ditolak` tidak diubah.
- **Penjaga di server:** keputusan Dosen PA atau Staf Prodi atas KRS mahasiswa nonaktif dijawab 409 `student_inactive` (setelah pemeriksaan cakupan, jadi pihak di luar cakupan tetap 404). Antrean `needsAction` tidak memuat mahasiswa nonaktif. Staf Akademik tidak bisa menambah kelas lewat override ke KRS mahasiswa nonaktif (409 `student_inactive`); melepas kelas tetap boleh supaya kursi bisa dibersihkan.
- **Data lama:** `php artisan krs:withdraw-inactive` (opsi `--dry-run`) menarik KRS menunggu milik akun yang sudah nonaktif sebelum versi ini, aman diulang, audit dengan pelaku `system`. Jalankan `--dry-run` dulu di database yang sudah berisi data. Tanpa migrasi.
- Dokumen: `openapi.yaml`, `rbac.md`, `domain.md`. Tidak ada perubahan frontend.
- Tes: `KrsInactiveStudentTest` (baru, 16 tes: penarikan per status, kursi, audit dan riwayat, ganti role, berhenti studi, data lama 409 dan 404, antrean, override, perintah pembersih, aktif kembali). Uji mutasi empat kerusakan sengaja (penjaga keputusan dicopot, penarikan saat nonaktif dicopot, kursi tidak dilepas, filter antrean dicopot) membuat tes gagal. Jalur yudisium memakai pembantu yang sama tetapi belum punya tes sendiri. Belum diuji di browser.

### 19:00 16/12/2026 · v1.30.3 · Riwayat KRS per semester dan formulir EDOM
- **Perbaikan EDOM:** menekan "Isi" membuat halaman putih kosong (`data.questions.map is not a function`) karena pertanyaan dikirim sebagai objek. `GET /evaluations/mine` kini mengirim `questions` sebagai daftar `{key, text}`. Bug ada sejak v1.27.0.
- **Riwayat KRS:** halaman kini menampilkan KRS semua semester beserta mata kuliah, SKS, dosen, dan status, lewat `GET /krs/mine/semesters`. Sebelumnya hanya catatan perubahan periode aktif (tetap ada di bagian bawah).
- **Data demo:** `DemoSeeder` membuat KRS disetujui untuk setiap semester lampau yang sudah bernilai. Database demo yang sudah ada: `php artisan db:seed --class=DemoSeeder`. Tanpa migrasi.
- Tes: `KrsHistoryTest` (baru, 2), tambahan di `EvaluationTest` (1) dan `DemoSeedTest` (1).

### 17:00 16/12/2026 · v1.30.2 · EDOM hanya untuk KRS periode aktif yang disetujui
- **Perbaikan:** halaman Evaluasi dosen hanya memuat kelas di KRS periode aktif. Sebelumnya kelas dari semua periode dan semua kelas yang sudah bernilai ikut muncul.
- **Syarat KRS:** kuesioner baru bisa dibuka dan diisi setelah KRS berstatus `disetujui` (tahap Dosen PA dan Staf Prodi selesai). Selain itu halaman menampilkan peringatan, dan pengiriman dijawab 409 `krs_not_approved`. Kelas di luar KRS periode aktif dijawab 404.
- **Perubahan perilaku:** nilai yang tertahan karena EDOM kini hanya nilai kelas periode aktif. Nilai periode lalu terbuka di KHS dan transkrip walau EDOM-nya belum diisi, dan tidak lagi menahan surat keterangan nilai.
- `GET /evaluations/mine` menambah `krsStatus`. Aturan dipusatkan di `app/Support/EvaluationRules.php`. Tanpa migrasi.
- Tes: `EvaluationTest` ditambah 3 tes (KRS belum disetujui, periode lalu, tanpa periode aktif). Belum diuji di browser.

### 15:30 16/12/2026 · v1.30.1 · Pencabutan surat dan kode untuk surat lama
- **Cabut surat:** tombol Cabut di halaman Pengajuan surat (hanya Staf Akademik), `POST /letters/{id}/revoke` dengan alasan wajib 5 sampai 300 karakter. Hanya surat berstatus selesai atau diambil yang belum dicabut; status surat tidak berubah, pencabutan ditandai terpisah (`revokedAt`, `revokedReason` hanya untuk staf). Izin baru `letter.revoke`, audit `letter.revoke`, mahasiswa diberi notifikasi tanpa alasan. Tidak bisa dibatalkan.
- **Dampak pencabutan:** halaman verifikasi QR menjawab **Dicabut** (hanya nomor, jenis, tanggal terbit, tanggal pencabutan; tanpa alasan dan tanpa data pemohon, tetap "dicabut" walau isi diubah di database); templat cetak untuk mahasiswa dan staf dijawab 409 `revoked`; perubahan status (mis. tandai diambil) ditolak 409. Tombol Proses dan Cetak disembunyikan untuk surat dicabut, penanda "Dicabut" muncul di daftar mahasiswa dan staf serta ekspor CSV.
- **Surat lama:** `php artisan letters:sign-existing` (opsi `--dry-run`) memberi kode dan tanda tangan pada surat sebelum v1.30.0 yang isinya sudah dibekukan. Surat tanpa isi beku (isinya akan dibangun dari data sekarang, bukan yang dulu dicetak) dan surat dicabut dilewati dan dilaporkan jumlahnya. Aman diulang, butuh kunci (`letters:keygen`), audit `letter.sign` dengan pelaku `system`. Surat yang sudah tercetak tidak berubah; QR muncul saat dicetak ulang.
- Migrasi `letters_revocation`: tiga kolom nullable di `letter_requests` (`revoked_at`, `revoked_reason`, `revoked_by`).
- Dokumen: `docs/letters-signing.md` (bagian mencabut dan surat lama), `openapi.yaml`, `rbac.md`, `stride.md`.
- Diuji (sandbox, PHP 8.3, PostgreSQL 16): `LetterRevokeTest` 12 tes lulus (127 assertion). Uji mutasi lima kerusakan sengaja (Staf Prodi ikut boleh, status tidak dicek, cetak dicabut terbuka, perintah menyentuh surat dicabut, alasan bocor di halaman publik) membuat tes gagal; satu yang awalnya lolos diperkuat lewat hitungan `--dry-run`. Tes matriks izin otomatis mencakup `letter.revoke`. Seluruh suite 737 tes: 727 lulus, 10 gagal; 10 itu sama dengan yang gagal sebelum perubahan (galat parameter PDO pada tes pencarian di PHP 8.3 sandbox) dan seharusnya lulus di lokal PHP 8.4. Pint tanpa temuan; `npm run lint` 21 peringatan lama, 0 error; `npm run build` lulus. **Belum diuji di browser.**

### 11:00 16/12/2026 · v1.30.0 · QR verifikasi dan tanda tangan digital pada surat
- Surat yang terbit kini memuat QR. Dipindai, QR membuka halaman publik `/verifikasi/:code` (tanpa login) yang menyatakan **Sah**, **Tidak sah**, atau tidak ditemukan. Tanda tangan manual pada hasil cetak tetap ada, ditambah keterangan "ditandatangani secara elektronik", tautan, dan nama pejabat bila `LETTER_SIGNER_NAME` diisi.
- Saat "Selesai dan beri nomor", server menghitung `content_hash` (SHA-256 atas isi beku) dan menandatangani nomor, waktu terbit, hash, kode, dan id kunci dengan Ed25519 (ekstensi `sodium` bawaan PHP, tanpa paket Composer baru). Kode verifikasi acak 128 bit. Audit baru `letter.sign` (pelaku, id kunci, hash; tanpa rahasia).
- `GET /api/v1/public/letters/verify/{code}`: publik, hanya baca, 30 per menit per IP, `noindex` dan `no-store`. Menampilkan nomor, jenis, tanggal terbit, penanda tangan, serta nama dan NIM pemohon yang disamarkan (`B*** S***`, `2023****45`); tanpa isi surat, keperluan, prodi, nilai, id, hash, atau tanda tangan. Kode salah, format salah, dan surat yang tidak terbit dijawab 404 yang sama persis. Isi, nomor, tanggal, atau tanda tangan yang diubah terdeteksi sebagai "tidak sah".
- Kunci: `php artisan letters:keygen` mencetak `LETTER_SIGNING_KEY_ID` dan `LETTER_SIGNING_KEY` untuk `backend/.env` (lihat `docs/letters-signing.md`, termasuk rotasi lewat `LETTER_OLD_PUBLIC_KEYS`). Di lokal dan tes kunci diturunkan dari `APP_KEY` supaya QR bisa dicoba. **Di server wajib diisi; tanpa kunci surat tetap terbit tanpa QR.** `LETTER_VERIFY_URL` (bawaan `FRONTEND_URL`) menentukan alamat di QR dan tidak bisa diubah pada surat yang sudah tercetak: tetapkan sebelum menerbitkan surat sungguhan.
- Migrasi `letters_digital_signature`: tujuh kolom nullable di `letter_requests` (`verify_code` unik, `content_hash`, `signature`, `signature_key_id`, `signed_at`, `verify_count`, `last_verified_at`). Surat lama tidak berubah, tetap bisa dicetak tanpa QR (`data.verification` bernilai `null`).
- Frontend: komponen `QrCode` (SVG tanpa `innerHTML`, pustaka `qrcode-generator` 2.0.4, MIT, tanpa dependensi), halaman `LetterVerifyPage`, blok QR di templat cetak, rute publik di luar `RequireAuth`.
- Batas: ini bukti keaslian internal, **bukan tanda tangan elektronik tersertifikasi** (BSrE, Privy, VIDA). Pencabutan surat dan pemberian kode untuk surat lama dijadwalkan di v1.30.1.
- Dokumen: `docs/letters-signing.md` (baru), `openapi.yaml`, `rbac.md`, `stride.md`, `.env.example`, `docs/README.md`.
- Diuji (sandbox, PHP 8.3, PostgreSQL 16): `LetterSignatureTest` 19 tes lulus (198 assertion): kode unik dan tanda tangan sah, halaman publik tanpa login dan data tersamar, 404 identik, deteksi perubahan isi/nomor/tanggal/tanda tangan, rotasi kunci, tanpa kunci, audit tanpa rahasia, hanya GET dan 429, `letters:keygen`. Uji mutasi (cek hash, cek tanda tangan, filter status, penyamaran nama dilepas satu per satu) membuat tes gagal. `RouteAccessTest`, `AuthorizationTest`, dan `LetterTest` lulus. Seluruh suite 725 tes: 715 lulus, 10 gagal; 10 itu gagal juga pada kode sebelum perubahan di sandbox ini (galat parameter PDO pada tes pencarian di PHP 8.3, bukan kode baru) dan seharusnya lulus di lokal PHP 8.4. Pint tanpa temuan. `npm run lint` 21 peringatan lama, 0 error; `npm run build` lulus. QR dari pustaka terbaca pemindai (OpenCV). **Belum diuji di browser dan dari ponsel.**

### 09:30 16/12/2026 · v1.29.1 · Pengaman lingkungan tes dan perbaikan tes pindah akun demo
- Penyebab 300 tes gagal di lokal: `php artisan config:cache` sempat dijalankan, sehingga config ter-cache dan nilai `phpunit.xml` diabaikan. Tes berjalan di database pengembangan `sia` (bukan `sia_test`) dan membaca `.env` (termasuk `DEMO_ACCOUNT_SWITCH=true`). Bukan bug kode produksi. Pemulihan: `php artisan config:clear`, lalu `php artisan migrate:fresh --seed` bila data demo `sia` ikut berubah.
- `phpunit.xml`: `DEMO_ACCOUNT_SWITCH=false` dikunci untuk tes, sehingga `.env` lokal yang bernilai `true` tidak lagi memengaruhi tes.
- `DemoSwitchTest`: tes bawaan-mati tidak lagi bergantung pada `.env`; bawaan `false` diperiksa dari berkas `config/demo.php`, lalu config dipaksa `false` untuk menguji jawaban 404.
- Tes baru `TestEnvironmentGuardTest` (3 tes, tanpa menyentuh database): config tidak ter-cache, database tes berakhiran `_test`, lingkungan `testing` dengan pindah akun demo mati. Gagal dengan pesan yang menyebut perbaikannya.
- Catatan operasional: jangan menjalankan `config:cache` di mesin yang juga dipakai menjalankan tes. Di server demo boleh, lalu `config:clear` sebelum tes.
- Tanpa perubahan kode produksi. Diuji: belum dijalankan (sandbox tanpa PHP), jalankan `php artisan test` di lokal. Belum diuji di browser.

### 14:00 12/12/2026 · v1.29.0 · Pindah akun demo (fitur sementara)
- Ikon pindah akun di topbar (sebelah lonceng) untuk berpindah antar 20 akun demo tanpa login ulang. Berguna untuk demo di server production.
- Pengaman: mati bawaan (`DEMO_ACCOUNT_SWITCH=false`, jawabannya 404), daftar putih akun demo di `config/demo.php` untuk pemanggil dan tujuan, sesi akun asal dicabut, audit `demo.switch`, dibatasi 30 per menit.
- Kode terpisah dan mudah dihapus: `DemoSwitchController`, `config/demo.php`, `DemoSwitcher.jsx`, `DemoSwitchTest`, tiga baris rute, satu baris di `AppShell`. Cara menyalakan, mematikan, dan menghapus ada di `docs/demo-switch.md`.
- Dua rute baru dikecualikan dari tes matriks izin (`LOGIN_ONLY`) karena sengaja tanpa izin khusus.
- Diuji: 10 tes baru di `DemoSwitchTest`, termasuk pencabutan sesi dengan token sungguhan. Belum diuji di browser.

### 13:00 12/12/2026 · v1.28.0 · Modul surat dilengkapi
- Templat surat untuk dicetak lewat dialog cetak browser (seperti KHS): kop, nomor, identitas, isi per jenis, kolom tanda tangan manual. Isi dibekukan saat surat diterbitkan sehingga cetak ulang sama. `GET /letters/mine/{id}/document` (mahasiswa) dan `GET /letters/{id}/document` (staf), hanya untuk status selesai atau diambil.
- Perbaikan bug nomor surat: urutan kini dari nomor tertinggi pada tahun itu, bukan jumlah surat menurut `decided_at` (yang berubah saat ditandai diambil dan bisa membuat nomor bentrok).
- Mahasiswa bisa membatalkan pengajuan yang masih diproses (`POST /letters/{id}/cancel`, status baru `dibatalkan`, audit `letter.cancel`).
- Kelayakan dicek server saat mengajukan dan saat diterbitkan: aktif kuliah butuh KRS periode aktif disetujui dan tidak cuti; keterangan nilai butuh nilai dan EDOM terisi. Alasan ditampilkan di form.
- Isian tambahan: jumlah salinan (1 sampai 5) dan, untuk pengantar magang atau KP, instansi, alamat, dan rencana tanggal.
- Staf Prodi kini memproses jenis surat yang ditandai wewenang prodi (bawaan: pengantar magang dan keterangan nilai) untuk mahasiswa prodinya, dengan notifikasi dan tugas di beranda. Izin baru `letter.read` dan `letter.types`. Admin kini hanya membaca daftar surat (tidak lagi memutuskan); ini perubahan perilaku.
- SLA: daftar staf memuat `waitingDays` dan `overdue` (bawaan 3 hari, env `LETTER_SLA_DAYS`), yang diproses diurutkan terlama dulu. Filter jenis, tanggal, terlambat, dan ekspor CSV rekap dari filter aktif.
- Jenis surat kini dari tabel `letter_types` (dikelola Staf Akademik: tambah, ubah nama, aktif, wewenang prodi). Jenis tambahan memakai templat umum. Migrasi `2026_12_12_500000_letters_v2`.
- Belum dikerjakan: QR atau tanda tangan digital pada surat (butuh keputusan endpoint verifikasi publik dan penyimpanan berkas). Kota dan penandatangan pada kop diatur lewat env `LETTER_CITY`, `LETTER_SIGNER_TITLE`.
- Diuji: 693 tes lulus (21 baru di `LetterTest`), Pint lulus, build frontend sukses. Belum diuji di browser.

### 12:00 12/12/2026 · v1.27.2 · Tes pengaman data demo dan perbaikan dokumen demo
- Tes baru `DemoSeedTest` (tanpa perubahan kode produksi): seeder demo idempoten, prodi dan angkatan, Dosen PA dan Kaprodi (BR-16), status KRS, kursi terpakai, tagihan dan blokir KRS, pembalikan pembayaran mahasiswa01, riwayat nilai (IPK mahasiswa04, mengulang mahasiswa02), jadwal satu slot tanpa bentrok, dan cakupan Staf Prodi.
- `docs/demo-data.md`: mahasiswa07 berprodi SI (sesuai `DemoSeeder` dan Dosen PA dosen05), sebelumnya tertulis TI. Akibatnya Staf Prodi SI melihat mahasiswa07 dan mahasiswa08.
- Status: belum diuji tim di lokal atau CI.

### 08:30 12/12/2026 · v1.27.0 · Layanan mahasiswa: beranda, pengumuman, surat, cetak, konsultasi PA, status semester, EDOM, biodata, SKPI, kegiatan pendukung, tugas akhir, yudisium, role Dekan (STRIDE T-01, I-01, E-01, E-02, R-01)
- Role baru `dekan` (akun demo `dekan`). Seluruh frontend dan backend modul di bawah dibangun sekaligus; tidak lewat PR, langsung ke `main` atas permintaan tim.
- Beranda per role (`GET /dashboard`): tugas yang menunggu, jadwal hari ini, pengumuman, ringkasan mahasiswa (KRS, IPK, tagihan, presensi rendah, EDOM tertunda).
- Pengumuman (`/announcements`, tulis Staf Akademik, Admin, Pimpinan; notifikasi ke sasaran). Pengajuan surat (`/letters`, nomor `NNN/SKET/ITI/MM/YYYY` dengan kunci advisory transaksi, maks 3 terbuka).
- Cetak PDF lewat dialog cetak browser (stylesheet cetak): kartu ujian UTS/UAS (`GET /exam-card/mine`), KHS, transkrip, SKPI.
- Konsultasi Dosen PA (`/advisory/*`), riwayat perubahan KRS (`/krs/mine/history`, `/krs/{id}/history`).
- Status semester (`/status-requests/*`): cuti (maks 2) dan berhenti studi, Dosen PA lalu Dekan. Cuti disetujui memblokir simpan dan ajuan KRS (409 `on_leave`) dan melewati tagihan; berhenti studi menonaktifkan akun.
- EDOM (`/evaluations/*`, `GET /class-offerings/{id}/evaluation`): nilai terkunci tertahan di `GET /grades/mine` sampai kuesioner diisi; hasil agregat bila minimal 3 responden (anonim).
- Biodata bertab dengan log (`/biodata/*`, NIK terenkripsi, tersamar, perubahan membatalkan valid), aktivitas dan prestasi (`/activities/*`, `/skpi/*`, poin dari server), kegiatan pendukung KKN/KP/PKL/PKM (`/support-activities/*`), tugas akhir (`/final-project*`, `/final-projects/*`), yudisium (`/graduation*`, persetujuan menonaktifkan akun).
- Migrasi baru: `2026_12_12_100000` sampai `400000`. Konfigurasi baru: `config/edom.php`, `config/activities.php`, `config/graduation.php`.
- Asumsi (perlu disetujui tim): cetak PDF memakai dialog cetak browser, tanpa paket PHP baru; presensi minimal 75% untuk kartu ujian; cuti maksimal 2 semester; Dekan satu untuk seluruh fakultas dan melihat semua prodi; nilai tertahan (EDOM) hanya di tampilan mahasiswa, aturan server tetap memakai data penuh; ambang EDOM 3 responden; konsultasi berlanjut ke Dosen PA baru; yudisium menonaktifkan akun (status `nonaktif`, kelulusan tercatat di pengajuan); batas SKS yudisium 144, IPK 2,00, poin aktivitas 10, SKS proposal TA 100 (ubah di `config/*.php`); Admin tanpa akses biodata; tanpa unggah berkas bukti (aktivitas, kegiatan) karena belum ada penyimpanan berkas aman; tanpa tugas dan materi per kelas, forum kelas, atau registrasi ulang penuh.
- Perubahan tes lama: `GradeTest` (asersi `/grades/mine` memakai `isiEdom()`). Tes baru: `CampusServicesTest`, `AdvisoryAndHistoryTest`, `StatusSemesterTest`, `EvaluationTest`, `StudentRecordsTest`.
- Sandbox: 661 tes lulus (5523 assertion), Pint bersih, oxlint tanpa error, build frontend berhasil, OpenAPI valid (132 path, tanpa `$ref` rusak), `migrate:fresh --seed` lalu `db:seed` berhasil. Mutation test tertangkap: EDOM anonim, tahap persetujuan status semester, kepemilikan Dosen PA, poin aktivitas, cek ulang yudisium, pembatalan valid biodata, penguji bukan pembimbing. Status: belum diuji tim di lokal atau CI; uji manual di browser belum dilakukan.

### 09:30 11/12/2026 · v1.25.0 · Notifikasi, profil, detail pertemuan, verifikasi login email, kalender resmi, transkrip lengkap (STRIDE S-01, S-02, E-02, I-01, R-02)
- Notifikasi (lonceng dan email, semua role): tabel `user_notifications`, `GET /notifications`, `POST /notifications/{id}/read`, `POST /notifications/read-all` (izin `notification.own`, milik orang lain 404). Pemicu: KRS diajukan (ke Dosen PA), divalidasi Dosen PA (ke mahasiswa dan Staf Prodi), disetujui, ditolak dengan alasan; nilai kelas terkunci dan setiap koreksi nilai disetujui (notifikasi tiap pembaruan nilai); tagihan terbit, pembayaran tercatat atau dibalik, dispensasi; komentar pertemuan. Pengingat terjadwal `notifications:remind` (tiap 5 menit): kegiatan akademik H-1 mulai jam 07:00 waktu kampus ke semua akun aktif, kuliah 120 menit sebelum mulai ke Dosen dan Mahasiswa kelas itu. Kunci dedupe per akun; email gagal tidak menggagalkan aksi; akun tanpa email hanya mendapat lonceng. Frontend: lonceng di topbar (jumlah belum dibaca, polling 60 detik), halaman `/notifikasi`.
- Profil semua role (`/profil`): foto (`GET/POST/DELETE /me/photo`, jpg, png, webp, maks 2 MB, dibaca ulang jadi JPEG 512x512, disimpan privat), telepon, ganti password, data akun (nama, NIM atau NIP, email, prodi, angkatan, Dosen PA) tampil baca-saja.
- Detail pertemuan dan komentar: `GET /schedule/learning/{classId}/{number}` dan `POST .../comments` (tabel `meeting_comments`). Hanya Dosen pengampu dan Mahasiswa dengan KRS diajukan, disetujui_pa, atau disetujui di kelas itu; selain itu 404. Tanpa tugas atau materi per kelas. Pertemuan di kalender pembelajaran bisa diklik dan membuka detail serta komentar; tautan dari notifikasi membuka detail langsung. Komentar tidak bisa diubah atau dihapus lewat API; pengirim selalu dari sesi.
- Verifikasi login lewat email wajib semua role (menggantikan rencana TOTP/Google Authenticator yang dibatalkan): login dengan username dan password, lalu kode 6 digit dikirim ke email akun. Password benar hanya menghasilkan tantangan acak; sesi dibuat setelah `POST /auth/verify-email` benar. Kode berlaku 10 menit, sekali pakai, disimpan sebagai hash; 5 salah menghanguskan tantangan, 10 kegagalan per akun dalam 5 menit dikunci 429; `POST /auth/resend-code` berjeda 60 detik, maksimal 3 kali. Akun tanpa email ditolak 403 `no_email`, gagal kirim email 503 `mail_failed` (tanpa sesi). Di lokal: `php artisan login:code {username}`. Tanpa paket `qrcode` dan tanpa kolom baru di `users` (migrasi `600000` hanya membuang kolom 2FA bila pernah dibuat).
- Ikon jumlah komentar di kalender pembelajaran: tiap pertemuan menampilkan jumlah seluruh komentar (semua penulis) lewat `commentCount` pada `GET /schedule/learning` dan detail pertemuan.
- Cuti akademik: jenis kegiatan kalender baru `cuti_akademik`; jadwal pembelajaran tidak berubah (staf atau Dosen menyesuaikan sendiri). Registrasi ulang: hanya draf di `docs/registrasi-ulang-draf.md`.
- Kalender akademik resmi: libur nasional dan cuti bersama 2026 dan 2027 dari SKB 3 Menteri (data di `database/data/holidays.php`), diisi otomatis per tahun oleh `calendar:sync-holidays` (harian 01:00, sekali per tahun), bertanda `source=resmi`, tetap bisa diubah dan dihapus Staf Akademik.
- KHS dan transkrip lengkap: `cumulativeGpa` dan `cumulativeCredits` per semester, `transcript` (satu baris per mata kuliah, nilai terbaik, jumlah percobaan) dan `totalCredits`. Halaman "KHS dan transkrip" punya tab per semester dan tab transkrip lengkap, dengan tombol cetak. Data demo: enam periode lampau, `mahasiswa04` enam semester (IPK 3,12 dengan 49 SKS).
- Operasional: `.env` baru `LOGIN_EMAIL_VERIFICATION`, `LOGIN_CODE_TTL`, `NOTIFY_EVENT_HOUR`, `NOTIFY_MEETING_MINUTES`. Pengingat dan sinkron libur butuh `php artisan schedule:work` (atau cron `schedule:run` tiap menit). Di lokal, kode login terbaca lewat `php artisan login:code mahasiswa01` atau di `storage/logs/laravel.log`.
- Asumsi (perlu disetujui tim): akun tanpa email tidak bisa login (Admin harus mengisi email); nama, NIM, email, dan prodi tetap diubah Admin (tes E-02 menegaskan `PATCH /me` mengabaikannya); preferensi notifikasi per jenis belum ada; notifikasi komentar dikirim ke seluruh peserta kelas saat Dosen menulis dan ke Dosen saat Mahasiswa menulis; tanggal libur resmi diambil dari SKB 3 Menteri 2026 dan 2027 (tahun lain diisi manual sampai SKB-nya terbit); email notifikasi hanya ke akun yang punya email; tes memakai `TWO_FACTOR_ENFORCED=false` di `phpunit.xml`, sedangkan `LoginVerificationTest` menyalakannya (`LOGIN_EMAIL_VERIFICATION`).
- Perubahan tes lama: `RouteAccessTest` (`/auth/verify-email` dan `/auth/resend-code` masuk daftar publik), `AuthorizationTest` (`/me/photo` masuk `LOGIN_ONLY`), `KrsTest`, `BillingTest`, dan `GradeTest` (tambah asersi notifikasi), `GradeTest` (tes transkrip multi-semester). Tes baru: `NotificationTest`, `LearningMeetingTest`, `LoginVerificationTest`, `ProfileTest`, `HolidayCalendarTest`.
- Sandbox: 586 tes lulus (4317 assertion), Pint bersih, oxlint tanpa error, build frontend berhasil, OpenAPI valid (83 path, tanpa `$ref` rusak). Satu kesalahan yang disisipkan pada versi email ini (pemeriksaan hash kode dilewati) digagalkan 4 tes `LoginVerificationTest`; `LoginVerificationTest` 20 lulus. `migrate:fresh --seed` lalu `db:seed` berhasil. Status: belum diuji tim di lokal atau CI; uji manual di browser belum dilakukan.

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
- Belum: pembukaan pertemuan oleh jadwal otomatis, presensi mandiri lewat QR atau lokasi, pemblokiran peserta ujian dari batas 75%, ekspor rekap, pertemuan pengganti di luar jadwal, izin dengan lampiran.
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
