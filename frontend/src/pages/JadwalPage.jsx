import { useEffect, useState } from 'react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { Alert, Badge, DataTable, PageHeader } from '../components/ui';
import { KRS_STATUS } from './krsShared';

/** Jadwal saya: Mahasiswa dari KRS yang sudah diajukan, Dosen dari kelas yang diampu. Kontrak: GET /schedule/mine. */
export default function JadwalPage() {
  const { user } = useAuth();
  const isStudent = user.role === 'mahasiswa';
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    api('/schedule/mine')
      .then((res) => setData(res.data))
      .catch((err) => setError(err.message))
      .finally(() => setLoading(false));
  }, []);

  const columns = [
    { key: 'dayLabel', header: 'Hari' },
    { key: 'time', header: 'Jam', mono: true, render: (r) => `${r.startTime}-${r.endTime}` },
    { key: 'courseName', header: 'Mata kuliah', render: (r) => `${r.courseCode} ${r.courseName}` },
    { key: 'className', header: 'Kelas' },
    { key: 'roomCode', header: 'Ruang', render: (r) => `${r.roomCode}` },
    isStudent
      ? { key: 'lecturerName', header: 'Dosen', render: (r) => r.lecturerName || '-' }
      : null,
    isStudent
      ? { key: 'krsStatus', header: 'KRS', render: (r) => (r.krsStatus ? <Badge tone={KRS_STATUS[r.krsStatus][1]}>{KRS_STATUS[r.krsStatus][0]}</Badge> : '-') }
      : null,
  ].filter(Boolean);

  return (
    <>
      <PageHeader
        title={isStudent ? 'Jadwal kuliah' : 'Jadwal mengajar'}
        subtitle={data?.period ? `Periode ${data.period.label}` : 'Belum ada periode aktif.'}
      />
      {error && <Alert>{error}</Alert>}
      {isStudent && !loading && data?.entries.some((e) => e.krsStatus !== 'disetujui') && (
        <Alert tone="warning">Sebagian kelas belum disetujui sepenuhnya. Jadwal bisa berubah bila KRS ditolak.</Alert>
      )}
      <DataTable
        columns={columns} rows={data?.entries || []} loading={loading}
        empty={isStudent ? 'Belum ada kelas. Jadwal muncul setelah KRS diajukan.' : 'Anda belum mengampu kelas pada periode ini.'}
      />
    </>
  );
}
