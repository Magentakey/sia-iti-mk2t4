import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api';
import { Alert, Badge, DataTable, PageHeader } from '../components/ui';
import { fmtDay } from './attendanceShared';

const KIND_TONE = { kuliah: 'success', mingguan: 'info', ujian: 'warning', pinjaman: 'neutral', kegiatan: 'danger' };
const today = () => new Date().toLocaleDateString('en-CA'); // YYYY-MM-DD menurut jam perangkat

/** Pengatur ruang: filter pemilik, jenis, dan status; pilih satu ruang dan tanggal untuk melihat pemakaian seharian atau 7 hari ke depan (berpaginasi). */
export default function RoomPlannerPage() {
  const [filter, setFilter] = useState({ studyProgramId: '', type: '', status: 'aktif', q: '' });
  const [programs, setPrograms] = useState([]);
  const [rooms, setRooms] = useState(null);
  const [roomId, setRoomId] = useState('');
  const [date, setDate] = useState(today());
  const [day, setDay] = useState(null);
  const [week, setWeek] = useState(false); // false = satu hari, true = 7 hari sejak tanggal
  const [page, setPage] = useState(1);
  const [error, setError] = useState('');

  useEffect(() => {
    api('/study-programs?perPage=100').then((res) => setPrograms(res.data)).catch((err) => setError(err.message));
  }, []);

  useEffect(() => {
    let stale = false;
    const params = new URLSearchParams({ perPage: 100 });
    Object.entries(filter).forEach(([k, v]) => { if (v) params.set(k, v); });
    api(`/rooms?${params}`)
      .then((res) => { if (!stale) { setRooms(res.data); setError(''); } })
      .catch((err) => { if (!stale) setError(err.message); });
    return () => { stale = true; };
  }, [filter]);

  useEffect(() => {
    if (!roomId || !date) return undefined;
    let stale = false;
    api(`/rooms/${roomId}/day?date=${date}${week ? `&days=7&page=${page}&perPage=15` : ''}`)
      .then((res) => { if (!stale) { setDay({ ...res.data, meta: res.meta }); setError(''); } })
      .catch((err) => { if (!stale) { setDay(null); setError(err.message); } });
    return () => { stale = true; };
  }, [roomId, date, week, page]);

  const set = (key, value) => setFilter((f) => ({ ...f, [key]: value }));
  const owner = (r) => (r.studyProgramCode ? <Badge tone="info">{r.studyProgramCode}</Badge> : <Badge>Umum</Badge>);

  const roomColumns = [
    { key: 'code', header: 'Kode', mono: true },
    { key: 'name', header: 'Nama ruang' },
    { key: 'studyProgramCode', header: 'Pemilik', render: owner },
    { key: 'type', header: 'Jenis', render: (r) => (r.type === 'lab' ? 'Lab' : 'Teori') },
    { key: 'capacity', header: 'Kapasitas', num: true },
    { key: 'status', header: 'Status', render: (r) => <Badge tone={r.status === 'aktif' ? 'success' : 'neutral'}>{r.status}</Badge> },
    {
      key: '_pick', header: '',
      render: (r) => <button type="button" className="icon-btn" onClick={() => { setRoomId(r.id); setPage(1); }} aria-label={`Lihat jadwal ${r.code}`}>{roomId === r.id ? 'Dipilih' : 'Lihat jadwal'}</button>,
    },
  ];

  const dayColumns = [
    ...(week ? [{ key: 'date', header: 'Tanggal', render: (r) => fmtDay(r.date) }] : []),
    { key: 'startTime', header: 'Jam', render: (r) => (r.startTime ? `${r.startTime}-${r.endTime}` : 'Jam belum ditentukan') },
    { key: 'kind', header: 'Jenis', render: (r) => <Badge tone={KIND_TONE[r.kind]}>{r.kind === 'ujian' ? `Ujian ${r.label}` : r.label}</Badge> },
    { key: 'courseName', header: 'Mata kuliah', render: (r) => (r.kind === 'kegiatan' ? r.courseName : `${r.courseCode} ${r.courseName} (${r.className})`) },
    { key: 'programCode', header: 'Prodi', render: (r) => r.programCode || '-' },
    { key: 'lecturerName', header: 'Dosen', render: (r) => r.lecturerName || '-' },
  ];

  return (
    <>
      <PageHeader
        title="Pengatur ruang"
        subtitle="Ruang umum bisa diatur semua prodi; ruang milik prodi hanya oleh Staf Prodi pemiliknya. Ubah data ruang di Data master."
        actions={<Link to="/master/ruang">Data master ruang</Link>}
      />
      {error && <Alert>{error}</Alert>}
      <div className="toolbar toolbar-wide">
        <label className="field"><span className="t-label">Pemilik</span>
          <select className="input" value={filter.studyProgramId} onChange={(e) => set('studyProgramId', e.target.value)}>
            <option value="">Semua</option>
            <option value="umum">Umum</option>
            {programs.map((p) => <option key={p.id} value={p.id}>{p.code} - {p.name}</option>)}
          </select>
        </label>
        <label className="field"><span className="t-label">Jenis</span>
          <select className="input" value={filter.type} onChange={(e) => set('type', e.target.value)}>
            <option value="">Semua</option><option value="teori">Teori</option><option value="lab">Lab</option>
          </select>
        </label>
        <label className="field"><span className="t-label">Status</span>
          <select className="input" value={filter.status} onChange={(e) => set('status', e.target.value)}>
            <option value="">Semua</option><option value="aktif">Aktif</option><option value="nonaktif">Nonaktif</option>
          </select>
        </label>
        <label className="field"><span className="t-label">Cari kode atau nama</span>
          <input className="input" value={filter.q} onChange={(e) => set('q', e.target.value)} />
        </label>
      </div>
      <DataTable columns={roomColumns} rows={rooms || []} loading={!rooms && !error} empty="Tidak ada ruang yang cocok dengan filter." />
      {roomId && (
        <>
          <div className="toolbar toolbar-wide">
            <span className="t-body">Jadwal {day?.room ? `${day.room.code} (${day.room.studyProgramCode || 'Umum'})` : 'ruang'}</span>
            <label className="field"><span className="t-label">Tanggal</span>
              <input className="input" type="date" value={date} onChange={(e) => { setDate(e.target.value); setPage(1); }} />
            </label>
            <label className="field"><span className="t-label">Tampilan</span>
              <select className="input" value={week ? '7' : '1'} onChange={(e) => { setWeek(e.target.value === '7'); setPage(1); }}>
                <option value="1">Satu hari</option><option value="7">7 hari ke depan</option>
              </select>
            </label>
          </div>
          <DataTable columns={dayColumns} rows={(day?.entries || []).map((e, i) => ({ ...e, id: `${e.classId}-${e.startTime}-${i}` }))} loading={!day && !error} meta={week ? day?.meta : undefined} onPage={setPage} empty={week ? `Ruang kosong ${fmtDay(date)} sampai ${day?.to ? fmtDay(day.to) : '7 hari ke depan'}.` : `Ruang kosong pada ${fmtDay(date)}.`} />
        </>
      )}
    </>
  );
}
