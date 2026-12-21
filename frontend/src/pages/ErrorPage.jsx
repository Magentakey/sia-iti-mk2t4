import { Link } from 'react-router-dom';
import { LockKey, MagnifyingGlass } from '@phosphor-icons/react';
import { EmptyState } from '../components/ui';

const KINDS = {
  403: { icon: LockKey, title: 'Anda tidak punya akses ke halaman ini', text: 'Halaman ini tidak tersedia untuk role akun Anda.' },
  404: { icon: MagnifyingGlass, title: 'Halaman tidak ditemukan', text: 'Alamat yang Anda buka tidak ada atau sudah dipindah.' },
};

/** Halaman error di dalam kerangka aplikasi (Figma A1: halaman error). */
export default function ErrorPage({ kind = 404 }) {
  const { icon, title, text } = KINDS[kind] || KINDS[404];
  return (
    <EmptyState icon={icon} title={title}>
      <p className="muted">{text}</p>
      <Link to="/" className="btn btn-primary">Kembali ke Beranda</Link>
    </EmptyState>
  );
}
