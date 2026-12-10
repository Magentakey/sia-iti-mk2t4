import {
  Buildings, CurrencyCircleDollar, CalendarBlank, ChalkboardTeacher, ChartBar, ClipboardText,
  DoorOpen, GraduationCap, House, ListChecks, BookOpen, Books, UserCheck, UsersThree,
} from '@phosphor-icons/react';

export const ROLE_LABEL = {
  mahasiswa: 'Mahasiswa',
  dosen: 'Dosen',
  staf_akademik: 'Staf Akademik',
  staf_prodi: 'Staf Prodi',
  admin: 'Admin',
  pimpinan: 'Pimpinan',
  staf_keuangan: 'Staf Keuangan',
};

const home = { label: 'Beranda', to: '/', icon: House };
const calendar = { label: 'Kalender akademik', to: '/kalender', icon: CalendarBlank };

const master = {
  studyPrograms: { label: 'Program studi', to: '/master/program-studi', icon: GraduationCap },
  periods: { label: 'Periode akademik', to: '/master/periode', icon: CalendarBlank },
  courses: { label: 'Mata kuliah', to: '/master/mata-kuliah', icon: BookOpen },
  rooms: { label: 'Ruang', to: '/master/ruang', icon: DoorOpen },
  classes: { label: 'Kelas ditawarkan', to: '/master/kelas', icon: Buildings },
};

const advisors = { label: 'Dosen PA', to: '/akademik/dosen-pa', icon: UserCheck };
const krsReview = (label) => ({ label, to: '/akademik/persetujuan-krs', icon: ListChecks });
const classSchedule = { label: 'Jadwal kelas', to: '/akademik/jadwal-kelas', icon: CalendarBlank };
const gradeCorrection = { label: 'Koreksi nilai', to: '/akademik/koreksi-nilai', icon: ListChecks };
const attendanceMonitor = { label: 'Presensi kelas', to: '/akademik/presensi', icon: ClipboardText };
const curricula = { label: 'Kurikulum', to: '/akademik/kurikulum', icon: Books };

// Item bergrup. `soon: true` = halaman belum dibangun (tampil "Segera hadir").
const report = { label: 'Laporan', to: '/laporan', icon: ChartBar };
const payStatus = { label: 'Status pembayaran', to: '/akademik/status-pembayaran', icon: CurrencyCircleDollar };

export const NAV = {
  mahasiswa: [
    { items: [home, calendar] },
    { title: 'Akademik', items: [
      { label: 'KRS', to: '/krs', icon: ClipboardText },
      { label: 'Jadwal', to: '/jadwal', icon: CalendarBlank },
      { label: 'Presensi', to: '/presensi', icon: ClipboardText },
      { label: 'KHS dan transkrip', to: '/nilai', icon: ListChecks },
    ] },
    { title: 'Keuangan', items: [{ label: 'Tagihan saya', to: '/tagihan', icon: CurrencyCircleDollar }] },
  ],
  dosen: [
    { items: [home, calendar] },
    { title: 'Akademik', items: [krsReview('Persetujuan KRS')] },
    { title: 'Mengajar', items: [
      { label: 'Jadwal mengajar', to: '/jadwal', icon: CalendarBlank },
      { label: 'Kelas saya', to: '/kelas-saya', icon: ChalkboardTeacher, soon: true },
      { label: 'Presensi', to: '/presensi', icon: ClipboardText },
      { label: 'Nilai', to: '/nilai', icon: ListChecks },
    ] },
  ],
  staf_akademik: [
    { items: [home, calendar] },
    { title: 'Master data', items: [master.studyPrograms, master.periods, master.courses, master.rooms, master.classes] },
    { title: 'Akademik', items: [curricula, classSchedule, advisors, krsReview('KRS mahasiswa'), gradeCorrection, attendanceMonitor, payStatus, report] },
  ],
  staf_prodi: [
    { items: [home, calendar] },
    { title: 'Master data', items: [master.courses, master.rooms, master.classes] },
    { title: 'Akademik', items: [curricula, classSchedule, advisors, krsReview('Persetujuan KRS'), gradeCorrection, attendanceMonitor, payStatus, report] },
  ],
  admin: [
    { items: [home, calendar] },
    { title: 'Master data', items: [master.studyPrograms, master.periods, master.courses, master.rooms, master.classes] },
    { title: 'Akademik', items: [curricula, classSchedule, advisors, krsReview('KRS mahasiswa'), gradeCorrection, attendanceMonitor, report] },
    { title: 'Administrasi', items: [{ label: 'Akun pengguna', to: '/master/akun', icon: UsersThree }] },
  ],
  pimpinan: [
    { items: [home, calendar] },
    { title: 'Laporan', items: [report, { label: 'Ringkasan tagihan', to: '/laporan/tagihan', icon: CurrencyCircleDollar }] },
  ],
  staf_keuangan: [
    { items: [home, calendar] },
    { title: 'Keuangan', items: [{ label: 'Tagihan dan pembayaran', to: '/keuangan/tagihan', icon: CurrencyCircleDollar }] },
  ],
};

export const allItems = (role) => (NAV[role] || []).flatMap((g) => g.items);
