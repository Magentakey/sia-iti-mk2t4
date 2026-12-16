import { useEffect, useState } from 'react';
import { api } from '../api';
import QrCode from '../components/QrCode';
import { Alert, Badge, Button, DataTable, Modal, PageHeader } from '../components/ui';
import { PAY_STATE, REGISTRATION_REASON, REGISTRATION_STATUS, fmtRp } from './billingShared';

/** Tagihan milik mahasiswa yang login. Kontrak: GET /billing/mine. */
export default function BillingMinePage() {
  const [rows, setRows] = useState(null);
  const [error, setError] = useState('');
  const [registration, setRegistration] = useState(null);
  const [qris, setQris] = useState(null);

  useEffect(() => {
    api('/billing/mine').then((res) => setRows(res.data)).catch((err) => setError(err.message));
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
            <p><Button onClick={() => openQris(inv.id)}>Bayar dengan QRIS (demo)</Button></p>
          )}
          <DataTable
            columns={[{ key: 'name', header: 'Komponen' }, { key: 'amount', header: 'Jumlah', num: true, render: (r) => fmtRp(r.amount) }]}
            rows={inv.items.map((it, i) => ({ ...it, id: `${inv.id}-${i}` }))}
          />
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
        </section>
      ))}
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
