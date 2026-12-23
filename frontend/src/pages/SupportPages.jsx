import { useCallback, useEffect, useState } from 'react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import EvidenceFile from '../components/EvidenceFile';
import RefSelect from '../components/RefSelect';
import { Alert, Badge, Button, Card, DataTable, Input, Modal, PageHeader, Select } from '../components/ui';
import { fmtDay, firstErrors, GENERIC_STATUS, Textarea, usePaged } from './recordsShared';

const TYPES = [{ value: 'kkn', label: 'KKN' }, { value: 'kp', label: 'Kerja Praktik (KP)' }, { value: 'pkl', label: 'PKL' }, { value: 'pkm', label: 'PKM' }];
const TYPE_LABEL = Object.fromEntries(TYPES.map((t) => [t.value, t.label]));
const EMPTY = { type: 'kkn', title: '', institution: '', start_date: '', end_date: '' };

/** Kegiatan pendukung mahasiswa (KKN, KP, PKL, PKM). Kontrak: /support-activities/mine, POST /support-activities. */
export function SupportMinePage() {
  const [rows, setRows] = useState(null);
  const [form, setForm] = useState(EMPTY);
  const [errors, setErrors] = useState({});
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const load = useCallback(() => api('/support-activities/mine').then((r) => setRows(r.data)).catch((e) => setError(e.message)), []);
  useEffect(() => { load(); }, [load]);

  async function submit(e) {
    e.preventDefault(); setError(''); setErrors({});
    try { await api('/support-activities', { method: 'POST', body: form }); setForm(EMPTY); setNotice('Pengajuan dikirim.'); load(); }
    catch (err) { const f = firstErrors(err); setErrors(f); setError(Object.keys(f).length ? '' : err.message); }
  }
  async function cancel(id) { try { await api(`/support-activities/${id}/cancel`, { method: 'POST' }); load(); } catch (e) { setError(e.message); } }
  const cols = [
    { key: 'type', header: 'Jenis', render: (r) => TYPE_LABEL[r.type] }, { key: 'title', header: 'Kegiatan' }, { key: 'institution', header: 'Lokasi' },
    { key: 'startDate', header: 'Periode', render: (r) => `${fmtDay(r.startDate)} s.d. ${fmtDay(r.endDate)}` },
    { key: 'supervisorName', header: 'Pembimbing', render: (r) => r.supervisorName || '-' },
    { key: 'status', header: 'Status', render: (r) => <><Badge tone={GENERIC_STATUS[r.status][1]}>{GENERIC_STATUS[r.status][0]}</Badge>{r.note && <div className="t-caption muted">{r.note}</div>}</> },
    { key: 'file', header: 'Bukti', render: (r) => <EvidenceFile path={`/support-activities/${r.id}`} file={r.file} canEdit={r.status === 'diajukan'} onChanged={load} onError={setError} /> },
    { key: '_a', header: '', render: (r) => r.status === 'diajukan' && <Button variant="secondary" onClick={() => cancel(r.id)}>Batalkan</Button> },
  ];
  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value });
  return (
    <>
      <PageHeader title="Kegiatan pendukung" subtitle="KKN, Kerja Praktik, PKL, dan PKM. Satu kegiatan berjalan per jenis." />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <Card title="Pengajuan baru">
      <form onSubmit={submit}>
        <div className="form-cols">
          <Select label="Jenis" value={form.type} options={TYPES} error={errors.type} onChange={set('type')} />
          <Input label="Judul kegiatan" value={form.title} error={errors.title} onChange={set('title')} />
          <Input label="Instansi atau lokasi" value={form.institution} error={errors.institution} onChange={set('institution')} />
          <Input label="Mulai" type="date" value={form.start_date} error={errors.start_date} onChange={set('start_date')} />
          <Input label="Selesai" type="date" value={form.end_date} error={errors.end_date} onChange={set('end_date')} />
        </div>
        <div className="card-foot"><Button type="submit">Ajukan</Button></div>
      </form>
      </Card>
      <DataTable columns={cols} rows={rows || []} loading={!rows && !error} empty="Belum ada kegiatan pendukung." />
    </>
  );
}

/** Staf Prodi/Staf Akademik memutuskan dan menyelesaikan; Dosen hanya membaca bimbingannya. Kontrak: /support-activities. */
export function SupportManagePage() {
  const { user } = useAuth();
  const canManage = ['staf_prodi', 'staf_akademik'].includes(user.role);
  const [status, setStatus] = useState(canManage ? 'diajukan' : '');
  const [type, setType] = useState('');
  const { rows, meta, loading, error, setPage, reload } = usePaged('/support-activities', { status, type });
  const [sel, setSel] = useState(null);
  const [notice, setNotice] = useState('');

  async function decide(decision) {
    setSel((s) => ({ ...s, saving: true, error: '' }));
    try { await api(`/support-activities/${sel.item.id}/decision`, { method: 'POST', body: { decision, supervisor_id: sel.supervisor || undefined, note: sel.note.trim() || undefined } }); setSel(null); setNotice('Keputusan tersimpan.'); reload(); }
    catch (err) { const f = firstErrors(err); setSel((s) => ({ ...s, saving: false, error: f.supervisor_id || f.note || err.message })); }
  }
  async function revoke(action) {
    setSel((s) => ({ ...s, saving: true, error: '' }));
    try { await api(`/support-activities/${sel.item.id}/revoke`, { method: 'POST', body: { action, note: sel.note.trim() } }); setSel(null); setNotice('Persetujuan dibatalkan.'); reload(); }
    catch (err) { const f = firstErrors(err); setSel((s) => ({ ...s, saving: false, error: f.note || err.message })); }
  }
  async function complete() {
    try { await api(`/support-activities/${sel.item.id}/complete`, { method: 'POST' }); setSel(null); setNotice('Kegiatan diselesaikan.'); reload(); } catch (err) { setSel((s) => ({ ...s, error: err.message })); }
  }
  const cols = [
    { key: 'studentName', header: 'Mahasiswa', render: (r) => `${r.studentIdentity || '-'} ${r.studentName}` },
    { key: 'type', header: 'Jenis', render: (r) => TYPE_LABEL[r.type] }, { key: 'title', header: 'Kegiatan' }, { key: 'institution', header: 'Lokasi' },
    { key: 'supervisorName', header: 'Pembimbing', render: (r) => r.supervisorName || '-' },
    { key: 'status', header: 'Status', render: (r) => <Badge tone={GENERIC_STATUS[r.status][1]}>{GENERIC_STATUS[r.status][0]}</Badge> },
    { key: '_a', header: '', render: (r) => <Button variant="secondary" onClick={() => setSel({ item: r, supervisor: '', note: '', error: '' })}>Buka</Button> },
  ];
  return (
    <>
      <PageHeader title="Kegiatan pendukung mahasiswa" subtitle={canManage ? 'Setujui pengajuan dan tunjuk Dosen pembimbing.' : 'Kegiatan yang Anda bimbing.'} />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <Card>
        <div className="filter-grid filter-flush">
          <Select label="Status" value={status} onChange={(e) => setStatus(e.target.value)} options={[{ value: '', label: 'Semua' }, ...['diajukan', 'disetujui', 'selesai', 'ditolak'].map((v) => ({ value: v, label: GENERIC_STATUS[v][0] }))]} />
          <Select label="Jenis" value={type} onChange={(e) => setType(e.target.value)} options={[{ value: '', label: 'Semua' }, ...TYPES]} />
        </div>
      </Card>
      <DataTable columns={cols} rows={rows} loading={loading} meta={meta} onPage={setPage} empty="Tidak ada kegiatan yang cocok." />
      {sel && (
        <Modal title={`${TYPE_LABEL[sel.item.type]} · ${sel.item.studentName}`} onClose={() => setSel(null)}
          footer={canManage && (sel.item.status === 'diajukan'
            ? <><Button variant="secondary" disabled={sel.saving} onClick={() => decide('tolak')}>Tolak</Button><Button disabled={sel.saving} onClick={() => decide('setuju')}>Setujui</Button></>
            : sel.item.status === 'disetujui' && <><Button variant="secondary" disabled={sel.saving} onClick={() => revoke('tolak')}>Batalkan dan tolak</Button><Button variant="secondary" disabled={sel.saving} onClick={() => revoke('kembalikan')}>Kembalikan ke diajukan</Button><Button disabled={sel.saving} onClick={complete}>Tandai selesai</Button></>)}>
          <div className="form-grid">
          {sel.error && <Alert>{sel.error}</Alert>}
          <p>{sel.item.title} di {sel.item.institution}<br />{fmtDay(sel.item.startDate)} s.d. {fmtDay(sel.item.endDate)}</p>
          <EvidenceFile path={`/support-activities/${sel.item.id}`} file={sel.item.file} onError={(m) => setSel((x) => ({ ...x, error: m }))} />
          {canManage && sel.item.status === 'disetujui' && <Textarea label="Alasan bila persetujuan dibatalkan (wajib; pembimbing dilepas dan mahasiswa diberi tahu)" value={sel.note} onChange={(e) => setSel({ ...sel, note: e.target.value })} />}
          {canManage && sel.item.status === 'diajukan' && (
            <>
              <RefSelect label="Dosen pembimbing (wajib bila menyetujui)" endpoint="/lecturers" optionLabel={(o) => o.name} value={sel.supervisor} onChange={(e) => setSel({ ...sel, supervisor: e.target.value })} searchable />
              <Textarea label="Catatan (wajib bila menolak)" value={sel.note} onChange={(e) => setSel({ ...sel, note: e.target.value })} />
            </>
          )}
          </div>
        </Modal>
      )}
    </>
  );
}
