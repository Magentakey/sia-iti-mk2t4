import { useEffect, useState } from 'react';
import { api } from '../api';
import { Alert, DataTable, PageHeader } from '../components/ui';
import { fmtScore } from './gradeShared';

/** KHS dan IPK mahasiswa. Hanya nilai yang sudah dikunci dosen. Kontrak: GET /grades/mine. */
export default function KhsPage() {
  const [data, setData] = useState(null);
  const [error, setError] = useState('');

  useEffect(() => {
    api('/grades/mine').then((res) => setData(res.data)).catch((err) => setError(err.message));
  }, []);

  const columns = [
    { key: 'courseCode', header: 'Kode', mono: true },
    { key: 'courseName', header: 'Mata kuliah' },
    { key: 'credits', header: 'SKS', num: true },
    { key: 'finalScore', header: 'Nilai', num: true, render: (r) => fmtScore(r.finalScore) },
    { key: 'letter', header: 'Huruf' },
    { key: 'points', header: 'Bobot', num: true, render: (r) => fmtScore(r.points) },
  ];

  return (
    <>
      <PageHeader
        title="Nilai dan KHS"
        subtitle={data ? `IPK ${data.gpa === null ? '-' : fmtScore(data.gpa)} · ${data.passedCredits} SKS lulus` : 'Nilai tampil setelah dosen mengunci nilai kelas.'}
      />
      {error && <Alert>{error}</Alert>}
      {data && data.semesters.length === 0 && <Alert tone="info">Belum ada nilai yang dikunci.</Alert>}
      {data?.semesters.map((s) => (
        <section key={s.periodId} style={{ marginBottom: 'var(--space-24)' }}>
          <h2 className="t-h20">{s.label}</h2>
          <p className="t-body muted">{s.credits} SKS · IPS {s.gpa === null ? '-' : fmtScore(s.gpa)}</p>
          <DataTable columns={columns.map((c) => ({ ...c, key: c.key }))} rows={s.courses.map((c) => ({ ...c, id: c.classId }))} />
        </section>
      ))}
    </>
  );
}
