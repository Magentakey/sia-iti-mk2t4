# Panduan Lanjutan UI: Halaman yang Belum Dirapikan (tanpa menunggu Figma)

Repo: https://github.com/Magentakey/sia-iti-mk2t4 (branch `main`, v1.89.0)
Status per audit kode: 24 Des 2026.

## 1. Prinsip

1. **Tidak menunggu tim desain.** Untuk halaman tanpa Figma, acuannya adalah *sistem desain yang sudah ada di kode*: token `frontend/src/theme.css`, komponen `frontend/src/components/ui.jsx`, kelas `frontend/src/ui.css`, dan pola halaman pada bagian 3. Halaman yang sudah dirapikan (Beranda, KRS, KHS, Profil, Notifikasi, Presensi saya, Kurikulum) adalah contoh hidupnya.
2. **Perilaku sistem tidak berubah.** Hanya tampilan: tanpa endpoint, izin, kolom, atau aturan bisnis baru. Sumber kebenaran tetap `docs/rbac.md`, `docs/domain.md`, `docs/openapi.yaml`, dan `layout/nav.js`.
3. **Satu pola, bukan desain baru.** Bila ragu, tiru halaman yang sudah selesai. Jangan membuat komponen baru bila `ui.jsx` cukup; bila memang perlu, tambahkan ke `ui.jsx` (bukan per halaman) dan catat di `CHANGELOG.md`.
4. **Satu paket kerja = satu zip = satu versi.** Alur serah terima sama seperti P0 sampai P8.

## 2. Yang sudah selesai (P0 sampai P8, v1.80.0 sampai v1.89.0)

| Versi | Isi |
|---|---|
| 1.80.0 | Kerangka (`AppShell`), komponen `Breadcrumb`, `Skeleton`, `StatTile`, `Card`, `Tabs`, `EmptyState` |
| 1.81.0 | Login, kode email, lupa dan reset sandi (`AuthLayout`), halaman error 403 dan 404 |
| 1.82.0 | Beranda (`Home`) |
| 1.83.0 | Profil, Notifikasi, lonceng |
| 1.84.0 | KRS mahasiswa (`KrsPage`, `KrsPickPage`) |
| 1.85.0 | Persetujuan KRS (`KrsReviewPage`) |
| 1.86.0 | Kurikulum (`CurriculumPage`) |
| 1.87.0 | Jadwal dan kalender (`JadwalPage`, `KalenderPage`) |
| 1.88.0 | Presensi saya (`AttendanceMinePage`) |
| 1.89.0 | KHS dan transkrip (`KhsPage`) |

Sengaja tidak dibuat karena sistem berbeda atau datanya belum ada (jangan dikerjakan sebagai UI semata): pemilih periode dan Bantuan di sidebar, 2FA autentikator, login Google, antrean verifikasi jadwal, "Finalisasi Nilai", angka agregat dashboard staf, hitung mundur masa KRS, IP semester berjalan, halaman nilai kelas untuk mahasiswa, Monitoring Prodi. Lihat bagian 7 untuk yang perlu backend.

## 3. Pola baku (dipakai untuk semua halaman sisa)

### 3.1 Anatomi halaman
```jsx
<PageHeader title="Judul" subtitle="Konteks singkat"
  breadcrumb={[{ label: 'Beranda', to: '/' }, { label: 'Judul' }]}   // hanya halaman bertingkat
  actions={<Button>Aksi utama</Button>} />
{error && <Alert>{error}</Alert>}
{notice && <Alert tone="success">{notice}</Alert>}
<div className="stat-grid">...<StatTile label value hint /></div>      // hanya bila server memberi angkanya
<Card title="Bagian" subtitle="Penjelasan" actions={...}>
  <DataTable columns rows loading empty="Belum ada data." />          // atau form, daftar, kv-grid
</Card>
```

### 3.2 Pilih pola menurut jenis halaman
| Jenis | Pola |
|---|---|
| Daftar dengan filter | `Card` filter (`.filter-grid`, `.filter-actions`), lalu `Card` berisi `DataTable` dengan `meta`/`onPage`; aksi baris di kolom terakhir (`.row-actions`) |
| Daftar antrean ringkas | `.queue` + `.queue-row` seperti kartu "Perlu tindakan" di `Home.jsx` |
| Formulir | `Card` + `.form-grid` (atau `.form-cols` untuk dua kolom); tombol utama di `.card-foot`; kesalahan per field lewat prop `error` |
| Detail satu data | `Card` + `.kv-grid` (label dan nilai), tab bila ada beberapa bagian (`Tabs`) |
| Ringkasan angka | `.stat-grid` berisi `StatTile`; nilai teks atau badge pakai prop `text` |
| Beberapa bagian satu topik | `Tabs` (`KhsPage`, `KrsReviewPage` contohnya), jangan tombol bertab buatan |
| Dokumen cetak (surat, kartu ujian, KHS) | pertahankan `.sheet` dan `.print-only`; jangan diubah tanpa uji cetak |
| Konfirmasi atau formulir singkat | `Modal` (judul, isi, `footer` berisi Batal dan aksi utama) |

### 3.3 Keadaan wajib di setiap layar
- **Memuat:** `Skeleton` (di `DataTable` otomatis lewat prop `loading`). Ganti teks "Memuat...".
- **Kosong:** `EmptyState` dengan kalimat yang menyebut apa yang kosong dan, bila ada, tindakan berikutnya. Ganti `<p>Belum ada ...</p>`.
- **Gagal:** `Alert` tone default (danger) di atas konten; pesan dari server apa adanya.
- **Berhasil:** `Alert tone="success"`, hilang saat aksi berikutnya.
- **Tanpa izin:** sudah ditangani `ErrorPage kind={403}` di `App.jsx`.

### 3.4 Aturan visual (dari Foundation, berlaku tanpa Figma)
- Warna hanya dari variabel `--*`; **tanpa hex** dan tanpa gaya inline statis (gaya inline hanya untuk nilai dinamis seperti lebar skeleton).
- Teks memakai kelas `.t-*` (skala 12/13/14/16/20/24/32). Kode akademik `.t-mono13`; angka tabel rata kanan `.t-num13`/`.t-num14`.
- Status memakai `Badge` dengan tone: `success` (selesai, disetujui, lunas), `warning` (menunggu, sebagian), `danger` (ditolak, terlambat, belum bayar), `info` (informasi, belum dibaca), `neutral` (arsip, tidak aktif). Gunakan peta status per modul seperti `GENERIC_STATUS` di `recordsShared.jsx`.
- Tombol: satu `Button` utama per layar (`primary`); sisanya `secondary`; tautan teks pakai `.link-btn`.
- Aksesibilitas: `aria-label` pada tombol ikon, `label` pada setiap field, kesalahan `role="alert"`, fokus terlihat, kontras sesuai token.
- Responsif: pakai `.stat-grid`, `.profile-grid`, `.home-grid`, `.pick-grid` sebagai contoh grid yang menjadi satu kolom di bawah 960 px. Tabel lebar discroll di dalam `.table-card`.

## 4. Inventaris sisa pekerjaan

Angka dari audit kode: **97 gaya inline** dan **2 hex mentah** tersisa di `pages/`, `components/`, `layout/`; sekitar **50 berkas halaman** belum memakai `Card`, `StatTile`, `Tabs`, `EmptyState`, atau `Skeleton`. Teks "Memuat" dan "Belum ada/Tidak ada" mentah masih dominan di berkas berikut (jumlah kemunculan): `ClassMaterialsPage` 7, `PrintPages` 6, `ExamSchedulePage` 4, `ReportPage` 3, `ClassForumPage` 3, `BillingPage` 3, `AdvisorPage` 3, `ActivitiesPage` 3.

Urutan disarankan dari yang paling sering dipakai. Tiap paket: terapkan bagian 3 pada semua berkas yang disebut, hapus gaya inline, tambah keadaan memuat/kosong/gagal, lalu lulus bagian 5.

### Q0. Kebersihan fondasi (kecil, kerjakan pertama)
- `DemoSwitcher.jsx`: 9 gaya inline dan 2 hex → kelas di `ui.css` dan token.
- `ui.css`: hapus kelas lama yang tidak terpakai (`.stat`, dan `.login-card`/`.login-page` setelah `LetterVerifyPage` dipindah).
- `LetterVerifyPage.jsx` (halaman publik): pindah dari `.login-page`/`.login-card` ke `AuthLayout` atau `Card` terpusat; pertahankan tiga hasil (Sah, Tidak sah, Dicabut) dengan `Alert`/`Badge`.
- `Soon.jsx`: ganti dengan `EmptyState` ("Halaman ini belum tersedia").
- `CalendarView.jsx` (2), `RichEditor.jsx` (2): pindahkan gaya inline statis ke kelas. `Avatar.jsx` dan `Skeleton` boleh tetap inline karena nilainya dinamis.

### Q1. Pembelajaran kelas (mahasiswa dan dosen)
Berkas: `ClassMaterialsPage` (6 inline, 7 teks mentah), `ClassForumPage` (4), `ClassComments` (3), `AssignmentSubmissions` (2), `AssignmentLogPage`, `SubmissionsPage`, `MeetingModal` (**20 inline**, terbanyak), `EvidenceFile(s)`.
- Halaman kelas: `PageHeader` dengan `breadcrumb` (Beranda / Kelas / nama kelas), `Tabs` bila bagian dipisah, tiap materi/tugas sebagai `Card`.
- `MeetingModal`: bangun ulang dengan `Modal` + `.form-grid` + `.kv-grid`, tanpa gaya inline.
- Unggah berkas: tampilkan batas (maks 10 MB, SVG ditolak) sebagai `hint` field.

### Q2. Presensi dan nilai untuk dosen
Berkas: `AttendanceClassesPage`, `AttendanceClassPage`, `AttendanceMeetingPage`, `AttendanceScanPage`, `AttendanceQrPanel`, `TeachingClassesPage`, `GradeClassesPage`, `GradeEntryPage` (293 baris), `GradeLaterSections` (4), `GradeCorrectionPage`.
- Daftar kelas: `DataTable` di `Card`; rekap kehadiran memakai `StatTile` dari data yang sudah ada.
- `GradeEntryPage`: bagian (komponen, kunci, tunda, remedial, impor CSV) sebagai `Tabs` atau `Card` berurutan; hapus `.section-block`/`.block-label` lama.
- Pertahankan semua aturan: bobot 100%, kunci nilai, T tunda, remedial, impor dua langkah (pratinjau lalu terapkan).

### Q3. Jadwal, ujian, dan ruang
Berkas: `AcademicSchedulePage`, `ClassSchedulePage`, `ExamSchedulePage` (4), `ExamFullScheduleModal`, `RoomPlannerPage`, `RoomLoansPage`, `RoomRequestsPanel`, `RoomRequestOfferModal`.
- Penanda bentrok memakai `Badge tone="danger"` dan rincian (siapa, tanggal, jam) di `Alert`, sesuai respons 422.
- Kartu ujian dan jadwal penuh: tetap `.sheet` untuk bagian cetak.

### Q4. Keuangan
Berkas: `BillingMinePage` (9), `BillingPage` (362 baris), `BillingSummary`, `BillingStatusPage`, `BillingProofsTab`, `BillingInstallments`.
- Ringkasan tagihan sebagai `StatTile` (total, terbayar, sisa) dari data yang ada; riwayat dan bukti transfer di `Card` + `DataTable`; `Tabs` untuk Tagihan / Bukti / Cicilan.
- Status bayar: `Badge` (lunas success, sebagian warning, belum bayar danger).

### Q5. Kemahasiswaan dan layanan
Berkas: `ActivitiesPage` (SKKM, 3), `SkkmKindsPage`, `SkkmRulesPage`, `SkkmReportPage`, `BiodataPage`, `FinalProjectPages`, `GraduationPages` (2), `EvaluationPage`, `StatusSemesterPage`, `RegistrationPage`, `SupportPages`, `AdvisorPage` dan `AdvisoryPage` (Dosen PA dan konsultasi; belum ada desain Figma yang cocok, pakai pola 3.2).
- SKKM: bilah progres poin memakai `.progress` yang sudah ada.
- `PrintPages`: hanya rapikan bagian layar; bagian cetak tidak diubah.

### Q6. Surat dan pengumuman
Berkas: `LettersPage` (288 baris, 4 `PageHeader`), `AnnouncementsPage`.
- Daftar pengajuan di `Card` + `DataTable`; pratinjau surat tetap `.letter`/`.sheet`.

### Q7. Admin, master data, dan laporan
Berkas: `MasterPage` (457 baris), `AuditLogPage` (3), `ReportPage` (2).
- Filter di `Card`, tabel dengan `DataTable` dan `meta`; formulir master di `Modal`. `AuditLogPage`: kolom Waktu, Pelaku, Aksi, Objek; jangan menampilkan isi nilai atau jawaban (least privilege).
- `ReportPage`: ekspor CSV tetap, tombol di `actions` `PageHeader`.

### Q8. Utang teknis (opsional, terpisah dari UI)
- 25 peringatan lint lama (`set-state-in-effect`, `only-export-components`, satu `Select` tak terpakai di `RoomRequestsPanel`, satu `exhaustive-deps` di `AttendanceQrPanel`, satu `purity` di `AssignmentSubmissions`). Kerjakan sebagai paket sendiri agar tidak bercampur dengan perubahan tampilan.
- Chunk JS 790 kB (peringatan Vite): pertimbangkan `React.lazy` per rute.

### Q9. Penyisiran akhir
- Uji tiap role pada lebar 360, 768, dan 1280 px; navigasi keyboard penuh; kontras; mode cetak untuk surat, kartu ujian, dan KHS.
- Pastikan tidak ada lagi gaya inline statis dan hex: `grep -rn "style={{" frontend/src` dan `grep -rnE "#[0-9a-fA-F]{6}" frontend/src` (kecuali blok cetak di `ui.css` bila ada).

## 5. Kriteria selesai per paket
1. Tidak ada gaya inline statis dan tidak ada hex di berkas yang disentuh.
2. Setiap layar punya keadaan memuat (skeleton), kosong (`EmptyState` atau `empty` di tabel), dan gagal (`Alert`).
3. Tidak ada perubahan endpoint, izin, nama menu, atau aturan bisnis.
4. `npm run lint` tetap 25 peringatan lama atau lebih sedikit, 0 error; `npm run build` lulus.
5. Dicoba di browser dengan akun demo role yang relevan (lihat README), termasuk layar sempit.
6. Entri `CHANGELOG.md` (`### dd/mm/yyyy · vX.Y.Z · Judul`) menyebut berkas dan hal yang sengaja tidak dibuat.
7. Perubahan yang menyentuh izin, data pribadi, atau berkas: checklist STRIDE.

## 6. Serah terima (preferensi pemilik repo)
- Zip `sia-v<versi>.zip` berisi hanya file yang berubah atau ditambah.
- Perintah Windows satu per baris: `git status`, ekstrak zip dengan `tar -xf`, `git status`, `cd frontend`, `npm run lint`, `npm run build`, `cd ..`, `git add` per file, `git status`, `git commit -m "feat: vX.Y.Z UI Qn ..."`, `git push origin main`.
- Pastikan berkas baru ikut di-`add` (cek "Untracked" pada `git status`).

## 7. Backlog yang butuh backend (bukan tugas UI)
Dikerjakan hanya bila pemilik produk memutuskan; tampilannya sudah siap memakai `StatTile` dan `Card`.
- Angka agregat dashboard staf (mahasiswa aktif, kelas berjalan, kehadiran rata-rata, IPK rata-rata per prodi) dan dashboard Dekan, Staf Keuangan, Staf PKA.
- IP semester berjalan, hitung mundur masa KRS, progres per Dosen PA.
- Monitoring Prodi, halaman nilai kelas untuk mahasiswa, persentase kehadiran gabungan semester.
- Foto, kontak, dan endpoint terkait yang tercatat sebagai open issue; batas percobaan login.

Keputusan produk yang masih terbuka dan memengaruhi tampilan nanti: 2FA autentikator atau tetap kode email, login Google, dan alur jadwal (usulan dan verifikasi atau langsung dengan penolakan bentrok). Sampai diputuskan, sistem yang berjalan adalah acuan.
