import { useAuth } from '../auth/AuthContext';
import { PageHeader } from '../components/ui';
import { ROLE_LABEL } from '../layout/nav';

export default function Home() {
  const { user } = useAuth();
  return (
    <>
      <PageHeader title={`Halo, ${user.name}`} subtitle={`Masuk sebagai ${ROLE_LABEL[user.role] || user.role}.`} />
      <p className="t-body muted">Pilih menu di sebelah kiri untuk mulai.</p>
    </>
  );
}
