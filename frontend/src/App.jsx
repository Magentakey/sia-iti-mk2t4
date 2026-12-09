import { Navigate, Route, Routes } from 'react-router-dom';
import { useAuth } from './auth/AuthContext';
import AppShell from './layout/AppShell';
import { NAV } from './layout/nav';
import Home from './pages/Home';
import Login from './pages/Login';
import MasterPage, { MASTER } from './pages/MasterPage';
import Soon from './pages/Soon';

function RequireAuth({ children }) {
  const { user } = useAuth();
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
      <Route element={<RequireAuth><AppShell /></RequireAuth>}>
        <Route index element={<Home />} />
        {Object.entries(MASTER).map(([slug, config]) => (
          <Route key={slug} path={`master/${slug}`} element={<MasterPage key={slug} config={config} />} />
        ))}
        {soonPaths.map((p) => <Route key={p} path={p} element={<Soon />} />)}
      </Route>
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  );
}
