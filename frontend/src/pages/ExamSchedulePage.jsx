import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { api } from '../api';
import { Alert, Badge, Button, DataTable, Input, Modal, PageHeader, Select } from '../components/ui';
import { fmtDay } from './recordsShared';

const EMPTY = { examDate: '', startTime: '08:00', endTime: '10:00', roomId: '', proctorId: '' };
const toForm = (s) => (s ? { examDate: s.date, startTime: s.startTime, endTime: s.endTime, roomId: s.roomId || '', proctorId: s.proctorId || '' } : EMPTY);

/**
 * Jadwal ujian UTS/UAS per kelas: tanggal, jam, ruang, dan pengawas. Staf Akademik dan Staf Prodi menyusun,
 * Dosen dan Admin membaca. Kontrak: GET /exam-sessions, PUT dan DELETE /class-offerings/{id}/exam-sessions/{kind}.
 */
export default function ExamSchedulePage() {
  const [params, setParams] = useSearchParams();
  const kind = params.get('kind') === 'uas' ? 'uas' : 'uts';
  const [d, setD] = useState(null);
  const [tick, setTick] = useState(0);
  const [edit, setEdit] = useState(null);
  const [errors, setErrors] = useState({});
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    api(`/exam-sessions?kind=${kind}`).then((r) => { setD(r.data); setError(''); }).catch((e) => setError(e.message));
  }, [kind, tick]);

  async function save() {
    setSaving(true);
    setErrors({});
    const f = edit.form;
    try {
      await api(`/class-offerings/${edit.row.classId}/exam-sessions/${kind}`, {
        method: 'PUT',
        body: { examDate: f.examDate, startTime: f.startTime, endTime: f.endTime, roomId: f.roomId || null, proctorId: f.proctorId || null },
      });
      setEdit(null);
      setNotice('Jadwal ujian disimpan. Peserta, dosen, dan pengawas diberi notifikasi.');
      setTick((t) => t + 1);
    } catch (err) {
      const det = err.payload?.error?.details || {};
      setErrors({ examDate: det.examDate?.[0], endTime: det.endTime?.[0], roomId: det.roomId?.[0], proctorId: det.proctorId?.[0], form: Object.keys(det).length ? '' : err.message });
    }
    setSaving(false);
  }

  async function remove(row) {
    if (!window.confirm(`Hapus jadwal ${kind.toUpperCase()} ${row.courseCode} kelas ${row.className}?`)) return;
    try {
      await api(`/class-offerings/${row.classId}/exam-sessions/${kind}`, { method: 'DELETE' });
      setNotice('Jadwal ujian dihapus.');
      setTick((t) => t + 1);
    } catch (err) {
      setError(err.message);
    }
  }

  const setF = (k) => (e) => setEdit((x) => ({ ...x, form: { ...x.form, [k]: e.target.value } }));
  const canManage = !!d?.canManage;
  const columns = [
    { key: 'courseCode', header: 'Kode', mono: true },
    { key: 'courseName', header: 'Mata kuliah', render: (r) => `${r.courseName} (${r.className})` },
    { key: 'lecturerName', header: 'Dosen', render: (r) => r.lecturerName || '-' },
    { key: 'participants', header: 'Peserta', num: true },
    { key: 'date', header: 'Tanggal', render: (r) => (r.session ? fmtDay(r.session.date) : <Badge tone="warning">Belum dijadwalkan</Badge>) },
    { key: 'time', header: 'Jam', render: (r) => (r.session ? `${r.session.startTime}-${r.session.endTime}` : '-') },
    { key: 'room', header: 'Ruang', render: (r) => r.session?.roomCode || '-' },
    { key: 'proctor', header: 'Pengawas', render: (r) => r.session?.proctorName || '-' },
    { key: 'role', header: 'Peran', render: (r) => (<>{r.isLecturer && <Badge tone="neutral">Pengampu</Badge>}{r.isProctor && <Badge tone="success">Pengawas</Badge>}</>) },
  ];
  if (canManage) {
    columns.push({
      key: 'act', header: 'Aksi',
      render: (r) => (
        <span style={{ display: 'flex', gap: 8 }}>
          <Button variant="secondary" onClick={() => { setErrors({}); setEdit({ row: r, form: toForm(r.session) }); }}>{r.session ? 'Ubah' : 'Atur'}</Button>
          {r.session && <Button variant="secondary" onClick={() => remove(r)}>Hapus</Button>}
        </span>
      ),
    });
  }

  return (
    <>
      <PageHeader title="Jadwal ujian" subtitle={d?.period ? `Periode ${d.period.label}. Tanggal, jam, ruang, dan pengawas UTS/UAS per kelas.` : 'Tanggal, jam, ruang, dan pengawas UTS/UAS per kelas.'} />
      <div className="toolbar no-print"><Select label="Jenis ujian" value={kind} onChange={(e) => setParams({ kind: e.target.value })} options={[{ value: 'uts', label: 'UTS' }, { value: 'uas', label: 'UAS' }]} /></div>
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      {d && !d.period && <Alert tone="warning">Belum ada periode aktif.</Alert>}
      <DataTable columns={columns} rows={d?.items || []} loading={!d && !error} empty="Belum ada kelas pada periode aktif." />
      {edit && (
        <Modal
          title={`Jadwal ${kind.toUpperCase()}: ${edit.row.courseCode} kelas ${edit.row.className}`}
          onClose={() => setEdit(null)}
          footer={<><Button variant="secondary" onClick={() => setEdit(null)}>Batal</Button><Button onClick={save} disabled={saving || !edit.form.examDate}>Simpan</Button></>}
        >
          {errors.form && <Alert>{errors.form}</Alert>}
          <p className="t-caption">Peserta kelas: {edit.row.participants} mahasiswa.</p>
          <Input label="Tanggal" type="date" value={edit.form.examDate} onChange={setF('examDate')} error={errors.examDate} />
          <Input label="Jam mulai" type="time" value={edit.form.startTime} onChange={setF('startTime')} />
          <Input label="Jam selesai" type="time" value={edit.form.endTime} onChange={setF('endTime')} error={errors.endTime} />
          <Select label="Ruang" value={edit.form.roomId} onChange={setF('roomId')} error={errors.roomId}
            options={[{ value: '', label: 'Belum ditetapkan' }, ...(d.options?.rooms || []).map((r) => ({ value: r.id, label: `${r.code} ${r.name} (${r.capacity})` }))]} />
          <Select label="Pengawas" value={edit.form.proctorId} onChange={setF('proctorId')} error={errors.proctorId}
            options={[{ value: '', label: 'Belum ditetapkan' }, ...(d.options?.proctors || []).map((u) => ({ value: u.id, label: u.name }))]} />
        </Modal>
      )}
    </>
  );
}
