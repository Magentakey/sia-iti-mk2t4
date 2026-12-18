import { useCallback, useEffect, useState } from 'react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import RefSelect from '../components/RefSelect';
import { Alert, Badge, Button, DataTable, Input, Modal, PageHeader, Select } from '../components/ui';

const STATUS = {
  diajukan: ['warning', 'Menunggu'], disetujui: ['success', 'Disetujui'], ditolak: ['danger', 'Ditolak'], dibatalkan: ['neutral', 'Dibatalkan'], dicabut: ['danger', 'Dicabut'],
};
const FILTERS = [{ value: '', label: 'Semua status' }, ...Object.entries(STATUS).map(([value, [, label]]) => ({ value, label }))];
/** '4, 6-8' menjadi [4, 6, 7, 8]; kosong = semua pertemuan (null); salah format = undefined. */
function parseMeetings(text) {
  if (!text.trim()) return null;
  const out = [];
  for (const part of text.split(',')) {
    const m = part.trim().match(/^(\d{1,2})(?:\s*-\s*(\d{1,2}))?$/);
    if (!m) return undefined;
    const from = Number(m[1]);
    const to = m[2] ? Number(m[2]) : from;
    if (from < 1 || to > 16 || from > to) return undefined;
    for (let n = from; n <= to; n += 1) out.push(n);
  }
  return [...new Set(out)];
}

const DECISION_LABEL = { setuju: 'Setujui pinjaman', tolak: 'Tolak pinjaman', cabut: 'Cabut pinjaman' };

/** Peminjaman ruang antar prodi: Staf Prodi pemilik ruang memutuskan atau mencabut; Staf Akademik dan Staf Prodi mengajukan. */
export default function RoomLoansPage() {
  const { user } = useAuth();
  const canRequest = ['staf_akademik', 'staf_prodi'].includes(user.role);
  const [rows, setRows] = useState([]);
  const [meta, setMeta] = useState(null);
  const [page, setPage] = useState(1);
  const [status, setStatus] = useState('');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [form, setForm] = useState(null); // null | { classId, roomId, reason, errors, saving }
  const [deciding, setDeciding] = useState(null); // null | { loan, decision, note, error, saving }

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const qs = new URLSearchParams({ page, perPage: 20 });
      if (status) qs.set('status', status);
      const res = await api(`/room-loans?${qs}`);
      setRows(res.data);
      setMeta(res.meta);
      setError('');
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  }, [page, status]);

  useEffect(() => { load(); }, [load]);

  async function submitRequest(e) {
    e.preventDefault();
    const meetings = parseMeetings(form.meetings);
    if (meetings === undefined) {
      setForm((f) => ({ ...f, errors: { meetings: 'Isi nomor 1-16, contoh: 4 atau 4, 6-8.' } }));
      return;
    }
    setForm((f) => ({ ...f, saving: true, errors: {} }));
    try {
      await api('/room-loans', { method: 'POST', body: { classId: form.classId, roomId: form.roomId, reason: form.reason, ...(meetings ? { meetings } : {}) } });
      setForm(null);
      load();
    } catch (err) {
      const d = err.payload?.error?.details;
      setForm((f) => ({ ...f, saving: false, errors: d ? Object.fromEntries(Object.entries(d).map(([k, v]) => [k, v[0]])) : { _: err.message } }));
    }
  }

  async function act(loan, path, body) {
    setError('');
    try {
      await api(`/room-loans/${loan.id}/${path}`, { method: 'POST', body });
      return true;
    } catch (err) {
      setError(err.message);
      return false;
    }
  }

  async function submitDecision(e) {
    e.preventDefault();
    setDeciding((d) => ({ ...d, saving: true, error: '' }));
    try {
      await api(`/room-loans/${deciding.loan.id}/decision`, { method: 'POST', body: { decision: deciding.decision, note: deciding.note || undefined } });
      setDeciding(null);
      load();
    } catch (err) {
      setDeciding((d) => ({ ...d, saving: false, error: err.payload?.error?.details?.note?.[0] || err.message }));
    }
  }

  const classParams = user.role === 'staf_prodi' && user.studyProgramId ? { studyProgramId: user.studyProgramId } : undefined;
  const columns = [
    { key: 'roomCode', header: 'Ruang', render: (r) => `${r.roomCode} (${r.ownerCode})` },
    { key: 'courseCode', header: 'Kelas', render: (r) => `${r.courseCode} ${r.courseName} (${r.className}, ${r.classProgramCode || '-'})` },
    { key: 'meetings', header: 'Pertemuan', render: (r) => (r.meetings ? r.meetings.join(', ') : 'Semua') },
    { key: 'periodLabel', header: 'Periode' },
    { key: 'requestedByName', header: 'Pengaju' },
    { key: 'status', header: 'Status', render: (r) => <Badge tone={STATUS[r.status][0]}>{STATUS[r.status][1]}</Badge> },
    { key: 'reason', header: 'Alasan', render: (r) => (r.decisionNote ? `${r.reason} / ${r.decisionNote}` : r.reason) },
    {
      key: '_act', header: '',
      render: (r) => (
        <>
          {r.canDecide && r.status === 'diajukan' && (
            <>
              <Button variant="secondary" onClick={async () => { if (await act(r, 'decision', { decision: 'setuju' })) load(); }}>Setujui</Button>
              <Button variant="secondary" onClick={() => setDeciding({ loan: r, decision: 'tolak', note: '' })}>Tolak</Button>
            </>
          )}
          {r.canDecide && r.status === 'disetujui' && (
            <Button variant="secondary" onClick={() => setDeciding({ loan: r, decision: 'cabut', note: '' })}>Cabut</Button>
          )}
          {r.canCancel && <Button variant="secondary" onClick={async () => { if (await act(r, 'cancel')) load(); }}>Batalkan</Button>}
        </>
      ),
    },
  ];

  return (
    <>
      <PageHeader
        title="Peminjaman ruang"
        subtitle="Kelas yang bukan prodi pemilik ruang meminta pakai ruang milik prodi lain. Staf Prodi pemilik memutuskan dan boleh mencabut pinjaman."
        actions={canRequest && <Button onClick={() => setForm({ classId: '', roomId: '', meetings: '', reason: '', errors: {} })}>Ajukan pinjam ruang</Button>}
      />
      {error && <Alert>{error}</Alert>}
      <div className="toolbar">
        <Select label="Status" value={status} options={FILTERS} onChange={(e) => { setStatus(e.target.value); setPage(1); }} />
      </div>
      <DataTable columns={columns} rows={rows} loading={loading} meta={meta} onPage={setPage} empty="Belum ada peminjaman ruang." />

      {form && (
        <Modal
          title="Ajukan pinjam ruang" onClose={() => setForm(null)}
          footer={(
            <>
              <Button variant="secondary" onClick={() => setForm(null)}>Batal</Button>
              <Button type="submit" form="loan-form" disabled={form.saving}>{form.saving ? 'Mengirim...' : 'Ajukan'}</Button>
            </>
          )}
        >
          <form id="loan-form" className="form-grid" onSubmit={submitRequest} noValidate>
            {form.errors._ && <Alert>{form.errors._}</Alert>}
            <RefSelect
              label="Kelas" endpoint="/class-offerings" params={classParams} searchable value={form.classId} error={form.errors.classId}
              optionLabel={(o) => `${o.courseCode} ${o.courseName} (${o.name}, ${o.periodLabel})`}
              onChange={(e) => setForm({ ...form, classId: e.target.value })}
            />
            <RefSelect
              label="Ruang milik prodi" endpoint="/rooms" params={{ status: 'aktif' }} searchable value={form.roomId} error={form.errors.roomId}
              optionLabel={(o) => `${o.code} ${o.name} (${o.studyProgramCode || 'umum'})`}
              hint="Hanya ruang milik prodi yang perlu dipinjam; ruang umum langsung bisa dipakai."
              onChange={(e) => setForm({ ...form, roomId: e.target.value })}
            />
            <Input
              label="Pertemuan ke (opsional)" value={form.meetings} error={form.errors.meetings || form.errors['meetings.0']}
              hint="Kosongkan untuk semua pertemuan, jadwal mingguan, dan ujian. Isi 4 atau 4, 6-8 untuk pertemuan tertentu saja; sisanya tetap di ruang asal."
              onChange={(e) => setForm({ ...form, meetings: e.target.value })}
            />
            <Input label="Alasan" value={form.reason} error={form.errors.reason} onChange={(e) => setForm({ ...form, reason: e.target.value })} />
          </form>
        </Modal>
      )}

      {deciding && (
        <Modal
          title={DECISION_LABEL[deciding.decision]} onClose={() => setDeciding(null)}
          footer={(
            <>
              <Button variant="secondary" onClick={() => setDeciding(null)}>Batal</Button>
              <Button type="submit" form="decision-form" disabled={deciding.saving}>{deciding.saving ? 'Menyimpan...' : 'Simpan'}</Button>
            </>
          )}
        >
          <form id="decision-form" className="form-grid" onSubmit={submitDecision} noValidate>
            {deciding.error && <Alert>{deciding.error}</Alert>}
            <Input label="Catatan (wajib)" value={deciding.note} onChange={(e) => setDeciding({ ...deciding, note: e.target.value })} />
          </form>
        </Modal>
      )}
    </>
  );
}
