import { useEffect, useState } from 'react';
import { api } from '../api';
import QrCode from '../components/QrCode';
import { Alert, Badge, Button, DataTable, Input, Modal, PageHeader } from '../components/ui';
import { useAuth } from '../auth/AuthContext';
import BillingInstallments from './BillingInstallments';
import { firstErrors } from './gradeShared';
import { PAY_STATE, PROOF_STATUS, REGISTRATION_REASON, REGISTRATION_STATUS, downloadFile, fmtRp, todayIso } from './billingShared';

/** Tagihan milik mahasiswa yang login. Kontrak: GET /billing/mine. */
export default function BillingMinePage() {
  const [rows, setRows] = useState(null);
  const [error, setError] = useState('');
  const [registration, setRegistration] = useState(null);
  const [qris, setQris] = useState(null);
  const { user } = useAuth();
  const [bank, setBank] = useState(null);
  const [tf, setTf] = useState(null); // { inv, amount, transferredAt, senderName, senderBank, note, file, errors, error, saving }
  const [notice, setNotice] = useState('');

  const load = () => api('/billing/mine').then((res) => setRows(res.data)).catch((err) => setError(err.message));
  const openTransfer = async (inv) => {
    setError('');
    try {
      if (!bank) setBank((await api('/billing/mine/bank')).data);
      setTf({ inv, amount: String(inv.remaining), transferredAt: todayIso(), senderName: user.name || '', senderBank: '', note: '', file: null, errors: {}, error: '', saving: false });
    } catch (err) { setError(err.message); }
  };
  async function sendProof(e) {
    e.preventDefault();
    if (!tf.file) { setTf({ ...tf, errors: { file: 'Pilih berkas bukti transfer.' } }); return; }
    if (tf.file.size > 5 * 1024 * 1024) { setTf({ ...tf, errors: { file: 'Ukuran berkas maksimal 5 MB.' } }); return; }
    setTf({ ...tf, saving: true, errors: {}, error: '' });
    const data = new FormData();
    data.append('amount', tf.amount);
    data.append('transferredAt', tf.transferredAt);
    data.append('senderName', tf.senderName.trim());
    if (tf.senderBank.trim()) data.append('senderBank', tf.senderBank.trim());
    if (tf.note.trim()) data.append('note', tf.note.trim());
    data.append('file', tf.file);
    try {
      await api(`/billing/mine/${tf.inv.id}/proofs`, { method: 'POST', body: data });
      setTf(null);
      setNotice('Bukti terkirim. Pembayaran dicatat setelah diverifikasi Staf Keuangan.');
      load();
    } catch (err) {
      const errs = firstErrors(err);
      setTf((v) => ({ ...v, saving: false, errors: errs, error: Object.keys(errs).length ? '' : err.message }));
    }
  }
  async function withdraw(id) {
    setError('');
    try { await api(`/billing/mine/proofs/${id}`, { method: 'DELETE' }); setNotice('Bukti ditarik.'); load(); } catch (err) { setError(err.message); }
  }

  useEffect(() => {
    load();
    api('/registration/mine').then((res) => setRegistration(res.data)).catch((err) => setError(err.message));
  }, []);

  const openQris = async (id) => {
    setError('');
    try {
      setQris((await api(`/billing/mine/${id}/qris`)).data);
    } catch (err) { setError(err.message); }
  };

  return (
    <>
      <PageHeader title="Tagihan saya" subtitle="Tagihan yang sudah diterbitkan Staf Keuangan. Pembayaran dicatat oleh Staf Keuangan setelah bukti diverifikasi." />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      {registration && (
        <p className="t-body">
          Registrasi ulang {registration.periodLabel}:{' '}
          <Badge tone={REGISTRATION_STATUS[registration.status][1]}>{REGISTRATION_STATUS[registration.status][0]}</Badge>{' '}
          <span className="muted">{REGISTRATION_REASON[registration.reason]}</span>
        </p>
      )}
      {rows && rows.length === 0 && <Alert tone="info">Belum ada tagihan yang diterbitkan.</Alert>}
      {rows?.map((inv) => (
        <section key={inv.id} style={{ marginBottom: 'var(--space-24)' }}>
          <h2 className="t-h20">
            {inv.periodLabel} <Badge tone={PAY_STATE[inv.state][1]}>{PAY_STATE[inv.state][0]}</Badge>
          </h2>
          <p className="t-body muted">
            Total {fmtRp(inv.total)} · terbayar {fmtRp(inv.paid)} · sisa {fmtRp(inv.remaining)}
            {inv.waiver && ' · mendapat dispensasi KRS'}
          </p>
          {inv.state !== 'lunas' && !inv.waiver && (
            <Alert tone="warning">KRS belum bisa diajukan sebelum tagihan ini lunas.</Alert>
          )}
          {inv.state !== 'lunas' && (
            <p className="toolbar"><Button onClick={() => openTransfer(inv)}>Transfer bank dan kirim bukti</Button> <Button variant="secondary" onClick={() => openQris(inv.id)}>Bayar dengan QRIS (demo)</Button></p>
          )}
          <DataTable
            columns={[{ key: 'name', header: 'Komponen' }, { key: 'amount', header: 'Jumlah', num: true, render: (r) => fmtRp(r.amount) }]}
            rows={inv.items.map((it, i) => ({ ...it, id: `${inv.id}-${i}` }))}
          />
          <BillingInstallments rows={inv.installments} />
          {inv.installments?.some((c) => c.state === 'terlambat') && <Alert tone="warning">Ada cicilan yang melewati jatuh tempo. Denda dikenakan sekali per cicilan terlambat.</Alert>}
          {inv.payments.length > 0 && (
            <DataTable
              columns={[
                { key: 'paidAt', header: 'Tanggal' },
                { key: 'kind', header: 'Jenis', render: (r) => (r.kind === 'bayar' ? 'Pembayaran' : 'Pembalikan') },
                { key: 'reference', header: 'Nomor bukti', mono: true },
                { key: 'amount', header: 'Jumlah', num: true, render: (r) => `${r.kind === 'bayar' ? '' : '-'}${fmtRp(r.amount)}` },
              ]}
              rows={inv.payments.map((p, i) => ({ ...p, id: `${inv.id}-p${i}` }))}
            />
          )}
          {inv.proofs?.length > 0 && (
            <>
              <h3 className="t-h16">Bukti transfer</h3>
              <DataTable
                columns={[
                  { key: 'transferredAt', header: 'Tanggal transfer' },
                  { key: 'amount', header: 'Jumlah', num: true, render: (r) => fmtRp(r.amount) },
                  { key: 'status', header: 'Status', render: (r) => <Badge tone={PROOF_STATUS[r.status][1]}>{PROOF_STATUS[r.status][0]}</Badge> },
                  { key: 'decisionNote', header: 'Catatan', render: (r) => r.decisionNote || '-' },
                  { key: '_act', header: '', render: (r) => (
                    <span className="row-actions">
                      <Button variant="secondary" onClick={() => downloadFile(`/billing/mine/proofs/${r.id}/file`, r.file.name).catch((err) => setError(err.message))}>Unduh</Button>
                      {r.status === 'menunggu' && <Button variant="secondary" onClick={() => withdraw(r.id)}>Tarik</Button>}
                    </span>
                  ) },
                ]}
                rows={inv.proofs}
              />
            </>
          )}
        </section>
      ))}
      {tf && bank && (
        <Modal wide title="Transfer bank dan kirim bukti" onClose={() => setTf(null)}>
          {bank.demo && <Alert tone="warning">Nomor rekening di bawah hanya contoh untuk demo, bukan rekening sungguhan. Jangan transfer uang sungguhan.</Alert>}
          <dl className="t-body" style={{ display: 'grid', gridTemplateColumns: 'max-content 1fr', gap: '4px 16px', margin: '0 0 12px' }}>
            <dt className="muted">Bank</dt><dd style={{ margin: 0 }}>{bank.bankName}</dd>
            <dt className="muted">Nomor rekening</dt><dd style={{ margin: 0, fontFamily: 'monospace' }}>{bank.accountNumber}</dd>
            <dt className="muted">Atas nama</dt><dd style={{ margin: 0 }}>{bank.accountName}</dd>
            <dt className="muted">Sisa tagihan</dt><dd style={{ margin: 0 }}>{fmtRp(tf.inv.remaining)}</dd>
            <dt className="muted">Berita transfer</dt><dd style={{ margin: 0, fontFamily: 'monospace' }}>{`SIA ${user.username} ${tf.inv.periodLabel}`}</dd>
          </dl>
          <form className="form-grid" noValidate onSubmit={sendProof}>
            {tf.error && <Alert>{tf.error}</Alert>}
            <Input label="Jumlah ditransfer (Rp)" type="number" min="1" value={tf.amount} error={tf.errors.amount} onChange={(e) => setTf({ ...tf, amount: e.target.value })} />
            <Input label="Tanggal transfer" type="date" max={todayIso()} value={tf.transferredAt} error={tf.errors.transferredAt} onChange={(e) => setTf({ ...tf, transferredAt: e.target.value })} />
            <Input label="Nama pemilik rekening pengirim" value={tf.senderName} error={tf.errors.senderName} onChange={(e) => setTf({ ...tf, senderName: e.target.value })} />
            <Input label="Bank pengirim (opsional)" value={tf.senderBank} error={tf.errors.senderBank} onChange={(e) => setTf({ ...tf, senderBank: e.target.value })} />
            <Input label="Catatan (opsional)" value={tf.note} error={tf.errors.note} onChange={(e) => setTf({ ...tf, note: e.target.value })} />
            <div>
              <label className="t-body-m" htmlFor="proof-file">Bukti transfer (pdf, jpg, atau png; maksimal 5 MB)</label>
              <input id="proof-file" className="input" type="file" accept=".pdf,.jpg,.jpeg,.png" onChange={(e) => setTf({ ...tf, file: e.target.files?.[0] || null, errors: { ...tf.errors, file: '' } })} />
              {tf.errors.file && <p className="t-caption" style={{ color: 'var(--danger)' }}>{tf.errors.file}</p>}
            </div>
            <div className="toolbar">
              <Button type="submit" disabled={tf.saving}>{tf.saving ? 'Mengirim...' : 'Kirim bukti'}</Button>
              <Button variant="secondary" type="button" onClick={() => setTf(null)}>Batal</Button>
            </div>
          </form>
        </Modal>
      )}
      {qris && (
        <Modal title="Bayar dengan QRIS (demo)" onClose={() => setQris(null)}>
          <Alert tone="warning">Ini QRIS demo. Bisa dipindai kamera, tetapi tidak bisa dibayar dan tidak mengubah status tagihan.</Alert>
          <div style={{ display: 'flex', flexDirection: 'column', alignItems: 'center' }}>
            <QrCode value={qris.payload} size={240} label="QRIS demo" />
            <p className="t-h20">{fmtRp(qris.amount)}</p>
            <p className="t-body muted">Kode tagihan {qris.reference}</p>
          </div>
        </Modal>
      )}
    </>
  );
}
