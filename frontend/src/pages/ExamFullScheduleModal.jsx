import { useEffect, useState } from 'react';
import { api } from '../api';
import { Alert, Badge, Button, DataTable, Modal, Select } from '../components/ui';
import { fmtDay } from './recordsShared';

/** Jadwal ujian lengkap satu prodi (semua mata kuliah). Staf Akademik dan Admin memilih prodi; Mahasiswa, Dosen, dan Staf Prodi hanya prodinya. Kontrak: GET /exam-sessions/full?kind=&programId=. */
export default function FullScheduleModal({ kind, onClose }) {
  const [programId, setProgramId] = useState('');
  const [d, setD] = useState(null);
  const [error, setError] = useState('');
  useEffect(() => {
    api(`/exam-sessions/full?kind=${kind}${programId ? `&programId=${programId}` : ''}`).then((r) => { setD(r.data); setError(''); }).catch((e) => setError(e.message));
  }, [kind, programId]);
  const columns = [
    { key: 'date', header: 'Tanggal', render: (r) => (r.session ? fmtDay(r.session.date) : <Badge tone="warning">Belum dijadwalkan</Badge>) },
    { key: 'time', header: 'Jam', render: (r) => (r.session ? `${r.session.startTime}-${r.session.endTime}` : '-') },
    { key: 'courseCode', header: 'Kode', mono: true },
    { key: 'courseName', header: 'Mata kuliah', render: (r) => `${r.courseName} (${r.className})` },
    { key: 'lecturerName', header: 'Dosen', render: (r) => r.lecturerName || '-' },
    { key: 'room', header: 'Ruang', render: (r) => r.session?.roomCode || '-' },
    { key: 'proctor', header: 'Pengawas', render: (r) => r.session?.proctorName || '-' },
  ];
  const label = d?.scope ? `${d.scope.code} ${d.scope.name}` : 'semua prodi';
  return (
    <Modal wide title={`Jadwal lengkap ${kind.toUpperCase()}`} onClose={onClose} footer={<Button variant="secondary" onClick={onClose}>Tutup</Button>}>
      <div className="stack-lg">
      {error && <Alert>{error}</Alert>}
      {d?.programs && <Select label="Prodi" value={programId} onChange={(e) => setProgramId(e.target.value)} options={[{ value: '', label: 'Semua prodi' }, ...d.programs.map((p) => ({ value: p.id, label: `${p.code} ${p.name}` }))]} />}
      {d && !d.period && <Alert tone="warning">Belum ada periode aktif.</Alert>}
      {d?.period && <p className="t-caption">Periode {d.period.label}, {label}: {d.scheduledCount} dari {d.items.length} kelas sudah dijadwalkan.</p>}
      <DataTable columns={columns} rows={(d?.items || []).map((r) => ({ ...r, id: r.classId }))} loading={!d && !error} empty="Belum ada kelas." />
      </div>
    </Modal>
  );
}
