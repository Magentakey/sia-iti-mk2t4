import { useEffect, useState } from 'react';
import { useParams } from 'react-router-dom';
import { api } from '../api';
import { Alert, Badge, Card, EmptyState, PageHeader, Skeleton } from '../components/ui';

const wib = (iso) => new Date(iso).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta', dateStyle: 'medium', timeStyle: 'medium' });

/** Riwayat kiriman satu Mahasiswa pada satu tugas (Dosen pengampu). */
export function AssignmentLogPage() {
  const { classId, no, assignmentId, studentId } = useParams();
  const [data, setData] = useState(null);
  const [error, setError] = useState('');

  useEffect(() => {
    api(`/class-assignments/${assignmentId}/submissions/${studentId}/log`)
      .then((res) => { setData(res.data); setError(''); })
      .catch((e) => setError(e.message));
  }, [assignmentId, studentId]);

  const back = Number(no) ? `/kelas-saya/${classId}/pertemuan/${no}/tugas` : `/kelas-saya/${classId}/materi`;

  return (
    <>
      <PageHeader title="Log pengumpulan" subtitle={data ? `${data.studentName} (${data.studentUsername}) · ${data.title}` : undefined}
        breadcrumb={[{ label: 'Beranda', to: '/' }, { label: 'Kelas saya', to: '/kelas-saya' }, { label: 'Tugas', to: back }, { label: 'Log pengumpulan' }]} />
      {error && <Alert>{error}</Alert>}
      {!data && !error && <Card><div className="stack"><Skeleton width="30%" /><Skeleton width="80%" /><Skeleton width="65%" /></div></Card>}
      {data?.items.length === 0 && <Card><EmptyState title="Belum ada kiriman">Riwayat muncul setelah mahasiswa mengumpulkan tugas.</EmptyState></Card>}
      {data?.items.map((l) => (
        <Card key={l.id}>
          <div className="item-head">
            <span className="t-body-m">{l.action === 'kirim' ? 'Kirim' : 'Kirim ulang'}</span>
            <span className="t-caption muted">{wib(l.createdAt)} WIB</span>
            {l.late && <Badge tone="warning">Terlambat</Badge>}
          </div>
          <p className="t-body pre-wrap mt-8">{l.entry}</p>
        </Card>
      ))}
    </>
  );
}
