import { useEffect, useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { DownloadSimple } from '@phosphor-icons/react';
import { api } from '../api';
import { Alert, Badge, Button, Card, DataTable, PageHeader, Select, StatTile, Tabs } from '../components/ui';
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
        actions={(
          <div className="header-actions no-print">
            <Button variant="secondary" onClick={() => window.print()}>Cetak / simpan PDF</Button>
            <Button variant="secondary" icon={DownloadSimple} disabled={!data || data.semesters.length === 0} onClick={() => downloadFile('/grades/mine/export', 'khs.csv').catch((err) => setError(err.message))}>Unduh CSV</Button>
          </div>
        )}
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
      <div className="no-print">
        <Tabs tabs={[{ key: 'khs', label: 'KHS per semester' }, { key: 'transkrip', label: 'Transkrip lengkap' }]} active={tab} onChange={setTab} />
      </div>
      {!data && !error && <div className="stat-grid">{[0, 1, 2, 3].map((i) => <StatTile key={i} label="" loading />)}</div>}
      {data && data.semesters.length === 0 && <Alert tone="info">Belum ada nilai yang dikunci.</Alert>}

      {tab === 'khs' && data && data.semesters.length > 0 && (
        <>
          <div className="no-print">
            <Card>
              <div className="filter-grid filter-flush">
                <Select
                  label="Semester" value={periodId} onChange={(e) => setPeriodId(e.target.value)}
                  options={data.semesters.map((s) => ({ value: s.periodId, label: s.label }))}
                />
              </div>
            </Card>
          </div>
          {semester && (
            <>
              <div className="stat-grid">
                <StatTile label="IPS" value={fmtScore(semester.gpa)} hint="Indeks prestasi semester ini" />
                <StatTile label="SKS semester" value={semester.credits} hint={`${semester.courses.length} mata kuliah`} />
                <StatTile label="IPK" value={fmtScore(semester.cumulativeGpa)} hint="Sampai semester ini" />
                <StatTile label="SKS lulus" value={semester.cumulativeCredits} hint="Kumulatif" />
              </div>
              <Card title={`KHS ${semester.label}`}>
                <DataTable columns={courseCols} rows={semester.courses.map((c) => ({ ...c, id: c.classId }))} />
              </Card>
            </>
          )}
        </>
      )}

      {tab === 'transkrip' && data && data.transcript.length > 0 && (
        <>
          <div className="stat-grid">
            <StatTile label="IPK" value={ipk} hint={`${data.totalCredits} SKS ditempuh`} />
            <StatTile label="SKS lulus" value={data.passedCredits} />
            <StatTile label="Mata kuliah" value={data.transcript.length} hint="Memakai nilai terbaik" />
            <StatTile label="Semester" value={data.semesters.length} />
          </div>
          <Card title="Transkrip lengkap">
            <DataTable columns={transcriptCols} rows={data.transcript.map((t) => ({ ...t, id: `${t.courseCode}-${t.period}` }))} />
          </Card>
          <Card title="Ringkasan per semester">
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
          </Card>
        </>
      )}
    </>
  );
}
