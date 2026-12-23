import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api';
import { Alert, Badge, Card, DataTable, Input, PageHeader, Select } from '../components/ui';
import { fmtDay } from './attendanceShared';

const KIND_TONE = { kuliah: 'success', mingguan: 'info', ujian: 'warning', pinjaman: 'neutral', kegiatan: 'danger' };
const today = () => new Date().toLocaleDateString('en-CA'); // YYYY-MM-DD menurut jam perangkat

/** Pengatur ruang: filter pemilik, jenis, dan status; pilih satu ruang dan tanggal untuk melihat pemakaian seharian atau 7 hari, 30 hari, atau semua jadwal ke depan (berpaginasi). */
export default function RoomPlannerPage() {
  const [filter, setFilter] = useState({ studyProgramId: '', type: '', status: 'aktif', q: '' });
  const [programs, setPrograms] = useState([]);
  const [rooms, setRooms] = useState(null);
  const [roomId, setRoomId] = useState('');
  const [date, setDate] = useState(today());
  const [day, setDay] = useState(null);
  const [range, setRange] = useState('1'); // '1' | '7' | '30' | 'all', dihitung sejak tanggal
  const multi = range !== '1';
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
    api(`/rooms/${roomId}/day?date=${date}${multi ? `&days=${range}&page=${page}&perPage=15` : ''}`)
      .then((res) => { if (!stale) { setDay({ ...res.data, meta: res.meta }); setError(''); } })
      .catch((err) => { if (!stale) { setDay(null); setError(err.message); } });
    return () => { stale = true; };
  }, [roomId, date, range, multi, page]);

  const set = (key, value) => setFilter((f) => ({ ...f, [key]: value }));
  const owner = (r) => (r.studyProgramCode ? <Badge tone="info">{r.studyProgramCode}</Badge> : <Badge>Umum</Badge>);

  const roomColumns = [
    { key: 'code', header: 'Kode', mono: true },
    { key: 'name', header: 'Nama ruang' },
    { key: 'studyProgramCode', header: 'Pemilik', render: owner },
    { key: 'type', header: 'Jenis', render: (r) => (r.type === 'lab' ? 'Lab' : 'Teori') },
    { key: 'capacity', header: 'Kapasitas', num: true },
    { key: 'status', header: 'Status', render: (r) => <Badge tone={r.status === 'aktif' ? 'success' : 'neutral'}>{r.status === 'aktif' ? 'Aktif' : 'Nonaktif'}</Badge> },
    {
      key: '_pick', header: '',
      render: (r) => <button type="button" className="link-btn" aria-pressed={roomId === r.id} onClick={() => { setRoomId(r.id); setPage(1); }} aria-label={`Lihat jadwal ${r.code}`}>{roomId === r.id ? 'Dipilih' : 'Lihat jadwal'}</button>,
    },
  ];

  const dayColumns = [
    ...(multi ? [{ key: 'date', header: 'Tanggal', render: (r) => fmtDay(r.date) }] : []),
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
        actions={<Link className="btn btn-secondary" to="/master/ruang">Data master ruang</Link>}
      />
      {error && <Alert>{error}</Alert>}
      <Card>
        <div className="filter-grid filter-flush">
          <Select label="Pemilik" value={filter.studyProgramId} onChange={(e) => set('studyProgramId', e.target.value)}
            options={[{ value: '', label: 'Semua' }, { value: 'umum', label: 'Umum' }, ...programs.map((p) => ({ value: p.id, label: `${p.code} - ${p.name}` }))]} />
          <Select label="Jenis" value={filter.type} onChange={(e) => set('type', e.target.value)}
            options={[{ value: '', label: 'Semua' }, { value: 'teori', label: 'Teori' }, { value: 'lab', label: 'Lab' }]} />
          <Select label="Status" value={filter.status} onChange={(e) => set('status', e.target.value)}
            options={[{ value: '', label: 'Semua' }, { value: 'aktif', label: 'Aktif' }, { value: 'nonaktif', label: 'Nonaktif' }]} />
          <Input label="Cari kode atau nama" value={filter.q} onChange={(e) => set('q', e.target.value)} />
        </div>
      </Card>
      <DataTable columns={roomColumns} rows={rooms || []} loading={!rooms && !error} empty="Tidak ada ruang yang cocok dengan filter." />
      {roomId && (
        <>
          <h2 className="t-h16 section-title">Jadwal {day?.room ? `${day.room.code} (${day.room.studyProgramCode || 'Umum'})` : 'ruang'}</h2>
          <Card>
            <div className="filter-grid filter-flush">
              <Input label="Tanggal" type="date" value={date} onChange={(e) => { setDate(e.target.value); setPage(1); }} />
              <Select label="Tampilan" value={range} onChange={(e) => { setRange(e.target.value); setPage(1); }}
                options={[{ value: '1', label: 'Satu hari' }, { value: '7', label: '7 hari ke depan' }, { value: '30', label: '30 hari ke depan' }, { value: 'all', label: 'Semua' }]} />
            </div>
          </Card>
          <DataTable columns={dayColumns} rows={(day?.entries || []).map((e, i) => ({ ...e, id: `${e.classId}-${e.startTime}-${i}` }))} loading={!day && !error} meta={multi ? day?.meta : undefined} onPage={setPage} empty={multi ? `Ruang kosong ${fmtDay(date)} sampai ${day?.to ? fmtDay(day.to) : 'akhir rentang'}.` : `Ruang kosong pada ${fmtDay(date)}.`} />
        </>
      )}
    </>
  );
}
