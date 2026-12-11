import { useCallback, useEffect, useState } from 'react';
import { api } from '../api';
import { Alert, Badge, Button, DataTable, Modal, PageHeader, Select } from '../components/ui';
import { fmtDate, firstErrors, GENERIC_STATUS, Textarea, usePaged } from './recordsShared';

/** Pengajuan surat. Mahasiswa: /letters/mine, POST /letters. Staf Akademik/Admin: GET /letters, POST /letters/{id}/decision. */
export function LettersMinePage() {
  const [data, setData] = useState(null);
  const [form, setForm] = useState({ type: 'aktif_kuliah', purpose: '' });
  const [errors, setErrors] = useState({});
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const load = useCallback(() => api('/letters/mine').then((r) => setData(r.data)).catch((e) => setError(e.message)), []);
  useEffect(() => { load(); }, [load]);

  async function submit(e) {
    e.preventDefault(); setError(''); setErrors({});
    try {
      await api('/letters', { method: 'POST', body: { type: form.type, purpose: form.purpose.trim() } });
      setForm({ ...form, purpose: '' }); setNotice('Pengajuan dikirim.'); load();
    } catch (err) { const f = firstErrors(err); setErrors(f); setError(Object.keys(f).length ? '' : err.message); }
  }

  const types = Object.entries(data?.types || {}).map(([value, label]) => ({ value, label }));
  const cols = [
    { key: 'typeLabel', header: 'Jenis' }, { key: 'purpose', header: 'Keperluan' },
    { key: 'createdAt', header: 'Diajukan', render: (r) => fmtDate(r.createdAt) },
    { key: 'status', header: 'Status', render: (r) => <Badge tone={GENERIC_STATUS[r.status][1]}>{GENERIC_STATUS[r.status][0]}</Badge> },
    { key: 'letterNumber', header: 'Nomor surat', render: (r) => r.letterNumber || '-' },
    { key: 'note', header: 'Catatan', render: (r) => r.note || '-' },
  ];
  return (
    <>
      <PageHeader title="Pengajuan surat" subtitle="Ajukan surat keterangan. Setelah selesai, ambil surat di Biro Akademik." />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <form className="panel form-grid" onSubmit={submit}>
        <Select label="Jenis surat" value={form.type} options={types} error={errors.type} onChange={(e) => setForm({ ...form, type: e.target.value })} />
        <Textarea label="Keperluan" value={form.purpose} error={errors.purpose} onChange={(e) => setForm({ ...form, purpose: e.target.value })} />
        <div><Button type="submit">Ajukan</Button></div>
      </form>
      <DataTable columns={cols} rows={data?.items || []} loading={!data && !error} />
    </>
  );
}

export function LettersManagePage() {
  const [status, setStatus] = useState('diproses');
  const { rows, meta, loading, error, setPage, reload } = usePaged('/letters', { status });
  const [sel, setSel] = useState(null);
  const [notice, setNotice] = useState('');

  async function act(action) {
    setSel((s) => ({ ...s, saving: true, error: '' }));
    try {
      await api(`/letters/${sel.item.id}/decision`, { method: 'POST', body: { action, note: sel.note.trim() || undefined } });
      setSel(null); setNotice('Tersimpan.'); reload();
    } catch (err) { const f = firstErrors(err); setSel((s) => ({ ...s, saving: false, error: f.note || f.action || err.message })); }
  }

  const cols = [
    { key: 'studentName', header: 'Mahasiswa', render: (r) => `${r.studentIdentity || '-'} ${r.studentName}` },
    { key: 'typeLabel', header: 'Jenis' }, { key: 'purpose', header: 'Keperluan' },
    { key: 'status', header: 'Status', render: (r) => <Badge tone={GENERIC_STATUS[r.status][1]}>{GENERIC_STATUS[r.status][0]}</Badge> },
    { key: 'letterNumber', header: 'Nomor', render: (r) => r.letterNumber || '-' },
    { key: '_a', header: '', render: (r) => ['diproses', 'selesai'].includes(r.status) && <Button variant="secondary" onClick={() => setSel({ item: r, note: '', error: '' })}>Proses</Button> },
  ];
  return (
    <>
      <PageHeader title="Pengajuan surat" subtitle="Terbitkan nomor surat, tolak dengan alasan, atau tandai sudah diambil." />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <div className="toolbar toolbar-wide">
        <Select label="Status" value={status} onChange={(e) => setStatus(e.target.value)}
          options={[{ value: '', label: 'Semua' }, ...['diproses', 'selesai', 'diambil', 'ditolak'].map((v) => ({ value: v, label: GENERIC_STATUS[v][0] }))]} />
      </div>
      <DataTable columns={cols} rows={rows} loading={loading} meta={meta} onPage={setPage} />
      {sel && (
        <Modal title={`${sel.item.typeLabel} · ${sel.item.studentName}`} onClose={() => setSel(null)}
          footer={<>
            {sel.item.status === 'diproses' && <><Button variant="secondary" disabled={sel.saving} onClick={() => act('tolak')}>Tolak</Button><Button disabled={sel.saving} onClick={() => act('selesai')}>Selesai dan beri nomor</Button></>}
            {sel.item.status === 'selesai' && <Button disabled={sel.saving} onClick={() => act('diambil')}>Tandai sudah diambil</Button>}
          </>}>
          {sel.error && <Alert>{sel.error}</Alert>}
          <p>{sel.item.purpose}</p>
          {sel.item.status === 'diproses' && <Textarea label="Catatan (wajib bila menolak)" value={sel.note} onChange={(e) => setSel({ ...sel, note: e.target.value })} />}
        </Modal>
      )}
    </>
  );
}
