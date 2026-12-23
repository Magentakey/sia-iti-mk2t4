import { Badge, DataTable } from '../components/ui';
import { fmtRp } from './billingShared';

const STATE = { lunas: ['Lunas', 'success'], menunggu: ['Menunggu', 'info'], terlambat: ['Terlambat', 'danger'] };

/** Tabel rencana cicilan (staf dan mahasiswa). Kontrak: installments pada GET /billing/mine dan /billing/invoices/{id}. */
export default function BillingInstallments({ rows, heading = true }) {
  if (!rows?.length) return null;
  return (
    <>
      {heading && <h3 className="t-h16">Cicilan</h3>}
      <DataTable
        columns={[
          { key: 'seq', header: 'Ke' },
          { key: 'dueDate', header: 'Jatuh tempo' },
          { key: 'amount', header: 'Jumlah', num: true, render: (r) => fmtRp(r.amount) },
          { key: 'unpaid', header: 'Belum dibayar', num: true, render: (r) => fmtRp(r.unpaid) },
          { key: 'state', header: 'Status', render: (r) => <Badge tone={STATE[r.state][1]}>{STATE[r.state][0]}</Badge> },
          { key: 'feeAmount', header: 'Denda', num: true, render: (r) => (r.feeAmount ? fmtRp(r.feeAmount) : '-') },
        ]}
        rows={rows}
      />
    </>
  );
}
