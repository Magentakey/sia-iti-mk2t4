import { useCallback, useEffect, useState } from 'react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import RefSelect from '../components/RefSelect';
import RoomRequestsPanel from '../components/RoomRequestsPanel';
import { Alert, Badge, Button, Card, DataTable, Input, Modal, PageHeader, Select } from '../components/ui';
import { todayWib } from './attendanceShared';

const STATUS = {
  diajukan: ['warning', 'Menunggu'], disetujui: ['success', 'Disetujui'], ditolak: ['danger', 'Ditolak'], dibatalkan: ['neutral', 'Dibatalkan'], dicabut: ['danger', 'Dicabut'],
};
const FILTERS = [{ value: '', label: 'Semua status' }, ...Object.entries(STATUS).map(([value, [, label]]) => ({ value, label }))];
const MODES = [
  { value: 'semua', label: 'Semua tanggal (jadwal mingguan dan ujian)' },
  { value: 'rentang', label: 'Satu tanggal atau rentang tanggal' },
  { value: 'lompat', label: 'Tanggal tertentu (tidak berurutan)' },
];
const tgl = (d) => d.split('-').reverse().join('/');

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
  const [notice, setNotice] = useState('');
  const [form, setForm] = useState(null); // null | { classId, roomId, mode, dateFrom, dateTo, dates, newDate, reason, errors, saving }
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
    const scope = {};
    if (form.mode === 'rentang') {
      if (!form.dateFrom) {
        setForm((f) => ({ ...f, errors: { dateFrom: 'Isi tanggal mulai.' } }));
        return;
      }
      scope.dateFrom = form.dateFrom;
      if (form.dateTo) scope.dateTo = form.dateTo;
    } else if (form.mode === 'lompat') {
      if (form.dates.length === 0) {
        setForm((f) => ({ ...f, errors: { dates: 'Tambahkan minimal satu tanggal.' } }));
        return;
      }
      scope.dates = form.dates;
    }
    setForm((f) => ({ ...f, saving: true, errors: {} }));
    try {
      await api('/room-loans', { method: 'POST', body: { classId: form.classId, roomId: form.roomId, reason: form.reason, ...scope } });
      setForm(null);
      load();
    } catch (err) {
      const d = err.payload?.error?.details;
      setForm((f) => ({ ...f, saving: false, errors: d ? Object.fromEntries(Object.entries(d).map(([k, v]) => [k, v[0]])) : { _: err.message } }));
    }
  }

  async function act(loan, path, body) {
    setError('');
    setNotice('');
    try {
      const res = await api(`/room-loans/${loan.id}/${path}`, { method: 'POST', body });
      setNotice(res.message);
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
      const res = await api(`/room-loans/${deciding.loan.id}/decision`, { method: 'POST', body: { decision: deciding.decision, note: deciding.note || undefined } });
      setNotice(res.message);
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
    { key: 'scopeLabel', header: 'Tanggal', render: (r) => r.scopeLabel.replace('tanggal ', '') },
    { key: 'periodLabel', header: 'Periode' },
    { key: 'requestedByName', header: 'Pengaju' },
    { key: 'status', header: 'Status', render: (r) => <Badge tone={STATUS[r.status][0]}>{STATUS[r.status][1]}</Badge> },
    { key: 'reason', header: 'Alasan', render: (r) => (r.decisionNote ? `${r.reason} / ${r.decisionNote}` : r.reason) },
    {
      key: '_act', header: '',
      render: (r) => (
        <div className="row-actions">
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
        </div>
      ),
    },
  ];

  return (
    <>
      <PageHeader
        title="Peminjaman ruang"
        subtitle="Kelas yang bukan prodi pemilik ruang meminta pakai ruang milik prodi lain. Staf Prodi pemilik memutuskan dan boleh mencabut pinjaman."
        actions={canRequest && <Button onClick={() => setForm({ classId: '', roomId: '', mode: 'semua', dateFrom: '', dateTo: '', dates: [], newDate: '', reason: '', errors: {} })}>Ajukan pinjam ruang</Button>}
      />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <Card>
        <div className="filter-grid filter-flush">
          <Select label="Status" value={status} options={FILTERS} onChange={(e) => { setStatus(e.target.value); setPage(1); }} />
        </div>
      </Card>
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
              label="Ruang milik prodi" endpoint="/rooms" params={{ status: 'aktif', owned: 1 }} searchable value={form.roomId} error={form.errors.roomId}
              optionLabel={(o) => `${o.code} ${o.name} (${o.studyProgramCode})`}
              emptyHint="Belum ada ruang milik prodi. Ruang umum tidak perlu dipinjam."
              hint="Hanya ruang milik prodi yang perlu dipinjam; ruang umum langsung bisa dipakai."
              onChange={(e) => setForm({ ...form, roomId: e.target.value })}
            />
            <Select
              label="Berlaku untuk" value={form.mode} options={MODES}
              hint="Selain 'semua tanggal', jadwal mingguan tetap di ruang asal dan hanya pertemuan pada tanggal itu yang boleh dipindah ke ruang pinjaman."
              onChange={(e) => setForm({ ...form, mode: e.target.value, errors: {} })}
            />
            {form.mode === 'rentang' && (
              <>
                <Input label="Tanggal" type="date" min={todayWib()} value={form.dateFrom} error={form.errors.dateFrom} onChange={(e) => setForm({ ...form, dateFrom: e.target.value })} />
                <Input
                  label="Sampai tanggal (opsional)" type="date" min={todayWib()} value={form.dateTo} error={form.errors.dateTo}
                  hint="Kosongkan bila hanya satu tanggal."
                  onChange={(e) => setForm({ ...form, dateTo: e.target.value })}
                />
              </>
            )}
            {form.mode === 'lompat' && (
              <>
                <Input
                  label="Tambah tanggal" type="date" min={todayWib()} value={form.newDate} error={form.errors.dates || form.errors['dates.0']}
                  hint={form.dates.length ? `Dipilih: ${form.dates.map(tgl).join(', ')}` : 'Contoh: tanggal 5 dan 10, tambahkan satu per satu.'}
                  onChange={(e) => setForm({ ...form, newDate: e.target.value })}
                />
                <div className="row-actions">
                  <Button
                    type="button" variant="secondary" disabled={!form.newDate}
                    onClick={() => setForm({ ...form, dates: [...new Set([...form.dates, form.newDate])].sort(), newDate: '', errors: {} })}
                  >
                    Tambah tanggal
                  </Button>
                  {form.dates.length > 0 && (
                    <Button type="button" variant="secondary" onClick={() => setForm({ ...form, dates: [] })}>Kosongkan tanggal</Button>
                  )}
                </div>
              </>
            )}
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
      {user.role !== 'admin' && <RoomRequestsPanel mode="decide" />}
    </>
  );
}
