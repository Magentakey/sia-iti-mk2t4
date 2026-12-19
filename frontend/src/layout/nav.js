import {
  Buildings, CurrencyCircleDollar, CalendarBlank, ChalkboardTeacher, ChartBar, ClipboardText,
  DoorOpen, GraduationCap, House, ListChecks, BookOpen, Books, UserCheck, UsersThree,
  Megaphone, Envelope, ChatsCircle, IdentificationCard, Trophy, Briefcase, Student, Certificate, CalendarCheck, Printer,
} from '@phosphor-icons/react';

export const ROLE_LABEL = {
  mahasiswa: 'Mahasiswa',
  dosen: 'Dosen',
  staf_akademik: 'Staf Akademik',
  staf_prodi: 'Staf Prodi',
  admin: 'Admin',
  pimpinan: 'Pimpinan',
  staf_keuangan: 'Staf Keuangan',
  dekan: 'Dekan',
  staf_pka: 'Staf PKA',
};

const home = { label: 'Beranda', to: '/', icon: House };
const announcements = { label: 'Pengumuman', to: '/pengumuman', icon: Megaphone };
const statusSem = { label: 'Status semester', to: '/akademik/status-semester', icon: CalendarCheck };
const submissionsM = { label: 'Pengajuan ruang', to: '/pengajuan', icon: Envelope };
const letters = { label: 'Pengajuan surat', to: '/akademik/surat', icon: Envelope };
const biodataM = { label: 'Biodata mahasiswa', to: '/akademik/biodata', icon: IdentificationCard };
const activitiesM = { label: 'SKKM mahasiswa', to: '/akademik/aktivitas', icon: Trophy };
const supportM = { label: 'Kegiatan pendukung', to: '/akademik/kegiatan', icon: Briefcase };
const skkmRules = { label: 'Aturan SKKM', to: '/skkm/aturan', icon: Trophy };
const skkmReport = { label: 'Rekap poin SKKM', to: '/skkm/rekap', icon: Trophy };
const skkmKinds = { label: 'Jenis kegiatan SKKM', to: '/skkm/jenis', icon: Trophy };
const finalM = { label: 'Tugas akhir', to: '/akademik/tugas-akhir', icon: Student };
const graduationM = { label: 'Yudisium', to: '/akademik/yudisium', icon: Certificate };
const calendar = { label: 'Kalender akademik', to: '/kalender', icon: CalendarBlank };
const common = [home, calendar, announcements];

const master = {
  studyPrograms: { label: 'Program studi', to: '/master/program-studi', icon: GraduationCap },
  periods: { label: 'Periode akademik', to: '/master/periode', icon: CalendarBlank },
  courses: { label: 'Mata kuliah', to: '/master/mata-kuliah', icon: BookOpen },
  rooms: { label: 'Ruang', to: '/master/ruang', icon: DoorOpen },
  classes: { label: 'Kelas ditawarkan', to: '/master/kelas', icon: Buildings },
};

const roomPlanner = { label: 'Pengatur ruang', to: '/akademik/pengatur-ruang', icon: DoorOpen };
const roomLoans = { label: 'Peminjaman ruang', to: '/akademik/peminjaman-ruang', icon: DoorOpen };
const advisors = { label: 'Dosen PA', to: '/akademik/dosen-pa', icon: UserCheck };
const krsReview = (label) => ({ label, to: '/akademik/persetujuan-krs', icon: ListChecks });
const examSchedule = { label: 'Jadwal ujian', to: '/jadwal-ujian', icon: CalendarCheck };
const classSchedule = { label: 'Jadwal kelas', to: '/akademik/jadwal-kelas', icon: CalendarBlank };
const gradeCorrection = { label: 'Koreksi nilai', to: '/akademik/koreksi-nilai', icon: ListChecks };
const attendanceMonitor = { label: 'Presensi kelas', to: '/akademik/presensi', icon: ClipboardText };
const curricula = { label: 'Kurikulum', to: '/akademik/kurikulum', icon: Books };

// Item bergrup. `soon: true` = halaman belum dibangun (tampil "Segera hadir").
const report = { label: 'Laporan', to: '/laporan', icon: ChartBar };
const payStatus = { label: 'Status pembayaran', to: '/akademik/status-pembayaran', icon: CurrencyCircleDollar };

export const NAV = {
  mahasiswa: [
    { items: common },
    { title: 'Akademik', items: [
      { label: 'KRS', to: '/krs', icon: ClipboardText },
      { label: 'Jadwal', to: '/jadwal', icon: CalendarBlank },
      { label: 'Presensi', to: '/presensi', icon: ClipboardText },
      { label: 'Materi dan tugas', to: '/materi-kelas', icon: Books },
      { label: 'Forum kelas', to: '/forum-kelas', icon: ChatsCircle },
      { label: 'KHS dan transkrip', to: '/nilai', icon: ListChecks },
      { label: 'Riwayat KRS', to: '/krs/riwayat', icon: ClipboardText },
      { label: 'Evaluasi dosen (EDOM)', to: '/evaluasi', icon: ListChecks },
      { label: 'Ujian UTS/UAS', to: '/kartu-ujian', icon: Printer },
      { label: 'Status semester', to: '/status-semester', icon: CalendarCheck },
      { label: 'Konsultasi Dosen PA', to: '/konsultasi', icon: ChatsCircle },
    ] },
    { title: 'Kemahasiswaan', items: [
      { label: 'Biodata', to: '/biodata', icon: IdentificationCard },
      { label: 'Aktivitas dan prestasi', to: '/aktivitas', icon: Trophy },
      { label: 'SKPI', to: '/skpi', icon: Certificate },
      { label: 'Kegiatan pendukung', to: '/kegiatan', icon: Briefcase },
      { label: 'Tugas akhir', to: '/tugas-akhir', icon: Student },
      { label: 'Yudisium', to: '/yudisium', icon: Certificate },
      { label: 'Pengajuan', to: '/pengajuan', icon: Envelope },
    ] },
    { title: 'Keuangan', items: [{ label: 'Tagihan saya', to: '/tagihan', icon: CurrencyCircleDollar }] },
  ],
  dosen: [
    { items: common },
    { title: 'Akademik', items: [krsReview('Persetujuan KRS'), { label: 'Konsultasi mahasiswa PA', to: '/konsultasi', icon: ChatsCircle }, statusSem, supportM, finalM, { label: 'Konfirmasi kegiatan SKKM', to: '/aktivitas-dosen', icon: Trophy }, { label: 'Pengajuan', to: '/pengajuan', icon: Envelope }] },
    { title: 'Mengajar', items: [
      { label: 'Jadwal mengajar', to: '/jadwal', icon: CalendarBlank },
      { label: 'Kelas saya', to: '/kelas-saya', icon: ChalkboardTeacher },
      { label: 'Forum kelas', to: '/forum-kelas', icon: ChatsCircle },
      { label: 'Presensi', to: '/presensi', icon: ClipboardText },
      { label: 'Jadwal ujian', to: '/jadwal-ujian', icon: CalendarCheck },
      { label: 'Nilai', to: '/nilai', icon: ListChecks },
    ] },
  ],
  staf_akademik: [
    { items: common },
    { title: 'Master data', items: [master.studyPrograms, master.periods, master.courses, master.rooms, roomPlanner, roomLoans, submissionsM, master.classes] },
    { title: 'Akademik', items: [curricula, classSchedule, examSchedule, { label: 'Jadwal akademik', to: '/akademik/jadwal-akademik', icon: CalendarBlank }, advisors, krsReview('KRS mahasiswa'), gradeCorrection, attendanceMonitor, payStatus, { label: 'Registrasi ulang', to: '/akademik/registrasi-ulang', icon: ClipboardText }, report] },
    { title: 'Layanan mahasiswa', items: [letters, statusSem, biodataM, activitiesM, skkmReport, skkmRules, skkmKinds, supportM, finalM, graduationM] },
  ],
  staf_prodi: [
    { items: common },
    { title: 'Master data', items: [master.courses, master.rooms, roomPlanner, roomLoans, submissionsM, master.classes] },
    { title: 'Akademik', items: [curricula, classSchedule, examSchedule, advisors, krsReview('Persetujuan KRS'), gradeCorrection, attendanceMonitor, payStatus, report] },
    { title: 'Layanan mahasiswa', items: [letters, statusSem, biodataM, activitiesM, skkmReport, skkmRules, skkmKinds, supportM, finalM, graduationM] },
  ],
  admin: [
    { items: common },
    { title: 'Master data', items: [master.studyPrograms, master.periods, master.courses, master.rooms, roomPlanner, roomLoans, master.classes] },
    { title: 'Akademik', items: [curricula, classSchedule, examSchedule, advisors, krsReview('KRS mahasiswa'), gradeCorrection, attendanceMonitor, report] },
    { title: 'Layanan mahasiswa', items: [letters, statusSem, skkmRules, skkmKinds, finalM, graduationM] },
    { title: 'Administrasi', items: [{ label: 'Akun pengguna', to: '/master/akun', icon: UsersThree }, { label: 'Audit log', to: '/admin/audit-log', icon: ListChecks }] },
  ],
  pimpinan: [
    { items: common },
    { title: 'Laporan', items: [report, { label: 'Ringkasan tagihan', to: '/laporan/tagihan', icon: CurrencyCircleDollar }] },
  ],
  dekan: [
    { items: common },
    { title: 'Akademik', items: [statusSem, finalM, graduationM, report] },
  ],
  staf_pka: [
    { items: common },
    { title: 'Kemahasiswaan', items: [activitiesM, skkmReport, skkmKinds, skkmRules] },
  ],
  staf_keuangan: [
    { items: common },
    { title: 'Keuangan', items: [{ label: 'Tagihan dan pembayaran', to: '/keuangan/tagihan', icon: CurrencyCircleDollar }] },
  ],
};

export const allItems = (role) => (NAV[role] || []).flatMap((g) => g.items);
