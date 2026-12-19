import { useState } from 'react';
import { useAuth } from '../auth/AuthContext';
import RoomRequestsPanel from '../components/RoomRequestsPanel';
import { PageHeader, Select } from '../components/ui';
import { LettersMinePage } from './LettersPage';

/** Pengajuan: jenis Surat (mahasiswa) dan Ruang (mahasiswa, dosen, dan staf). */
export default function SubmissionsPage() {
  const { user } = useAuth();
  const kinds = [...(user.role === 'mahasiswa' ? [{ value: 'surat', label: 'Pengajuan surat' }] : []), { value: 'ruang', label: 'Pengajuan ruang' }];
  const [kind, setKind] = useState(kinds[0].value);
  return (
    <>
      <PageHeader title="Pengajuan" subtitle="Pilih jenis pengajuan: surat keterangan atau peminjaman ruang untuk kegiatan." />
      {kinds.length > 1 && <div className="toolbar"><Select label="Jenis pengajuan" value={kind} options={kinds} onChange={(e) => setKind(e.target.value)} /></div>}
      {kind === 'surat' ? <LettersMinePage embedded /> : <RoomRequestsPanel mode="mine" />}
    </>
  );
}
