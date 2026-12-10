import { Navigate, Route, Routes } from 'react-router-dom';
import { useAuth } from './auth/AuthContext';
import AppShell from './layout/AppShell';
import { NAV } from './layout/nav';
import AdvisorPage from './pages/AdvisorPage';
import CurriculumPage from './pages/CurriculumPage';
import KrsPage from './pages/KrsPage';
import KrsReviewPage from './pages/KrsReviewPage';
import ForgotPassword from './pages/ForgotPassword';
import Home from './pages/Home';
import Login from './pages/Login';
import MasterPage, { MASTER } from './pages/MasterPage';
import ResetPassword from './pages/ResetPassword';
import Soon from './pages/Soon';

const ADVISOR_ROLES = ['staf_akademik', 'staf_prodi', 'admin'];
const KRS_REVIEW_ROLES = ['dosen', 'staf_akademik', 'staf_prodi', 'admin'];
const CURRICULUM_ROLES = ['staf_akademik', 'staf_prodi', 'admin'];

function RequireAuth({ children }) {
  const { user, loading } = useAuth();
  if (loading) return null;
  return user ? children : <Navigate to="/login" replace />;
}

export default function App() {
  const { user } = useAuth();
  const soonPaths = user
    ? [...new Set((NAV[user.role] || []).flatMap((g) => g.items).filter((i) => i.soon).map((i) => i.to))]
    : [];

  return (
    <Routes>
      <Route path="/login" element={<Login />} />
      <Route path="/forgot-password" element={<ForgotPassword />} />
      <Route path="/reset-password" element={<ResetPassword />} />
      <Route element={<RequireAuth><AppShell /></RequireAuth>}>
        <Route index element={<Home />} />
        {Object.entries(MASTER).map(([slug, config]) => (
          <Route
            key={slug}
            path={`master/${slug}`}
            element={config.readRoles && !config.readRoles.includes(user?.role) ? <Navigate to="/" replace /> : <MasterPage key={slug} config={config} />}
          />
        ))}
        <Route
          path="akademik/dosen-pa"
          element={ADVISOR_ROLES.includes(user?.role) ? <AdvisorPage /> : <Navigate to="/" replace />}
        />
        <Route
          path="akademik/kurikulum"
          element={CURRICULUM_ROLES.includes(user?.role) ? <CurriculumPage /> : <Navigate to="/" replace />}
        />
        <Route path="krs" element={user?.role === 'mahasiswa' ? <KrsPage /> : <Navigate to="/" replace />} />
        <Route
          path="akademik/persetujuan-krs"
          element={KRS_REVIEW_ROLES.includes(user?.role) ? <KrsReviewPage /> : <Navigate to="/" replace />}
        />
        {soonPaths.map((p) => <Route key={p} path={p} element={<Soon />} />)}
      </Route>
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  );
}
