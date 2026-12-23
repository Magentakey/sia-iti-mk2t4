import { useCallback, useEffect, useState } from 'react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { Alert, Badge, Button, Card, DataTable, Modal, PageHeader, Select, Skeleton } from '../components/ui';
import { fmtDate, firstErrors, GENERIC_STATUS, Textarea, usePaged } from './recordsShared';

const TYPES = [{ value: 'cuti', label: 'Cuti akademik' }, { value: 'berhenti_studi', label: 'Berhenti studi' }];
const STATUS = { ...GENERIC_STATUS, disetujui_dosen: ['Disetujui Dosen PA, menunggu Dekan', 'warning'] };

/** Mahasiswa: cuti atau berhenti studi (Dosen PA lalu Dekan). Kontrak: /status-requests/mine. */
export function StatusSemesterMinePage() {
  const [data, setData] = useState(null);
  const [form, setForm] = useState({ type: 'cuti', reason: '' });
  const [errors, setErrors] = useState({});
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const load = useCallback(() => api('/status-requests/mine').then((r) => setData(r.data)).catch((e) => setError(e.message)), []);
  useEffect(() => { load(); }, [load]);

  async function submit(e) {
    e.preventDefault(); setError(''); setErrors({});
    if (form.type === 'berhenti_studi' && !window.confirm('Berhenti studi bila disetujui akan menonaktifkan akun Anda. Lanjutkan?')) return;
    try { await api('/status-requests/mine', { method: 'POST', body: { type: form.type, reason: form.reason.trim() } }); setForm({ ...form, reason: '' }); setNotice('Pengajuan dikirim ke Dosen PA.'); load(); }
    catch (err) { const f = firstErrors(err); setErrors(f); setError(Object.keys(f).length ? '' : err.message); }
  }
  async function cancel() {
    try { await api('/status-requests/mine/cancel', { method: 'POST' }); setNotice('Pengajuan dibatalkan.'); load(); } catch (err) { setError(err.message); }
  }

  const cols = [
    { key: 'typeLabel', header: 'Jenis' }, { key: 'period', header: 'Periode' }, { key: 'reason', header: 'Alasan' },
    { key: 'status', header: 'Status', render: (r) => <Badge tone={STATUS[r.status][1]}>{STATUS[r.status][0]}</Badge> },
    { key: 'paNote', header: 'Catatan Dosen PA', render: (r) => r.paNote || '-' }, { key: 'deanNote', header: 'Catatan Dekan', render: (r) => r.deanNote || '-' },
  ];
  return (
    <>
      <PageHeader title="Status semester" subtitle={data?.period ? `Periode ${data.period.label}. Cuti terpakai ${data.leaveUsed} dari ${data.leaveMax} semester.` : 'Belum ada periode aktif.'} />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      {data && !data.period && <Alert tone="warning">Belum ada periode akademik aktif, pengajuan belum bisa dibuat.</Alert>}
      {data?.onLeave && <Alert tone="warning">Anda sedang cuti pada periode ini.</Alert>}
      {!data && !error && <Card><Skeleton width="100%" height={120} /></Card>}
      {data && !data.open && data.period && (
        <Card title="Pengajuan baru">
        <form className="form-grid" onSubmit={submit}>
          <Select label="Jenis pengajuan" value={form.type} options={TYPES} error={errors.type} onChange={(e) => setForm({ ...form, type: e.target.value })} />
          <Textarea label="Alasan" value={form.reason} error={errors.reason} onChange={(e) => setForm({ ...form, reason: e.target.value })} />
          <div><Button type="submit">Ajukan</Button></div>
        </form>
        </Card>
      )}
      {data?.open && <Card title="Ada pengajuan yang berjalan" actions={<Button variant="secondary" onClick={cancel}>Batalkan pengajuan</Button>} />}
      <DataTable columns={cols} rows={data?.items || []} loading={!data && !error} empty="Belum ada pengajuan cuti atau berhenti studi." />
    </>
  );
}

/** Dosen PA (tahap 1), Dekan (tahap 2), staf (baca). Kontrak: /status-requests, /{id}/pa-decision, /{id}/dean-decision. */
export function StatusRequestsPage() {
  const { user } = useAuth();
  const stage = user.role === 'dosen' ? 'pa' : user.role === 'dekan' ? 'dean' : null;
  const [needsAction, setNeedsAction] = useState(Boolean(stage));
  const { rows, meta, loading, error, setPage, reload } = usePaged('/status-requests', { needsAction: needsAction ? 1 : '' });
  const [sel, setSel] = useState(null);
  const [notice, setNotice] = useState('');
  const waitingFor = stage === 'pa' ? 'diajukan' : 'disetujui_dosen';

  async function decide(decision) {
    setSel((s) => ({ ...s, saving: true, error: '' }));
    try {
      await api(`/status-requests/${sel.item.id}/${stage}-decision`, { method: 'POST', body: { decision, note: sel.note.trim() || undefined } });
      setSel(null); setNotice('Keputusan tersimpan.'); reload();
    } catch (err) { const f = firstErrors(err); setSel((s) => ({ ...s, saving: false, error: f.note || err.message })); }
  }
  const cols = [
    { key: 'studentName', header: 'Mahasiswa', render: (r) => `${r.studentIdentity || '-'} ${r.studentName}` },
    { key: 'typeLabel', header: 'Jenis' }, { key: 'period', header: 'Periode' },
    { key: 'status', header: 'Status', render: (r) => <Badge tone={STATUS[r.status][1]}>{STATUS[r.status][0]}</Badge> },
    { key: 'createdAt', header: 'Diajukan', render: (r) => fmtDate(r.createdAt) },
    { key: '_a', header: '', render: (r) => <Button variant="secondary" onClick={() => setSel({ item: r, note: '', error: '' })}>{stage && r.status === waitingFor ? 'Putuskan' : 'Lihat'}</Button> },
  ];
  return (
    <>
      <PageHeader title="Status semester mahasiswa" subtitle={stage === 'pa' ? 'Tahap 1: persetujuan Dosen PA.' : stage === 'dean' ? 'Tahap 2: persetujuan Dekan.' : 'Pantauan pengajuan cuti dan berhenti studi.'} />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      {stage && <Card><label className="t-body"><input type="checkbox" checked={needsAction} onChange={(e) => setNeedsAction(e.target.checked)} /> Hanya yang menunggu keputusan saya</label></Card>}
      <DataTable columns={cols} rows={rows} loading={loading} meta={meta} onPage={setPage} empty="Tidak ada pengajuan." />
      {sel && (
        <Modal title={`${sel.item.typeLabel} · ${sel.item.studentName}`} onClose={() => setSel(null)}
          footer={stage && sel.item.status === waitingFor && <><Button variant="secondary" disabled={sel.saving} onClick={() => decide('tolak')}>Tolak</Button><Button disabled={sel.saving} onClick={() => decide('setuju')}>Setujui</Button></>}>
          <div className="form-grid">
          {sel.error && <Alert>{sel.error}</Alert>}
          <p><strong>Alasan mahasiswa:</strong> {sel.item.reason}</p>
          {sel.item.paNote && <p><strong>Catatan Dosen PA:</strong> {sel.item.paNote}</p>}
          {sel.item.deanNote && <p><strong>Catatan Dekan:</strong> {sel.item.deanNote}</p>}
          {stage && sel.item.status === waitingFor && <Textarea label="Catatan (wajib bila menolak)" value={sel.note} onChange={(e) => setSel({ ...sel, note: e.target.value })} />}
          </div>
        </Modal>
      )}
    </>
  );
}
