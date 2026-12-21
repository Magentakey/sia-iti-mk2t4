import { useCallback, useEffect, useMemo, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import CalendarView from '../components/CalendarView';
import MeetingModal from '../components/MeetingModal';
import { Alert, Badge, Button, DataTable, PageHeader } from '../components/ui';
import { fmtDay } from './attendanceShared';
import { eventsByDate, rangeFor, todayLocal } from './calendarShared';
import { KRS_STATUS } from './krsShared';

// Warna kelas dari token --kelas-* (theme.css): latar penuh, teks putih.
const PALETTE = ['biru', 'hijau', 'toska', 'ungu', 'merah-muda', 'oranye', 'abu', 'indigo'].map((n) => [`var(--kelas-${n})`, 'var(--neutral-white)']);

/**
 * Jadwal saya. Dua tampilan: jadwal mingguan (slot kelas, GET /schedule/mine) dan kalender pembelajaran
 * (pertemuan 1 sampai 16 pada periode berjalan, GET /schedule/learning). Libur dan cuti bersama dari kalender
 * akademik ditandai karena tidak menghabiskan nomor pertemuan.
 */
export default function JadwalPage() {
  const { user } = useAuth();
  const isStudent = user.role === 'mahasiswa';
  const [tab, setTab] = useState('mingguan');
  return (
    <>
      <PageHeader title={isStudent ? 'Jadwal kuliah' : 'Jadwal mengajar'} subtitle="Jadwal mingguan kelas dan kalender pembelajaran per pertemuan." />
      <div className="toolbar" role="tablist">
        <Button role="tab" aria-selected={tab === 'mingguan'} variant={tab === 'mingguan' ? 'primary' : 'secondary'} onClick={() => setTab('mingguan')}>Jadwal mingguan</Button>
        <Button role="tab" aria-selected={tab === 'kalender'} variant={tab === 'kalender' ? 'primary' : 'secondary'} onClick={() => setTab('kalender')}>Kalender pembelajaran</Button>
      </div>
      {tab === 'mingguan' ? <Weekly isStudent={isStudent} /> : <Learning />}
    </>
  );
}

function Weekly({ isStudent }) {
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
    isStudent ? { key: 'lecturerName', header: 'Dosen', render: (r) => r.lecturerName || '-' } : null,
    isStudent ? { key: 'krsStatus', header: 'KRS', render: (r) => (r.krsStatus ? <Badge tone={KRS_STATUS[r.krsStatus][1]}>{KRS_STATUS[r.krsStatus][0]}</Badge> : '-') } : null,
  ].filter(Boolean);

  return (
    <>
      <p className="t-body muted">{data?.period ? `Periode ${data.period.label}` : 'Belum ada periode aktif.'}</p>
      {error && <Alert>{error}</Alert>}
      {isStudent && !loading && data?.entries.some((e) => e.krsStatus !== 'disetujui') && (
        <Alert tone="warning">Sebagian kelas belum disetujui sepenuhnya. Jadwal bisa berubah bila KRS ditolak.</Alert>
      )}
      <DataTable
        columns={columns} rows={(data?.entries || []).map((e, i) => ({ ...e, id: e.id || `${e.classId}-${i}` }))} loading={loading}
        empty={isStudent ? 'Belum ada kelas. Jadwal muncul setelah KRS diajukan.' : 'Anda belum mengampu kelas pada periode ini.'}
      />
    </>
  );
}

function Learning() {
  const today = todayLocal();
  const [data, setData] = useState(null);
  const [events, setEvents] = useState([]);
  const [error, setError] = useState('');
  const [ym, setYm] = useState(null); // dipilih setelah data periode dimuat
  const [params, setParams] = useSearchParams();
  const [open, setOpen] = useState(null); // { classId, number }
  const deepClass = params.get('kelas');
  const deepNumber = Number(params.get('pertemuan'));

  const load = useCallback(async () => {
    try {
      const res = await api('/schedule/learning');
      setData(res.data);
      const start = res.data.period?.classStartAt || today;
      setYm((cur) => cur || { year: Number(start.slice(0, 4)), month: Number(start.slice(5, 7)) - 1 });
    } catch (err) { setError(err.message); }
  }, [today]);

  useEffect(() => { load(); }, [load]);

  const [from, to] = useMemo(() => (ym ? rangeFor(ym.year, ym.month) : ['', '']), [ym]);
  useEffect(() => {
    if (!from) return;
    api(`/academic-events?from=${from}&to=${to}`).then((res) => setEvents(res.data.filter((e) => e.kind === 'libur' || e.kind === 'cuti_bersama'))).catch(() => setEvents([]));
  }, [from, to]);

  const items = useMemo(() => {
    const out = {};
    const colors = {};
    (data?.entries || []).forEach((e) => {
      colors[e.classId] ||= PALETTE[Object.keys(colors).length % PALETTE.length];
      const [bg, fg] = colors[e.classId];
      (out[e.date] ||= []).push({ key: `${e.classId}-${e.number}`, label: `${e.cancelled ? 'Batal · ' : ''}${e.startTime} ${e.courseCode} #${e.number}${e.examType ? ` ${e.examType.toUpperCase()}` : ''}${e.movedFromDate ? ' (dipindah)' : ''}${e.conflictWith?.length ? ' (bentrok)' : ''}`, title: `Pertemuan ${e.number}: ${e.courseCode} ${e.courseName} kelas ${e.className}, ${e.startTime}-${e.endTime}, ruang ${e.roomCode || '-'}${e.commentCount ? `, ${e.commentCount} komentar` : ''}`, count: e.commentCount, bg, fg, onClick: () => setOpen({ classId: e.classId, number: e.number }) });
    });
    const off = eventsByDate(events, from, to);
    Object.entries(off).forEach(([d, list]) => { out[d] = [...list, ...(out[d] || [])]; });
    return out;
  }, [data, events, from, to]);

  // Tautan dari notifikasi (?kelas=..&pertemuan=..) membuka detail pertemuan langsung.
  useEffect(() => {
    if (deepClass && deepNumber) {
      setOpen({ classId: deepClass, number: deepNumber });
      setParams({}, { replace: true });
    }
  }, [deepClass, deepNumber, setParams]);

  const legend = useMemo(() => {
    const seen = {};
    (data?.entries || []).forEach((e) => { seen[e.classId] ||= `${e.courseCode} ${e.courseName}`; });
    return Object.values(seen);
  }, [data]);

  const changes = (data?.entries || []).filter((e) => e.date >= today && (e.movedFromDate || e.cancelled || e.conflictWith?.length));

  return (
    <>
      {error && <Alert>{error}</Alert>}
      {changes.length > 0 && (
        <Alert tone="warning">
          Perubahan jadwal mendatang: {changes.slice(0, 5).map((e) => `${e.courseCode} #${e.number} ${fmtDay(e.date)} ${e.startTime}${e.cancelled ? ' dibatalkan' : ''}${e.movedFromDate ? `, dipindah dari ${fmtDay(e.movedFromDate)}` : ''}${e.conflictWith?.length ? `, bentrok dengan ${e.conflictWith.join(', ')}` : ''}`).join(' · ')}
          {changes.length > 5 ? ` · dan ${changes.length - 5} lainnya (lihat kalender)` : ''}
        </Alert>
      )}
      {data && !data.period && <Alert tone="warning">Belum ada periode aktif.</Alert>}
      {data?.period && (!data.period.classStartAt || !data.period.classEndAt) && <Alert tone="warning">Rentang perkuliahan periode ini belum ditetapkan, jadi pertemuan belum bisa dihitung.</Alert>}
      {data?.period?.classStartAt && (
        <p className="t-body muted">
          Periode {data.period.label}: kuliah {data.period.classStartAt} sampai {data.period.classEndAt}. Pertemuan 1 sampai 16 per kelas; libur dan cuti bersama dilewati.
        </p>
      )}
      {data && data.entries.length === 0 && data.period?.classStartAt && <Alert tone="info">Belum ada pertemuan. Kelas muncul setelah KRS diajukan (mahasiswa) atau bila Anda mengampu kelas yang berjadwal (dosen).</Alert>}
      {legend.length > 0 && <p className="t-caption muted">Kelas: {legend.join(' · ')}</p>}
      {data?.entries?.length > 0 && <p className="t-caption muted">Klik pertemuan di kalender untuk melihat detail dan komentar.</p>}
      {ym && <CalendarView year={ym.year} month={ym.month} onChange={(year, month) => setYm({ year, month })} itemsByDate={items} todayIso={today} />}
      {open && <MeetingModal classId={open.classId} number={open.number} onClose={() => { setOpen(null); load(); }} onChanged={load} />}
    </>
  );
}
