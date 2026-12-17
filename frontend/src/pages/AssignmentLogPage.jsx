import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { api } from '../api';
import { Alert, Badge, PageHeader } from '../components/ui';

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
      <PageHeader title="Log pengumpulan" subtitle={data ? `${data.studentName} (${data.studentUsername}) · ${data.title}` : undefined} />
      <p className="t-body"><Link to={back}>Kembali ke tugas</Link></p>
      {error && <Alert>{error}</Alert>}
      {!data && !error && <p className="muted">Memuat…</p>}
      {data?.items.map((l) => (
        <div className="panel" key={l.id}>
          <div className="t-caption muted">
            {l.action === 'kirim' ? 'Kirim' : 'Kirim ulang'} · {wib(l.createdAt)} WIB {l.late && <Badge tone="warning">Terlambat</Badge>}
          </div>
          <p className="t-body" style={{ whiteSpace: 'pre-wrap' }}>{l.entry}</p>
        </div>
      ))}
    </>
  );
}
