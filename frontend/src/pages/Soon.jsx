import { useLocation } from 'react-router-dom';
import { useAuth } from '../auth/AuthContext';
import { PageHeader } from '../components/ui';
import { allItems } from '../layout/nav';

export default function Soon() {
  const { pathname } = useLocation();
  const { user } = useAuth();
  const item = allItems(user.role).find((i) => i.to === pathname);
  return (
    <>
      <PageHeader title={item?.label || 'Halaman'} />
      <p className="t-body muted">Halaman ini belum dibangun. Menunggu endpoint dan desain modulnya.</p>
    </>
  );
}
