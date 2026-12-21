import { Navigate, Route, Routes, useLocation } from 'react-router-dom';
import { useAuth } from './auth/AuthContext';
import AppShell from './layout/AppShell';
import ErrorPage from './pages/ErrorPage';
import { NAV } from './layout/nav';
import { ActivitiesLecturerPage, ActivitiesManagePage, ActivitiesMinePage, SkpiPage } from './pages/ActivitiesPage';
import AdvisoryPage from './pages/AdvisoryPage';
import AnnouncementsPage from './pages/AnnouncementsPage';
import AuditLogPage from './pages/AuditLogPage';
import { AssignmentLogPage } from './pages/AssignmentLogPage';
import ClassForumPage from './pages/ClassForumPage';
import ExamSchedulePage from './pages/ExamSchedulePage';
import { ClassMaterialsManagePage, ClassMaterialsMinePage } from './pages/ClassMaterialsPage';
import { BiodataManagePage, BiodataMinePage } from './pages/BiodataPage';
import { EvaluationMinePage, EvaluationResultPage } from './pages/EvaluationPage';
import { FinalProjectMinePage, FinalProjectsManagePage } from './pages/FinalProjectPages';
import SkkmKindsPage from './pages/SkkmKindsPage';
import SkkmReportPage from './pages/SkkmReportPage';
import SkkmRulesPage from './pages/SkkmRulesPage';
import TeachingClassesPage from './pages/TeachingClassesPage';
import { GraduationManagePage, GraduationMinePage } from './pages/GraduationPages';
import LetterVerifyPage from './pages/LetterVerifyPage';
import { LetterPrintPage, LettersManagePage } from './pages/LettersPage';
import { ExamCardPage, KrsHistoryPage } from './pages/PrintPages';
import { StatusRequestsPage, StatusSemesterMinePage } from './pages/StatusSemesterPage';
import { SupportManagePage, SupportMinePage } from './pages/SupportPages';
import AdvisorPage from './pages/AdvisorPage';
import AttendanceClassPage from './pages/AttendanceClassPage';
import AttendanceClassesPage from './pages/AttendanceClassesPage';
import AttendanceMeetingPage from './pages/AttendanceMeetingPage';
import AttendanceScanPage from './pages/AttendanceScanPage';
import AttendanceMinePage from './pages/AttendanceMinePage';
import BillingMinePage from './pages/BillingMinePage';
import BillingPage from './pages/BillingPage';
import BillingStatusPage from './pages/BillingStatusPage';
import RegistrationPage from './pages/RegistrationPage';
import BillingSummaryPage from './pages/BillingSummary';
import CurriculumPage from './pages/CurriculumPage';
import ClassSchedulePage from './pages/ClassSchedulePage';
import JadwalPage from './pages/JadwalPage';
import AcademicSchedulePage from './pages/AcademicSchedulePage';
import GradeClassesPage from './pages/GradeClassesPage';
import GradeCorrectionPage from './pages/GradeCorrectionPage';
import GradeEntryPage from './pages/GradeEntryPage';
import KhsPage from './pages/KhsPage';
import KalenderPage from './pages/KalenderPage';
import KrsPage from './pages/KrsPage';
import KrsPickPage from './pages/KrsPickPage';
import KrsReviewPage from './pages/KrsReviewPage';
import ForgotPassword from './pages/ForgotPassword';
import Home from './pages/Home';
import Login from './pages/Login';
import MasterPage, { MASTER } from './pages/MasterPage';
import RoomLoansPage from './pages/RoomLoansPage';
import SubmissionsPage from './pages/SubmissionsPage';
import RoomPlannerPage from './pages/RoomPlannerPage';
import ResetPassword from './pages/ResetPassword';
import NotificationsPage from './pages/NotificationsPage';
import ProfilePage from './pages/ProfilePage';
import ReportPage from './pages/ReportPage';
import Soon from './pages/Soon';

const ADVISOR_ROLES = ['staf_akademik', 'staf_prodi', 'admin'];
const SCHEDULE_ROLES = ['staf_akademik', 'staf_prodi', 'admin'];
const KRS_REVIEW_ROLES = ['dosen', 'staf_akademik', 'staf_prodi', 'admin'];
const CORRECTION_ROLES = ['staf_akademik', 'staf_prodi', 'admin'];
const ATTENDANCE_STAFF_ROLES = ['staf_akademik', 'staf_prodi', 'admin'];
const ATTENDANCE_READ_ROLES = ['dosen', ...ATTENDANCE_STAFF_ROLES];
const REPORT_ROLES = ['staf_akademik', 'staf_prodi', 'admin', 'pimpinan', 'dekan'];
const CURRICULUM_ROLES = ['staf_akademik', 'staf_prodi', 'admin'];

function RequireAuth({ children }) {
  const { user, loading } = useAuth();
  const location = useLocation();
  if (loading) return null;
  // Simpan tujuan awal (mis. link QR presensi) supaya setelah login kembali ke sana.
  return user ? children : <Navigate to="/login" replace state={{ from: location.pathname }} />;
}

export default function App() {
  const { user } = useAuth();
  const soonPaths = user
    ? [...new Set((NAV[user.role] || []).flatMap((g) => g.items).filter((i) => i.soon).map((i) => i.to))]
    : [];

  const only = (roles, el) => (roles.includes(user?.role) ? el : <ErrorPage kind={403} />);

  return (
    <Routes>
      <Route path="/login" element={<Login />} />
      <Route path="/forgot-password" element={<ForgotPassword />} />
      <Route path="/reset-password" element={<ResetPassword />} />
      <Route path="/verifikasi/:code" element={<LetterVerifyPage />} />
      <Route element={<RequireAuth><AppShell /></RequireAuth>}>
        <Route index element={<Home />} />
        {Object.entries(MASTER).map(([slug, config]) => (
          <Route
            key={slug}
            path={`master/${slug}`}
            element={config.readRoles && !config.readRoles.includes(user?.role) ? <ErrorPage kind={403} /> : <MasterPage key={slug} config={config} />}
          />
        ))}
        <Route
          path="akademik/dosen-pa"
          element={ADVISOR_ROLES.includes(user?.role) ? <AdvisorPage /> : <ErrorPage kind={403} />}
        />
        <Route
          path="akademik/kurikulum"
          element={CURRICULUM_ROLES.includes(user?.role) ? <CurriculumPage /> : <ErrorPage kind={403} />}
        />
        <Route path="jadwal" element={['mahasiswa', 'dosen'].includes(user?.role) ? <JadwalPage /> : <ErrorPage kind={403} />} />
        <Route path="akademik/peminjaman-ruang" element={['staf_akademik', 'staf_prodi', 'admin'].includes(user?.role) ? <RoomLoansPage /> : <ErrorPage kind={403} />} />
        <Route path="akademik/pengatur-ruang" element={['staf_akademik', 'staf_prodi', 'admin'].includes(user?.role) ? <RoomPlannerPage /> : <ErrorPage kind={403} />} />
        <Route path="akademik/jadwal-akademik" element={user?.role === 'staf_akademik' ? <AcademicSchedulePage /> : <ErrorPage kind={403} />} />
        <Route
          path="akademik/jadwal-kelas"
          element={SCHEDULE_ROLES.includes(user?.role) ? <ClassSchedulePage /> : <ErrorPage kind={403} />}
        />
        <Route path="krs" element={user?.role === 'mahasiswa' ? <KrsPage /> : <ErrorPage kind={403} />} />
        <Route path="krs/pilih" element={user?.role === 'mahasiswa' ? <KrsPickPage /> : <ErrorPage kind={403} />} />
        <Route path="kalender" element={<KalenderPage />} />
        <Route path="profil" element={<ProfilePage />} />
        <Route path="notifikasi" element={<NotificationsPage />} />
        <Route
          path="akademik/persetujuan-krs"
          element={KRS_REVIEW_ROLES.includes(user?.role) ? <KrsReviewPage /> : <ErrorPage kind={403} />}
        />
        <Route path="nilai" element={user?.role === 'mahasiswa' ? <KhsPage /> : user?.role === 'dosen' ? <GradeClassesPage /> : <ErrorPage kind={403} />} />
        <Route path="nilai/kelas/:classId" element={user?.role === 'dosen' ? <GradeEntryPage /> : <ErrorPage kind={403} />} />
        <Route
          path="akademik/koreksi-nilai"
          element={CORRECTION_ROLES.includes(user?.role) ? <GradeCorrectionPage /> : <ErrorPage kind={403} />}
        />
        <Route path="presensi" element={user?.role === 'mahasiswa' ? <AttendanceMinePage /> : user?.role === 'dosen' ? <AttendanceClassesPage /> : <ErrorPage kind={403} />} />
        <Route
          path="akademik/presensi"
          element={ATTENDANCE_STAFF_ROLES.includes(user?.role) ? <AttendanceClassesPage /> : <ErrorPage kind={403} />}
        />
        <Route path="presensi/kelas/:classId" element={ATTENDANCE_READ_ROLES.includes(user?.role) ? <AttendanceClassPage /> : <ErrorPage kind={403} />} />
        <Route path="presensi/pertemuan/:meetingId" element={ATTENDANCE_READ_ROLES.includes(user?.role) ? <AttendanceMeetingPage /> : <ErrorPage kind={403} />} />
        <Route path="presensi/scan/:token" element={only(['mahasiswa'], <AttendanceScanPage />)} />
        <Route path="skkm/jenis" element={only(['staf_pka', 'staf_akademik', 'staf_prodi', 'admin'], <SkkmKindsPage />)} />
        <Route path="aktivitas-dosen" element={only(['dosen'], <ActivitiesLecturerPage />)} />
        <Route path="skkm/rekap" element={only(['staf_pka', 'staf_akademik', 'staf_prodi'], <SkkmReportPage />)} />
        <Route path="skkm/aturan" element={only(['staf_pka', 'staf_akademik', 'staf_prodi', 'admin'], <SkkmRulesPage />)} />
        <Route path="tagihan" element={user?.role === 'mahasiswa' ? <BillingMinePage /> : <ErrorPage kind={403} />} />
        <Route path="keuangan/tagihan" element={user?.role === 'staf_keuangan' ? <BillingPage /> : <ErrorPage kind={403} />} />
        <Route path="akademik/status-pembayaran" element={['staf_akademik', 'staf_prodi'].includes(user?.role) ? <BillingStatusPage /> : <ErrorPage kind={403} />} />
        <Route path="akademik/registrasi-ulang" element={user?.role === 'staf_akademik' ? <RegistrationPage /> : <ErrorPage kind={403} />} />
        <Route path="laporan/tagihan" element={user?.role === 'pimpinan' ? <BillingSummaryPage /> : <ErrorPage kind={403} />} />
        <Route path="laporan" element={REPORT_ROLES.includes(user?.role) ? <ReportPage /> : <ErrorPage kind={403} />} />
        <Route path="pengumuman" element={<AnnouncementsPage />} />
        <Route path="pengajuan" element={only(['mahasiswa', 'dosen', 'staf_akademik', 'staf_prodi'], <SubmissionsPage />)} />
        <Route path="surat" element={<Navigate to="/pengajuan" replace />} />
        <Route path="surat/:id/cetak" element={only(['mahasiswa'], <LetterPrintPage mine />)} />
        <Route path="akademik/surat" element={only(['staf_akademik', 'staf_prodi', 'admin'], <LettersManagePage />)} />
        <Route path="akademik/surat/:id/cetak" element={only(['staf_akademik', 'staf_prodi'], <LetterPrintPage />)} />
        <Route path="konsultasi" element={only(['mahasiswa', 'dosen'], <AdvisoryPage />)} />
        <Route path="status-semester" element={only(['mahasiswa'], <StatusSemesterMinePage />)} />
        <Route path="akademik/status-semester" element={only(['dosen', 'dekan', 'staf_akademik', 'staf_prodi', 'admin'], <StatusRequestsPage />)} />
        <Route path="evaluasi" element={only(['mahasiswa'], <EvaluationMinePage />)} />
        <Route path="evaluasi/kelas/:classId" element={only(['dosen', 'staf_akademik', 'staf_prodi', 'admin', 'pimpinan', 'dekan'], <EvaluationResultPage />)} />
        <Route path="kartu-ujian" element={only(['mahasiswa'], <ExamCardPage />)} />
        <Route path="jadwal-ujian" element={only(['dosen', 'staf_akademik', 'staf_prodi', 'admin'], <ExamSchedulePage />)} />
        <Route path="krs/riwayat" element={only(['mahasiswa'], <KrsHistoryPage />)} />
        <Route path="biodata" element={only(['mahasiswa'], <BiodataMinePage />)} />
        <Route path="akademik/biodata" element={only(['staf_akademik', 'staf_prodi'], <BiodataManagePage canValidate={user?.role === 'staf_akademik'} />)} />
        <Route path="aktivitas" element={only(['mahasiswa'], <ActivitiesMinePage />)} />
        <Route path="skpi" element={only(['mahasiswa'], <SkpiPage />)} />
        <Route path="akademik/aktivitas" element={only(['staf_pka', 'staf_akademik', 'staf_prodi'], <ActivitiesManagePage />)} />
        <Route path="kegiatan" element={only(['mahasiswa'], <SupportMinePage />)} />
        <Route path="akademik/kegiatan" element={only(['dosen', 'staf_akademik', 'staf_prodi'], <SupportManagePage />)} />
        <Route path="tugas-akhir" element={only(['mahasiswa'], <FinalProjectMinePage />)} />
        <Route path="akademik/tugas-akhir" element={only(['dosen', 'staf_akademik', 'staf_prodi', 'admin', 'dekan'], <FinalProjectsManagePage />)} />
        <Route path="yudisium" element={only(['mahasiswa'], <GraduationMinePage />)} />
        <Route path="akademik/yudisium" element={only(['staf_akademik', 'staf_prodi', 'admin', 'dekan'], <GraduationManagePage />)} />
        <Route path="admin/audit-log" element={only(['admin'], <AuditLogPage />)} />
        <Route path="kelas-saya" element={only(['dosen'], <TeachingClassesPage />)} />
        <Route path="kelas-saya/:classId/materi" element={only(['dosen'], <ClassMaterialsManagePage />)} />
        <Route path="kelas-saya/:classId/pertemuan/:no/:jenis" element={only(['dosen'], <ClassMaterialsManagePage />)} />
        <Route path="kelas-saya/:classId/pertemuan/:no/tugas/:assignmentId/:studentId" element={only(['dosen'], <AssignmentLogPage />)} />
        <Route path="materi-kelas" element={only(['mahasiswa'], <ClassMaterialsMinePage />)} />
        <Route path="forum-kelas" element={only(['dosen', 'mahasiswa'], <ClassForumPage />)} />
        <Route path="materi-kelas/:classId/pertemuan/:no/:jenis" element={only(['mahasiswa'], <ClassMaterialsMinePage />)} />
        {soonPaths.map((p) => <Route key={p} path={p} element={<Soon />} />)}
        <Route path="*" element={<ErrorPage kind={404} />} />
      </Route>
    </Routes>
  );
}
