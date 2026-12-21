import { useEffect, useState } from 'react';
import { api } from '../api';
import { Alert, Badge, Card, DataTable, EmptyState, PageHeader, StatTile } from '../components/ui';
import { fmtDay, fmtPercent } from './attendanceShared';

/** Kehadiran saya per kelas pada periode aktif. Kontrak: GET /attendance/mine. Layak ujian bila kehadiran minimal 75%. */
export default function AttendanceMinePage() {
  const [data, setData] = useState(null);
  const [error, setError] = useState('');

  // Muat ulang saat tab kembali dibuka, supaya isian dosen terlihat tanpa refresh manual.
  useEffect(() => {
    const load = () => api('/attendance/mine').then((res) => { setData(res.data); setError(''); }).catch((err) => setError(err.message));
    load();
    window.addEventListener('focus', load);
    return () => window.removeEventListener('focus', load);
  }, []);

  const columns = [
    { key: 'courseCode', header: 'Kode', mono: true },
    { key: 'courseName', header: 'Mata kuliah', render: (r) => `${r.courseName} (${r.className})` },
    { key: 'total', header: 'Pertemuan', num: true },
    { key: 'hadir', header: 'Hadir', num: true },
    { key: 'izin', header: 'Izin', num: true },
    { key: 'sakit', header: 'Sakit', num: true },
    { key: 'alpa', header: 'Alpa', num: true },
    { key: 'percent', header: 'Kehadiran', num: true, render: (r) => fmtPercent(r.percent) },
    {
      key: 'eligible', header: 'Ujian',
      render: (r) => (r.eligible === null ? '-' : <Badge tone={r.eligible ? 'success' : 'danger'}>{r.eligible ? 'Layak' : 'Belum layak'}</Badge>),
    },
  ];

  const classes = data?.classes || [];
  const sum = (k) => classes.reduce((n, c) => n + (c[k] || 0), 0);
  const atRisk = classes.filter((c) => c.eligible === false);
  const loadingData = !data && !error;

  return (
    <>
      <PageHeader
        title="Presensi"
        subtitle={data?.period ? `Periode ${data.period.label} · minimal ${data.minPercent}% hadir untuk layak ujian` : 'Belum ada periode aktif.'}
      />
      {error && <Alert>{error}</Alert>}
      <div className="stat-grid">
        <StatTile label="Hadir" value={sum('hadir')} hint="Total semua kelas" loading={loadingData} />
        <StatTile label="Sakit" value={sum('sakit')} hint="Total semua kelas" loading={loadingData} />
        <StatTile label="Izin" value={sum('izin')} hint="Total semua kelas" loading={loadingData} />
        <StatTile label="Alpa" value={sum('alpa')} hint="Total semua kelas" loading={loadingData} />
      </div>
      {atRisk.length > 0 && (
        <Alert tone="warning">
          {atRisk.length} mata kuliah di bawah {data.minPercent}%: {atRisk.map((c) => `${c.courseName} (${fmtPercent(c.percent)})`).join(', ')}. Layak ujian bila kehadiran minimal {data.minPercent}%.
        </Alert>
      )}
      <Card title="Rekap per mata kuliah">
        <DataTable columns={columns} rows={classes.map((c) => ({ ...c, id: c.classId }))} loading={loadingData} empty="Belum ada kelas dengan KRS yang disetujui." />
      </Card>
      {classes.filter((c) => c.meetings.length > 0).map((c) => (
        <Card key={c.classId} title={`${c.courseCode} ${c.courseName}`} subtitle="Pertemuan dan status kehadiran">
          <ul className="meeting-list">
            {c.meetings.map((m) => (
              <li key={m.number} className="t-body">
                <span className="t-num13">{m.number}.</span> {fmtDay(m.date)} <span className="muted">· {m.status}{m.ongoing ? ' (berlangsung)' : ''}</span>
              </li>
            ))}
          </ul>
        </Card>
      ))}
      {data && classes.length === 0 && <EmptyState title="Belum ada presensi">Presensi muncul setelah KRS disetujui dan perkuliahan berjalan.</EmptyState>}
    </>
  );
}
