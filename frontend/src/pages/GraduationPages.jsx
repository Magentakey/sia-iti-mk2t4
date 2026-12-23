import { useCallback, useEffect, useState } from 'react';
import { CheckCircle, XCircle } from '@phosphor-icons/react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { Alert, Badge, Button, Card, DataTable, Modal, PageHeader, Select, Skeleton } from '../components/ui';
import { fmtDate, firstErrors, GENERIC_STATUS, Textarea, usePaged } from './recordsShared';

function Checks({ req }) {
  return (
    <ul className="check-list">
      {req.checks.map((c) => (
        <li key={c.key}>
          {c.ok ? <CheckCircle size={20} color="var(--success)" weight="fill" aria-label="Terpenuhi" /> : <XCircle size={20} color="var(--danger)" weight="fill" aria-label="Belum terpenuhi" />}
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
      {!data && !error && <Card><Skeleton width="100%" height={160} /></Card>}
      {r && (
        <Card title="Pengajuan terakhir" actions={<Badge tone={GENERIC_STATUS[r.status][1]}>{GENERIC_STATUS[r.status][0]}</Badge>}>
          <p className="t-body muted">{r.note || `Diajukan ${fmtDate(r.createdAt)}`}</p>
        </Card>
      )}
      {data && (
        <Card title="Syarat">
          <Checks req={data.requirements} />
          {!open && <div className="card-foot"><Button disabled={!data.requirements.eligible} onClick={submit}>Ajukan yudisium</Button></div>}
        </Card>
      )}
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
      <Card>
        <div className="filter-grid filter-flush"><Select label="Status" value={status} onChange={(e) => setStatus(e.target.value)} options={[{ value: '', label: 'Semua' }, ...['diajukan', 'disetujui', 'ditolak'].map((v) => ({ value: v, label: GENERIC_STATUS[v][0] }))]} /></div>
      </Card>
      <DataTable columns={cols} rows={rows} loading={loading} meta={meta} onPage={setPage} empty="Tidak ada pengajuan yudisium." />
      {sel && (
        <Modal title={sel.item.studentName} onClose={() => setSel(null)}
          footer={canDecide && sel.item.status === 'diajukan' && <><Button variant="secondary" disabled={sel.saving} onClick={() => act('tolak')}>Tolak</Button><Button disabled={sel.saving} onClick={() => act('setuju')}>Setujui</Button></>}>
          <div className="form-grid">
          {sel.error && <Alert>{sel.error}</Alert>}
          <p className="t-caption muted">Syarat saat diajukan (dicek ulang server saat disetujui):</p>
          <Checks req={sel.item.requirements} />
          {canDecide && sel.item.status === 'diajukan' && <Textarea label="Catatan (wajib bila menolak)" value={sel.note} onChange={(e) => setSel({ ...sel, note: e.target.value })} />}
          </div>
        </Modal>
      )}
    </>
  );
}
