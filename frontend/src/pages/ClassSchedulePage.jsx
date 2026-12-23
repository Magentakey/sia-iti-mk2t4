import { useCallback, useEffect, useState } from 'react';
import { CalendarPlus, Plus, Trash } from '@phosphor-icons/react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import RefSelect from '../components/RefSelect';
import { Alert, Button, Card, DataTable, Input, Modal, PageHeader, Select } from '../components/ui';
import { DAYS, endAfter, scheduleText } from './scheduleShared';

const PER_PAGE = 10;
const WRITE_ROLES = ['staf_akademik', 'staf_prodi']; // Admin hanya membaca
const emptySlot = (minutes = 100) => ({ day: '1', startTime: '08:00', endTime: endAfter('08:00', minutes), roomId: '' });

/** Jadwal kelas per periode. Kontrak: docs/openapi.yaml (GET/PUT /class-offerings/{id}/schedules). Bentrok diputuskan server. */
export default function ClassSchedulePage() {
  const { user } = useAuth();
  const canWrite = WRITE_ROLES.includes(user.role);
  const canEdit = (row) => canWrite && (user.role !== 'staf_prodi' || (Boolean(user.studyProgramId) && row.studyProgramId === user.studyProgramId));

  const [periods, setPeriods] = useState([]);
  const [periodId, setPeriodId] = useState('');
  const [rows, setRows] = useState([]);
  const [meta, setMeta] = useState(null);
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [editing, setEditing] = useState(null); // { cls, slots, errors, error, saving }

  useEffect(() => {
    api('/academic-periods?perPage=100').then((res) => {
      setPeriods(res.data);
      const active = res.data.find((p) => p.status === 'aktif') || res.data[0];
      setPeriodId(active ? active.id : '');
    }).catch((err) => setError(err.message));
  }, []);

  const load = useCallback(async () => {
    if (!periodId) return;
    try {
      const qs = new URLSearchParams({ page, perPage: PER_PAGE, periodId });
      const res = await api(`/class-offerings?${qs}`);
      setRows(res.data);
      setMeta(res.meta);
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  }, [page, periodId]);

  useEffect(() => { load(); }, [load]);

  function open(cls) {
    setEditing({
      cls, errors: {}, error: '', saving: false,
      slots: cls.schedule.length
        ? cls.schedule.map((s) => ({ day: String(s.day), startTime: s.startTime, endTime: s.endTime, roomId: s.roomId, roomCode: s.roomCode }))
        : [emptySlot(cls.defaultMinutes)],
    });
  }

  const setSlot = (i, patch) => setEditing((e) => ({ ...e, slots: e.slots.map((s, k) => (k === i ? { ...s, ...patch } : s)) }));

  async function submit(e) {
    e.preventDefault();
    setEditing((x) => ({ ...x, saving: true, error: '', errors: {} }));
    try {
      await api(`/class-offerings/${editing.cls.id}/schedules`, {
        method: 'PUT',
        body: { slots: editing.slots.map((s) => ({ day: Number(s.day), startTime: s.startTime, endTime: s.endTime, roomId: s.roomId })) },
      });
      setEditing(null);
      setNotice('Jadwal disimpan.');
      load();
    } catch (err) {
      const details = err.payload?.error?.details || {};
      const errors = {};
      Object.entries(details).forEach(([k, v]) => { errors[k] = v[0]; });
      setEditing((x) => ({ ...x, saving: false, errors, error: Object.keys(errors).length ? 'Periksa baris yang ditandai.' : err.message }));
    }
  }

  const columns = [
    { key: 'courseCode', header: 'Kode', mono: true },
    { key: 'courseName', header: 'Mata kuliah' },
    { key: 'name', header: 'Kelas' },
    { key: 'lecturerName', header: 'Dosen', render: (r) => r.lecturerName || '-' },
    { key: 'schedule', header: 'Jadwal', render: (r) => (r.schedule.length ? scheduleText(r.schedule) : <span className="muted">Belum dijadwalkan</span>) },
    ...(canWrite ? [{
      key: '_act', header: '',
      render: (r) => canEdit(r) && (
        <button className="icon-btn" onClick={() => open(r)} aria-label={`Atur jadwal ${r.courseCode} kelas ${r.name}`}><CalendarPlus size={18} /></button>
      ),
    }] : []),
  ];

  return (
    <>
      <PageHeader title="Jadwal kelas" subtitle={canWrite ? 'Atur hari, jam, dan ruang tiap kelas. Bentrok ruang dan dosen ditolak server.' : 'Jadwal kelas per periode.'} />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <Card>
        <div className="filter-grid filter-flush">
          <Select
            label="Periode" value={periodId}
            onChange={(e) => { setPage(1); setLoading(true); setPeriodId(e.target.value); }}
            options={periods.map((p) => ({ value: p.id, label: `${p.academicYear} ${p.semester}` }))}
          />
        </div>
      </Card>
      <DataTable columns={columns} rows={rows} loading={loading} meta={meta} onPage={setPage} empty="Belum ada kelas pada periode ini." />

      {editing && (
        <Modal
          wide
          title={`Jadwal ${editing.cls.courseCode} kelas ${editing.cls.name}`}
          onClose={() => setEditing(null)}
          footer={(
            <>
              <Button variant="secondary" type="button" onClick={() => setEditing(null)}>Batal</Button>
              <Button type="submit" form="schedule-form" disabled={editing.saving}>{editing.saving ? 'Menyimpan...' : 'Simpan'}</Button>
            </>
          )}
        >
          <form id="schedule-form" className="form-grid" onSubmit={submit} noValidate>
            {editing.error && <Alert>{editing.error}</Alert>}
            <p className="t-body muted">Kuota {editing.cls.quota}. Satu kelas punya satu jadwal mingguan (satu hari). Ruang harus aktif dan kapasitasnya cukup. Jam selesai terisi otomatis {editing.cls.defaultMinutes} menit setelah jam mulai (1 SKS = 50 menit) dan boleh diubah. Kosongkan baris untuk menghapus jadwal. Untuk dua jadwal berbeda, buat kelas A dan kelas B.</p>
            {editing.slots.map((s, i) => (
              <div key={i} className="slot-row">
                <div className="slot-fields">
                <Select label="Hari" value={s.day} onChange={(e) => setSlot(i, { day: e.target.value })} options={DAYS} />
                <Input label="Mulai" type="time" value={s.startTime} onChange={(e) => setSlot(i, { startTime: e.target.value, endTime: endAfter(e.target.value, editing.cls.defaultMinutes) || s.endTime })} error={editing.errors[`slots.${i}.startTime`]} />
                <Input label="Selesai" type="time" value={s.endTime} onChange={(e) => setSlot(i, { endTime: e.target.value })} error={editing.errors[`slots.${i}.endTime`]} />
                <RefSelect
                  label="Ruang" endpoint="/rooms" optionLabel={(o) => `${o.code} (${o.capacity})`} value={s.roomId}
                  currentLabel={s.roomCode} onChange={(e) => setSlot(i, { roomId: e.target.value })} error={editing.errors[`slots.${i}.roomId`]}
                />
                </div>
                <button type="button" className="icon-btn comp-del" aria-label={`Hapus baris ${i + 1}`} onClick={() => setEditing((x) => ({ ...x, slots: x.slots.filter((_, k) => k !== i) }))}><Trash size={18} /></button>
              </div>
            ))}
            {editing.slots.length < 1 && (
              <div><Button variant="secondary" type="button" icon={Plus} onClick={() => setEditing((x) => ({ ...x, slots: [...x.slots, emptySlot(x.cls.defaultMinutes)] }))}>Tambah jadwal</Button></div>
            )}
          </form>
        </Modal>
      )}
    </>
  );
}
