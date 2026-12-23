import { useCallback, useEffect, useState } from 'react';
import { api } from '../api';
import { firstErrors } from '../pages/recordsShared';
import RefSelect from './RefSelect';
import { Alert, Badge, Button, Card, DataTable, Input, Modal } from './ui';
import { todayWib } from '../pages/attendanceShared';

const STATUS = {
  diajukan: ['warning', 'Menunggu'], disetujui: ['success', 'Disetujui'], ditolak: ['danger', 'Ditolak'], dibatalkan: ['neutral', 'Dibatalkan'], dicabut: ['danger', 'Dicabut'],
};
const tgl = (d) => d.split('-').reverse().join('/');
const EMPTY = { roomId: '', title: '', date: '', startTime: '', endTime: '', participants: '', reason: '' };

/**
 * Peminjaman ruang untuk kegiatan. mode "mine": mahasiswa, dosen, dan staf mengajukan dan melihat pengajuannya sendiri.
 * mode "decide": Staf Prodi (ruang prodinya) dan Staf Akademik (ruang umum) menyetujui, menolak, atau mencabut.
 */
export default function RoomRequestsPanel({ mode }) {
  const [rows, setRows] = useState([]);
  const [meta, setMeta] = useState(null);
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [form, setForm] = useState(EMPTY);
  const [errors, setErrors] = useState({});
  const [saving, setSaving] = useState(false);
  const [deciding, setDeciding] = useState(null); // { row, decision, note, error }

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await api(`/room-requests?page=${page}&perPage=20${mode === 'mine' ? '&mine=1' : ''}`);
      setRows(res.data); setMeta(res.meta); setError('');
    } catch (err) { setError(err.message); } finally { setLoading(false); }
  }, [page, mode]);
  useEffect(() => { load(); }, [load]);
  // Status ikut diperbarui saat tab dibuka lagi (mis. setelah staf menyetujui).
  useEffect(() => {
    const onVisible = () => { if (document.visibilityState === 'visible') load(); };
    document.addEventListener('visibilitychange', onVisible);
    return () => document.removeEventListener('visibilitychange', onVisible);
  }, [load]);

  async function submit(e) {
    e.preventDefault();
    setSaving(true); setErrors({}); setError(''); setNotice('');
    try {
      await api('/room-requests', { method: 'POST', body: { ...form, participants: form.participants ? Number(form.participants) : null } });
      setForm(EMPTY); setNotice('Pengajuan ruang dikirim. Staf pemilik ruang akan memutuskan.'); load();
    } catch (err) { const f = firstErrors(err); setErrors(f); setError(Object.keys(f).length ? '' : err.message); }
    setSaving(false);
  }

  async function act(row, path, body) {
    setError(''); setNotice('');
    try {
      const res = await api(`/room-requests/${row.id}/${path}`, { method: 'POST', body });
      setNotice({ cancel: 'Pengajuan dibatalkan.', apply: 'Ruang pertemuan sudah diganti. Mahasiswa mendapat pemberitahuan.' }[path] || res?.message || 'Keputusan disimpan.'); load();
      return true;
    } catch (err) { setError(Object.values(firstErrors(err)).join(' ') || err.message); return false; }
  }

  async function submitDecision(e) {
    e.preventDefault();
    await act(deciding.row, 'decision', { decision: deciding.decision, note: deciding.note.trim() || null });
    setDeciding(null);
  }

  const columns = [
    { key: 'roomCode', header: 'Ruang', render: (r) => `${r.roomCode} (${r.ownerCode || 'umum'})` },
    { key: 'title', header: 'Kegiatan' },
    { key: 'date', header: 'Waktu', render: (r) => `${tgl(r.date)} ${r.startTime}-${r.endTime}` },
    ...(mode === 'decide' ? [{ key: 'requesterName', header: 'Pengaju', render: (r) => `${r.requesterName} (${r.requesterRole})` }] : []),
    ...(mode === 'mine' ? [{ key: 'meetingLabel', header: 'Pertemuan', render: (r) => (r.meetingLabel ? <>{r.meetingLabel}{r.applied && <> <Badge tone="success">Sudah diterapkan</Badge></>}</> : '-') }] : []),
    { key: 'status', header: 'Status', render: (r) => <Badge tone={STATUS[r.status][0]}>{STATUS[r.status][1]}</Badge> },
    { key: 'reason', header: 'Keperluan', render: (r) => (r.decisionNote ? `${r.reason} / ${r.decisionNote}` : r.reason) },
    { key: '_act', header: '', render: (r) => (
      <div className="row-actions">
        {r.canDecide && r.status === 'diajukan' && (
          <>
            <Button variant="secondary" onClick={() => act(r, 'decision', { decision: 'setuju' })}>Setujui</Button>
            <Button variant="secondary" onClick={() => setDeciding({ row: r, decision: 'tolak', note: '' })}>Tolak</Button>
          </>
        )}
        {r.canDecide && r.status === 'disetujui' && <Button variant="secondary" onClick={() => setDeciding({ row: r, decision: 'cabut', note: '' })}>Cabut</Button>}
        {mode === 'mine' && r.canApply && <Button variant="secondary" onClick={() => act(r, 'apply')}>Terapkan ke pertemuan</Button>}
        {mode === 'mine' && r.canCancel && <Button variant="secondary" onClick={() => act(r, 'cancel')}>Batalkan</Button>}
      </div>
    ) },
  ];
  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value });

  return (
    <>
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      {mode === 'mine' && (
        <Card title="Ajukan ruang" subtitle="Untuk kegiatan pada tanggal dan jam tertentu.">
          <form className="form-grid" onSubmit={submit} noValidate>
            <RefSelect
              label="Ruang" endpoint="/rooms" params={{ status: 'aktif' }} searchable value={form.roomId} error={errors.roomId}
              optionLabel={(o) => `${o.code} ${o.name} (${o.capacity} orang, ${o.studyProgramCode || 'umum'})`}
              hint="Ruang umum disetujui Staf Akademik, ruang prodi disetujui Staf Prodi pemiliknya."
              onChange={set('roomId')}
            />
            <Input label="Nama kegiatan" value={form.title} error={errors.title} onChange={set('title')} />
            <div className="form-cols">
              <Input label="Tanggal" type="date" min={todayWib()} value={form.date} error={errors.date} onChange={set('date')} />
              <Input label="Mulai" type="time" value={form.startTime} error={errors.startTime} onChange={set('startTime')} />
              <Input label="Selesai" type="time" value={form.endTime} error={errors.endTime} onChange={set('endTime')} />
              <Input label="Jumlah peserta (opsional)" type="number" min="1" value={form.participants} error={errors.participants} onChange={set('participants')} />
            </div>
            <Input label="Keperluan" value={form.reason} error={errors.reason} onChange={set('reason')} />
            <div><Button type="submit" disabled={saving}>{saving ? 'Mengirim...' : 'Ajukan ruang'}</Button></div>
          </form>
        </Card>
      )}
      <h2 className="t-h20 section-title">{mode === 'mine' ? 'Pengajuan ruang saya' : 'Peminjaman ruang untuk kegiatan'}</h2>
      {mode === 'decide' && <p className="t-body muted rekap-note">Pengajuan mahasiswa dan dosen untuk ruang di luar jadwal kelas. Staf Prodi memutuskan ruang prodinya, Staf Akademik ruang umum.</p>}
      <DataTable columns={columns} rows={rows} loading={loading} meta={meta} onPage={setPage} empty="Belum ada pengajuan ruang." />
      {deciding && (
        <Modal
          title={deciding.decision === 'tolak' ? 'Tolak pengajuan' : 'Cabut persetujuan'} onClose={() => setDeciding(null)}
          footer={(<><Button variant="secondary" onClick={() => setDeciding(null)}>Batal</Button><Button type="submit" form="req-decision" disabled={!deciding.note.trim()}>Simpan</Button></>)}
        >
          <form id="req-decision" className="form-grid" onSubmit={submitDecision} noValidate>
            <Input label="Catatan (wajib)" value={deciding.note} onChange={(e) => setDeciding({ ...deciding, note: e.target.value })} />
          </form>
        </Modal>
      )}
    </>
  );
}
