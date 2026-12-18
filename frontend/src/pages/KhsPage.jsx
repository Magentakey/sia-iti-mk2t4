import { useEffect, useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { DownloadSimple } from '@phosphor-icons/react';
import { api } from '../api';
import { Alert, Badge, Button, DataTable, PageHeader, Select } from '../components/ui';
import { downloadFile } from './billingShared';
import { fmtScore } from './gradeShared';

/**
 * Nilai mahasiswa: KHS per semester (IPS, IPK kumulatif) dan transkrip lengkap seluruh semester.
 * Hanya nilai yang sudah dikunci dosen. Kontrak: GET /grades/mine.
 */
export default function KhsPage() {
  const [data, setData] = useState(null);
  const [error, setError] = useState('');
  const [tab, setTab] = useState('khs');
  const [periodId, setPeriodId] = useState('');

  useEffect(() => {
    api('/grades/mine').then((res) => {
      setData(res.data);
      const last = res.data.semesters[res.data.semesters.length - 1];
      setPeriodId(last?.periodId || '');
    }).catch((err) => setError(err.message));
  }, []);

  const semester = useMemo(() => data?.semesters.find((s) => s.periodId === periodId), [data, periodId]);
  const ipk = data?.gpa === null || data?.gpa === undefined ? '-' : fmtScore(data.gpa);

  const courseCols = [
    { key: 'courseCode', header: 'Kode', mono: true },
    { key: 'courseName', header: 'Mata kuliah' },
    { key: 'credits', header: 'SKS', num: true },
    { key: 'finalScore', header: 'Nilai', num: true, render: (r) => fmtScore(r.finalScore) },
    { key: 'letter', header: 'Huruf' },
    { key: 'points', header: 'Bobot', num: true, render: (r) => fmtScore(r.points) },
  ];
  const transcriptCols = [
    { key: 'period', header: 'Periode' },
    ...courseCols.slice(0, 3),
    { key: 'letter', header: 'Huruf' },
    { key: 'points', header: 'Bobot', num: true, render: (r) => fmtScore(r.points) },
    { key: 'status', header: 'Keterangan', render: (r) => (
      <>
        {r.passed ? <Badge tone="success">Lulus</Badge> : <Badge tone="danger">Belum lulus</Badge>}
        {r.attempts > 1 && <span className="t-caption muted"> diulang {r.attempts - 1}x, nilai terbaik</span>}
      </>
    ) },
  ];

  return (
    <>
      <PageHeader
        title="Nilai, KHS, dan transkrip"
        subtitle={data ? `IPK ${ipk} · ${data.passedCredits} SKS lulus dari ${data.totalCredits} SKS ditempuh` : 'Nilai tampil setelah dosen mengunci nilai kelas.'}
      />
      {error && <Alert>{error}</Alert>}
      {data?.pendingEvaluations?.length > 0 && (
        <Alert tone="warning">
          Nilai {data.pendingEvaluations.length} kelas tertahan sampai kuesioner EDOM diisi ({data.pendingEvaluations.map((p) => p.courseName).join(', ')}). IPK di bawah belum lengkap. <Link to="/evaluasi">Isi EDOM</Link>
        </Alert>
      )}
      {data?.deferred?.length > 0 && (
        <Alert tone="warning">
          Nilai tunda (T), belum masuk IPK: {data.deferred.map((d) => `${d.courseName} (lengkap sampai ${new Date(d.until).toLocaleDateString('id-ID')})`).join(', ')}.
        </Alert>
      )}
      <div className="toolbar no-print" role="tablist">
        <Button role="tab" aria-selected={tab === 'khs'} variant={tab === 'khs' ? 'primary' : 'secondary'} onClick={() => setTab('khs')}>KHS per semester</Button>
        <Button role="tab" aria-selected={tab === 'transkrip'} variant={tab === 'transkrip' ? 'primary' : 'secondary'} onClick={() => setTab('transkrip')}>Transkrip lengkap</Button>
        <Button variant="secondary" onClick={() => window.print()}>Cetak / simpan PDF</Button>
        <Button variant="secondary" icon={DownloadSimple} disabled={!data || data.semesters.length === 0} onClick={() => downloadFile('/grades/mine/export', 'khs.csv').catch((err) => setError(err.message))}>Unduh CSV</Button>
      </div>
      {data && data.semesters.length === 0 && <Alert tone="info">Belum ada nilai yang dikunci.</Alert>}

      {tab === 'khs' && data && data.semesters.length > 0 && (
        <>
          <Select
            label="Semester" value={periodId} onChange={(e) => setPeriodId(e.target.value)}
            options={data.semesters.map((s) => ({ value: s.periodId, label: s.label }))}
          />
          {semester && (
            <>
              <p className="t-body-m" style={{ margin: 'var(--space-16) 0' }}>
                IPS {fmtScore(semester.gpa)} · {semester.credits} SKS semester ini · IPK sampai semester ini {fmtScore(semester.cumulativeGpa)} · {semester.cumulativeCredits} SKS lulus kumulatif
              </p>
              <DataTable columns={courseCols} rows={semester.courses.map((c) => ({ ...c, id: c.classId }))} />
            </>
          )}
        </>
      )}

      {tab === 'transkrip' && data && data.transcript.length > 0 && (
        <>
          <p className="t-body-m" style={{ margin: 'var(--space-16) 0' }}>
            IPK {ipk} · {data.passedCredits} SKS lulus · {data.transcript.length} mata kuliah. Setiap mata kuliah memakai nilai terbaik.
          </p>
          <DataTable columns={transcriptCols} rows={data.transcript.map((t) => ({ ...t, id: `${t.courseCode}-${t.period}` }))} />
          <h2 className="t-h20" style={{ margin: 'var(--space-24) 0 var(--space-12)' }}>Ringkasan per semester</h2>
          <DataTable
            columns={[
              { key: 'label', header: 'Periode' },
              { key: 'credits', header: 'SKS', num: true },
              { key: 'gpa', header: 'IPS', num: true, render: (s) => fmtScore(s.gpa) },
              { key: 'cumulativeCredits', header: 'SKS lulus kumulatif', num: true },
              { key: 'cumulativeGpa', header: 'IPK kumulatif', num: true, render: (s) => fmtScore(s.cumulativeGpa) },
            ]}
            rows={data.semesters.map((s) => ({ ...s, id: s.periodId }))}
          />
        </>
      )}
    </>
  );
}
