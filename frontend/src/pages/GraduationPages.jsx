import { useCallback, useEffect, useState } from 'react';
import { CheckCircle, XCircle } from '@phosphor-icons/react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { Alert, Badge, Button, DataTable, Modal, PageHeader, Select } from '../components/ui';
import { fmtDate, firstErrors, GENERIC_STATUS, Textarea, usePaged } from './recordsShared';

function Checks({ req }) {
  return (
    <ul style={{ listStyle: 'none', padding: 0 }}>
      {req.checks.map((c) => (
        <li key={c.key} style={{ display: 'flex', gap: 'var(--space-8)', alignItems: 'center', marginBottom: 'var(--space-8)' }}>
          {c.ok ? <CheckCircle size={20} color="var(--success)" weight="fill" /> : <XCircle size={20} color="var(--danger)" weight="fill" />}
          <span>{c.label} <span className="muted">(saat ini: {c.value ?? '-'})</span></span>
        </li>
      ))}
    </ul>
  );
}

/** Yudisium mahasiswa. Syarat dihitung server. Kontrak: /graduation/mine, POST /graduation. */
export function GraduationMinePage() {
  const [data, setData] = useState(null);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const load = useCallback(() => api('/graduation/mine').then((r) => setData(r.data)).catch((e) => setError(e.message)), []);
  useEffect(() => { load(); }, [load]);
  async function submit() { try { await api('/graduation', { method: 'POST' }); setNotice('Pengajuan yudisium dikirim ke Staf Akademik.'); load(); } catch (e) { setError(e.message); } }
  const r = data?.request;
  const open = r && ['diajukan', 'disetujui'].includes(r.status);
  return (
    <>
      <PageHeader title="Yudisium" subtitle="Syarat kelulusan dicek otomatis dari data akademik Anda." />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      {data && <div className="panel"><h2 className="t-h20">Syarat</h2><Checks req={data.requirements} />
        {!open && <Button disabled={!data.requirements.eligible} onClick={submit}>Ajukan yudisium</Button>}</div>}
      {r && <p>Pengajuan terakhir: <Badge tone={GENERIC_STATUS[r.status][1]}>{GENERIC_STATUS[r.status][0]}</Badge> {r.note && <span className="muted">{r.note}</span>}</p>}
    </>
  );
}

/** Staf Akademik memutuskan; Staf Prodi, Dekan, Admin membaca. Kontrak: /graduation, /graduation/{id}/decision. */
export function GraduationManagePage() {
  const { user } = useAuth();
  const canDecide = user.role === 'staf_akademik';
  const [status, setStatus] = useState('diajukan');
  const { rows, meta, loading, error, setPage, reload } = usePaged('/graduation', { status });
  const [sel, setSel] = useState(null);
  const [notice, setNotice] = useState('');
  async function act(decision) {
    setSel((s) => ({ ...s, saving: true, error: '' }));
    try { await api(`/graduation/${sel.item.id}/decision`, { method: 'POST', body: { decision, note: sel.note.trim() || undefined } }); setSel(null); setNotice('Keputusan tersimpan.'); reload(); }
    catch (err) { const f = firstErrors(err); setSel((s) => ({ ...s, saving: false, error: f.note || err.message })); }
  }
  const cols = [
    { key: 'studentName', header: 'Mahasiswa', render: (r) => `${r.studentIdentity || '-'} ${r.studentName}` },
    { key: 'status', header: 'Status', render: (r) => <Badge tone={GENERIC_STATUS[r.status][1]}>{GENERIC_STATUS[r.status][0]}</Badge> },
    { key: 'createdAt', header: 'Diajukan', render: (r) => fmtDate(r.createdAt) },
    { key: '_a', header: '', render: (r) => <Button variant="secondary" onClick={() => setSel({ item: r, note: '', error: '' })}>{canDecide && r.status === 'diajukan' ? 'Putuskan' : 'Lihat'}</Button> },
  ];
  return (
    <>
      <PageHeader title="Yudisium" subtitle="Menyetujui yudisium menonaktifkan akun mahasiswa dan mengakhiri penugasan Dosen PA." />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <div className="toolbar toolbar-wide"><Select label="Status" value={status} onChange={(e) => setStatus(e.target.value)} options={[{ value: '', label: 'Semua' }, ...['diajukan', 'disetujui', 'ditolak'].map((v) => ({ value: v, label: GENERIC_STATUS[v][0] }))]} /></div>
      <DataTable columns={cols} rows={rows} loading={loading} meta={meta} onPage={setPage} />
      {sel && (
        <Modal title={sel.item.studentName} onClose={() => setSel(null)}
          footer={canDecide && sel.item.status === 'diajukan' && <><Button variant="secondary" disabled={sel.saving} onClick={() => act('tolak')}>Tolak</Button><Button disabled={sel.saving} onClick={() => act('setuju')}>Setujui</Button></>}>
          {sel.error && <Alert>{sel.error}</Alert>}
          <p className="t-caption muted">Syarat saat diajukan (dicek ulang server saat disetujui):</p>
          <Checks req={sel.item.requirements} />
          {canDecide && sel.item.status === 'diajukan' && <Textarea label="Catatan (wajib bila menolak)" value={sel.note} onChange={(e) => setSel({ ...sel, note: e.target.value })} />}
        </Modal>
      )}
    </>
  );
}
