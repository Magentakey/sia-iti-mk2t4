import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api';
import { Alert, Badge, Button, DataTable, PageHeader } from '../components/ui';
import { fmtDay } from './attendanceShared';

const DAYS = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

function shiftWeek(from, days) {
  const d = new Date(`${from}T00:00:00Z`);
  d.setUTCDate(d.getUTCDate() + days);
  return d.toISOString().slice(0, 10);
}

/** Jadwal seluruh akademik untuk Staf Akademik. Kontrak: GET /schedule/academic. */
export default function AcademicSchedulePage() {
  const [filter, setFilter] = useState({ week: '', programId: '', day: '', roomId: '', lecturerId: '', onlyClashes: false });
  const [data, setData] = useState(null);
  const [error, setError] = useState('');

  useEffect(() => {
    let stale = false;
    const params = new URLSearchParams();
    Object.entries(filter).forEach(([key, value]) => { if (value) params.set(key, value === true ? '1' : value); });
    api(`/schedule/academic?${params}`)
      .then((res) => { if (!stale) { setData(res.data); setError(''); } })
      .catch((err) => { if (!stale) setError(err.message); });
    return () => { stale = true; };
  }, [filter]);

  const set = (key, value) => setFilter((f) => ({ ...f, [key]: value }));
  const select = (key, label, options) => (
    <label className="field"><span className="t-label">{label}</span>
      <select className="input" value={filter[key]} onChange={(e) => set(key, e.target.value)}>
        <option value="">Semua</option>
        {options.map((o) => <option key={o.id} value={o.id}>{o.label}</option>)}
      </select>
    </label>
  );

  const columns = [
    { key: 'date', header: 'Tanggal', render: (r) => <>{fmtDay(r.date)}{r.movedFromDate && <div className="t-caption muted">Dipindah dari {fmtDay(r.movedFromDate)}</div>}</> },
    { key: 'startTime', header: 'Jam', render: (r) => `${r.startTime}-${r.endTime}` },
    { key: 'roomCode', header: 'Ruang', render: (r) => r.roomCode || '-' },
    { key: 'courseName', header: 'Mata kuliah', render: (r) => <Link to={`/presensi/kelas/${r.classId}`}>{r.courseCode} {r.courseName} ({r.className})</Link> },
    { key: 'programCode', header: 'Prodi' },
    { key: 'lecturerName', header: 'Dosen', render: (r) => r.lecturerName || '-' },
    { key: 'number', header: 'Ke', num: true, render: (r) => `${r.number}${r.examType ? ` ${r.examType.toUpperCase()}` : ''}` },
    {
      key: 'clashes', header: 'Status',
      render: (r) => {
        if (r.cancelled) return <Badge tone="neutral">Dibatalkan</Badge>;
        if (r.clashes.length === 0) return <Badge tone="success">Aman</Badge>;
        return r.clashes.map((c) => <div key={`${c.courseCode}-${c.className}`}><Badge tone="danger">Bentrok {c.types.join(' & ')}: {c.courseCode} ({c.className})</Badge></div>);
      },
    },
  ];

  return (
    <>
      <PageHeader title="Jadwal akademik" subtitle={data?.period ? `Periode ${data.period.label} · seluruh prodi` : 'Belum ada periode aktif.'} />
      {error && <Alert>{error}</Alert>}
      {data?.clashCount > 0 && <Alert tone="warning">{data.clashCount} pertemuan bentrok pada periode ini.</Alert>}
      <div className="toolbar toolbar-wide">
        {select('programId', 'Prodi', data?.options.programs || [])}
        {select('day', 'Hari', DAYS.map((label, i) => ({ id: String(i + 1), label })))}
        {select('roomId', 'Ruang', data?.options.rooms || [])}
        {select('lecturerId', 'Dosen', data?.options.lecturers || [])}
        <label className="field"><span className="t-label">Hanya bentrok (seluruh periode)</span>
          <input type="checkbox" checked={filter.onlyClashes} onChange={(e) => set('onlyClashes', e.target.checked)} />
        </label>
      </div>
      {!filter.onlyClashes && data?.week && (
        <div className="toolbar toolbar-wide">
          <Button onClick={() => set('week', shiftWeek(data.week.from, -7))}>Minggu sebelumnya</Button>
          <span className="t-body">{fmtDay(data.week.from)} sampai {fmtDay(data.week.to)}</span>
          <Button onClick={() => set('week', shiftWeek(data.week.from, 7))}>Minggu berikutnya</Button>
        </div>
      )}
      <DataTable
        columns={columns}
        rows={(data?.items || []).map((i) => ({ ...i, id: `${i.classId}-${i.number}` }))}
        loading={!data && !error}
        empty={filter.onlyClashes ? 'Tidak ada jadwal yang bentrok.' : 'Tidak ada pertemuan pada minggu ini.'}
      />
    </>
  );
}
