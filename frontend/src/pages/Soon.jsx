import { useLocation } from 'react-router-dom';
import { useAuth } from '../auth/AuthContext';
import { EmptyState, PageHeader } from '../components/ui';
import { allItems } from '../layout/nav';

export default function Soon() {
  const { pathname } = useLocation();
  const { user } = useAuth();
  const item = allItems(user.role).find((i) => i.to === pathname);
  return (
    <>
      <PageHeader title={item?.label || 'Halaman'} />
      <EmptyState title="Halaman ini belum tersedia">
        <p className="muted">Menunggu endpoint dan modulnya selesai dibangun.</p>
      </EmptyState>
    </>
  );
}
