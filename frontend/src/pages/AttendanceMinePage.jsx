import { useEffect, useState } from 'react';
import { api } from '../api';
import { Alert, Badge, DataTable, PageHeader } from '../components/ui';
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

  return (
    <>
      <PageHeader
        title="Presensi"
        subtitle={data?.period ? `Periode ${data.period.label} · minimal ${data.minPercent}% hadir untuk layak ujian` : 'Belum ada periode aktif.'}
      />
      {error && <Alert>{error}</Alert>}
      <DataTable columns={columns} rows={(data?.classes || []).map((c) => ({ ...c, id: c.classId }))} loading={!data && !error} empty="Belum ada kelas dengan KRS yang disetujui." />
      {data?.classes.filter((c) => c.meetings.length > 0).map((c) => (
        <section key={c.classId} style={{ marginTop: 'var(--space-24)' }}>
          <h2 className="t-h20">{c.courseCode} {c.courseName}</h2>
          <p className="t-body muted">
            {c.meetings.map((m) => `${m.number}. ${fmtDay(m.date)}: ${m.status}${m.ongoing ? ' (berlangsung)' : ''}`).join(' · ')}
          </p>
        </section>
      ))}
    </>
  );
}
