import { useCallback, useEffect, useState } from 'react';
import { api } from '../api';
import { Alert, Badge, Button, Card, DataTable, Field, Modal, Select } from '../components/ui';
import { PROOF_STATUS, downloadFile, fmtRp } from './billingShared';
import { firstErrors } from './gradeShared';

const FILTER = [{ value: 'menunggu', label: 'Menunggu verifikasi' }, { value: 'diterima', label: 'Diterima' }, { value: 'ditolak', label: 'Ditolak' }, { value: 'semua', label: 'Semua' }];

/** Staf Keuangan: memeriksa bukti transfer mahasiswa. Kontrak: /billing/proofs. */
export default function BillingProofsTab() {
  const [status, setStatus] = useState('menunggu');
  const [rows, setRows] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [reject, setReject] = useState(null); // { row, note, error, saving }
  const [busy, setBusy] = useState('');

  const load = useCallback(() => {
    setLoading(true);
    api(`/billing/proofs?status=${status}`).then((res) => { setRows(res.data); setError(''); }).catch((err) => setError(err.message)).finally(() => setLoading(false));
  }, [status]);
  useEffect(() => { load(); }, [load]);

  async function approve(r) {
    setBusy(r.id); setError(''); setNotice('');
    try { await api(`/billing/proofs/${r.id}/approve`, { method: 'POST' }); setNotice(`Bukti ${r.studentName} diterima dan pembayaran dicatat.`); load(); } catch (err) { setError(err.message); }
    setBusy('');
  }
  async function submitReject(e) {
    e.preventDefault();
    setReject((v) => ({ ...v, saving: true, error: '' }));
    try {
      await api(`/billing/proofs/${reject.row.id}/reject`, { method: 'POST', body: { note: reject.note.trim() } });
      setReject(null); setNotice('Bukti ditolak.'); load();
    } catch (err) { setReject((v) => ({ ...v, saving: false, error: firstErrors(err).note || err.message })); }
  }

  const columns = [
    { key: 'studentName', header: 'Mahasiswa', render: (r) => `${r.studentIdentity || '-'} ${r.studentName}` },
    { key: 'periodLabel', header: 'Periode' },
    { key: 'amount', header: 'Jumlah', num: true, render: (r) => fmtRp(r.amount) },
    { key: 'transferredAt', header: 'Tgl transfer' },
    { key: 'senderName', header: 'Pengirim', render: (r) => `${r.senderName}${r.senderBank ? ` (${r.senderBank})` : ''}` },
    { key: 'status', header: 'Status', render: (r) => <Badge tone={PROOF_STATUS[r.status][1]}>{PROOF_STATUS[r.status][0]}</Badge> },
    { key: '_act', header: '', render: (r) => (
      <span className="row-actions">
        <Button variant="secondary" onClick={() => downloadFile(`/billing/proofs/${r.id}/file`, r.file.name).catch((err) => setError(err.message))}>Unduh bukti</Button>
        {r.status === 'menunggu' && <Button disabled={busy === r.id} onClick={() => approve(r)}>Terima</Button>}
        {r.status === 'menunggu' && <Button variant="secondary" onClick={() => setReject({ row: r, note: '', error: '', saving: false })}>Tolak</Button>}
      </span>
    ) },
  ];

  return (
    <>
      <Card subtitle="Menerima bukti mencatat pembayaran (metode transfer) sebesar nominal di bukti. Periksa mutasi rekening dulu; nominal tidak boleh melebihi sisa tagihan." title="Bukti transfer">
        <div className="filter-grid filter-flush">
          <Select label="Status" value={status} options={FILTER} onChange={(e) => setStatus(e.target.value)} />
        </div>
      </Card>
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <DataTable columns={columns} rows={rows} loading={loading} empty="Tidak ada bukti transfer." />
      {reject && (
        <Modal title={`Tolak bukti ${reject.row.studentName}`} onClose={() => setReject(null)}>
          <form className="form-grid" noValidate onSubmit={submitReject}>
            {reject.error && <Alert>{reject.error}</Alert>}
            <Field label="Alasan penolakan (dibaca mahasiswa)" id="proof-reject" hint="Minimal 3 karakter.">
              <textarea id="proof-reject" className="input" rows={3} maxLength={500} value={reject.note} onChange={(e) => setReject({ ...reject, note: e.target.value })} />
            </Field>
            <div className="row-actions">
              <Button type="submit" disabled={reject.saving || reject.note.trim().length < 3}>Tolak bukti</Button>
              <Button variant="secondary" type="button" onClick={() => setReject(null)}>Batal</Button>
            </div>
          </form>
        </Modal>
      )}
    </>
  );
}
