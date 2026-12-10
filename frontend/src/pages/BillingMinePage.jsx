import { useEffect, useState } from 'react';
import { api } from '../api';
import { Alert, Badge, DataTable, PageHeader } from '../components/ui';
import { PAY_STATE, fmtRp } from './billingShared';

/** Tagihan milik mahasiswa yang login. Kontrak: GET /billing/mine. */
export default function BillingMinePage() {
  const [rows, setRows] = useState(null);
  const [error, setError] = useState('');

  useEffect(() => {
    api('/billing/mine').then((res) => setRows(res.data)).catch((err) => setError(err.message));
  }, []);

  return (
    <>
      <PageHeader title="Tagihan saya" subtitle="Tagihan yang sudah diterbitkan Staf Keuangan. Pembayaran dicatat oleh Staf Keuangan setelah bukti diverifikasi." />
      {error && <Alert>{error}</Alert>}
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
    </>
  );
}
