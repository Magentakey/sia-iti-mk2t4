import { useState } from 'react';
import { useAuth } from '../auth/AuthContext';
import RoomRequestsPanel from '../components/RoomRequestsPanel';
import { PageHeader, Tabs } from '../components/ui';
import { LettersMinePage } from './LettersPage';

/** Pengajuan: jenis Surat (mahasiswa) dan Ruang (mahasiswa, dosen, dan staf). */
export default function SubmissionsPage() {
  const { user } = useAuth();
  const kinds = [...(user.role === 'mahasiswa' ? [{ key: 'surat', label: 'Pengajuan surat' }] : []), { key: 'ruang', label: 'Pengajuan ruang' }];
  const [kind, setKind] = useState(kinds[0].key);
  return (
    <>
      <PageHeader title="Pengajuan" subtitle="Pilih jenis pengajuan: surat keterangan atau peminjaman ruang untuk kegiatan." />
      {kinds.length > 1 && <Tabs tabs={kinds} active={kind} onChange={setKind} />}
      {kind === 'surat' ? <LettersMinePage embedded /> : <RoomRequestsPanel mode="mine" />}
    </>
  );
}
