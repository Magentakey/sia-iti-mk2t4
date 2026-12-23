import { useEffect, useState } from 'react';
import { api } from '../api';
import QrCode from '../components/QrCode';
import { Alert, Badge, Button, Card, DataTable, EmptyState, Field, Input, Modal, PageHeader, Skeleton, StatTile, Tabs } from '../components/ui';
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
        <Card>
          <div className="item-head">
            <span className="t-body-m">Registrasi ulang {registration.periodLabel}</span>
            <Badge tone={REGISTRATION_STATUS[registration.status][1]}>{REGISTRATION_STATUS[registration.status][0]}</Badge>
            <span className="t-body muted">{REGISTRATION_REASON[registration.reason]}</span>
          </div>
        </Card>
      )}
      {!rows && !error && <Card><div className="stack"><Skeleton width="30%" /><Skeleton width="80%" /><Skeleton width="65%" /></div></Card>}
      {rows && rows.length === 0 && <Card><EmptyState title="Belum ada tagihan">Tagihan muncul setelah diterbitkan Staf Keuangan.</EmptyState></Card>}
      {rows?.map((inv) => (
        <Invoice key={inv.id} inv={inv} onTransfer={openTransfer} onQris={openQris} onWithdraw={withdraw} onError={setError} />
      ))}
      {tf && bank && (
        <Modal
          wide title="Transfer bank dan kirim bukti" onClose={() => setTf(null)}
          footer={(
            <>
              <Button variant="secondary" type="button" onClick={() => setTf(null)}>Batal</Button>
              <Button type="submit" form="proof-form" disabled={tf.saving}>{tf.saving ? 'Mengirim...' : 'Kirim bukti'}</Button>
            </>
          )}
        >
          {bank.demo && <Alert tone="warning">Nomor rekening di bawah hanya contoh untuk demo, bukan rekening sungguhan. Jangan transfer uang sungguhan.</Alert>}
          <dl className="kv-grid t-body transfer-info">
            {[
              ['Bank', bank.bankName],
              ['Nomor rekening', <span key="rek" className="t-mono13">{bank.accountNumber}</span>],
              ['Atas nama', bank.accountName],
              ['Sisa tagihan', fmtRp(tf.inv.remaining)],
              ['Berita transfer', <span key="berita" className="t-mono13">{`SIA ${user.username} ${tf.inv.periodLabel}`}</span>],
            ].map(([label, value]) => <div key={label}><dt className="t-caption muted">{label}</dt><dd>{value}</dd></div>)}
          </dl>
          <form id="proof-form" className="form-grid" noValidate onSubmit={sendProof}>
            {tf.error && <Alert>{tf.error}</Alert>}
            <div className="form-cols">
              <Input label="Jumlah ditransfer (Rp)" type="number" min="1" value={tf.amount} error={tf.errors.amount} onChange={(e) => setTf({ ...tf, amount: e.target.value })} />
              <Input label="Tanggal transfer" type="date" max={todayIso()} value={tf.transferredAt} error={tf.errors.transferredAt} onChange={(e) => setTf({ ...tf, transferredAt: e.target.value })} />
              <Input label="Nama pemilik rekening pengirim" value={tf.senderName} error={tf.errors.senderName} onChange={(e) => setTf({ ...tf, senderName: e.target.value })} />
              <Input label="Bank pengirim (opsional)" value={tf.senderBank} error={tf.errors.senderBank} onChange={(e) => setTf({ ...tf, senderBank: e.target.value })} />
            </div>
            <Input label="Catatan (opsional)" value={tf.note} error={tf.errors.note} onChange={(e) => setTf({ ...tf, note: e.target.value })} />
            <Field label="Bukti transfer" id="proof-file" hint="PDF, JPG, atau PNG; maksimal 5 MB." error={tf.errors.file}>
              <input id="proof-file" className="input" type="file" accept=".pdf,.jpg,.jpeg,.png" onChange={(e) => setTf({ ...tf, file: e.target.files?.[0] || null, errors: { ...tf.errors, file: '' } })} />
            </Field>
          </form>
        </Modal>
      )}
      {qris && (
        <Modal title="Bayar dengan QRIS (demo)" onClose={() => setQris(null)}>
          <Alert tone="warning">Ini QRIS demo. Bisa dipindai kamera, tetapi tidak bisa dibayar dan tidak mengubah status tagihan.</Alert>
          <div className="qris-box">
            <QrCode value={qris.payload} size={240} label="QRIS demo" />
            <p className="t-h20">{fmtRp(qris.amount)}</p>
            <p className="t-body muted">Kode tagihan {qris.reference}</p>
          </div>
        </Modal>
      )}
    </>
  );
}

/** Satu tagihan: ringkasan angka, tombol bayar, lalu rincian, cicilan, pembayaran, dan bukti dalam tab. */
function Invoice({ inv, onTransfer, onQris, onWithdraw, onError }) {
  const [tab, setTab] = useState('rincian');
  const tabs = [
    { key: 'rincian', label: 'Rincian' },
    ...(inv.installments?.length ? [{ key: 'cicilan', label: 'Cicilan' }] : []),
    ...(inv.payments.length ? [{ key: 'bayar', label: 'Pembayaran' }] : []),
    ...(inv.proofs?.length ? [{ key: 'bukti', label: 'Bukti transfer' }] : []),
  ];
  const active = tabs.some((t) => t.key === tab) ? tab : 'rincian';

  return (
    <section className="invoice">
      <div className="item-head">
        <h2 className="t-h20">{inv.periodLabel}</h2>
        <Badge tone={PAY_STATE[inv.state][1]}>{PAY_STATE[inv.state][0]}</Badge>
        {inv.waiver && <Badge tone="info">Dispensasi KRS</Badge>}
      </div>
      <div className="stat-grid">
        <StatTile text label="Total" value={fmtRp(inv.total)} />
        <StatTile text label="Terbayar" value={fmtRp(inv.paid)} />
        <StatTile text label="Sisa" value={fmtRp(inv.remaining)} />
      </div>
      {inv.state !== 'lunas' && !inv.waiver && <Alert tone="warning">KRS belum bisa diajukan sebelum tagihan ini lunas.</Alert>}
      {inv.installments?.some((c) => c.state === 'terlambat') && <Alert tone="warning">Ada cicilan yang melewati jatuh tempo. Denda dikenakan sekali per cicilan terlambat.</Alert>}
      {inv.state !== 'lunas' && (
        <div className="row-actions invoice-pay">
          <Button onClick={() => onTransfer(inv)}>Transfer bank dan kirim bukti</Button>
          <Button variant="secondary" onClick={() => onQris(inv.id)}>Bayar dengan QRIS (demo)</Button>
        </div>
      )}
      <Tabs tabs={tabs} active={active} onChange={setTab} />
      {active === 'rincian' && (
        <DataTable
          columns={[{ key: 'name', header: 'Komponen' }, { key: 'amount', header: 'Jumlah', num: true, render: (r) => fmtRp(r.amount) }]}
          rows={inv.items.map((it, i) => ({ ...it, id: `${inv.id}-${i}` }))}
        />
      )}
      {active === 'cicilan' && <BillingInstallments rows={inv.installments} heading={false} />}
      {active === 'bayar' && (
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
      {active === 'bukti' && (
        <DataTable
          columns={[
            { key: 'transferredAt', header: 'Tanggal transfer' },
            { key: 'amount', header: 'Jumlah', num: true, render: (r) => fmtRp(r.amount) },
            { key: 'status', header: 'Status', render: (r) => <Badge tone={PROOF_STATUS[r.status][1]}>{PROOF_STATUS[r.status][0]}</Badge> },
            { key: 'decisionNote', header: 'Catatan', render: (r) => r.decisionNote || '-' },
            { key: '_act', header: '', render: (r) => (
              <span className="row-actions">
                <Button variant="secondary" onClick={() => downloadFile(`/billing/mine/proofs/${r.id}/file`, r.file.name).catch((err) => onError(err.message))}>Unduh</Button>
                {r.status === 'menunggu' && <Button variant="secondary" onClick={() => onWithdraw(r.id)}>Tarik</Button>}
              </span>
            ) },
          ]}
          rows={inv.proofs}
        />
      )}
    </section>
  );
}
