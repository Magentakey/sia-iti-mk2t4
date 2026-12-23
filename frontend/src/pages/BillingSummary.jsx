import { useEffect, useState } from 'react';
import { api } from '../api';
import { Alert, DataTable, PageHeader } from '../components/ui';
import { fmtRp } from './billingShared';

/** Ringkasan tagihan per prodi untuk periode aktif. Pimpinan: kelompok kecil disamarkan. GET /billing/summary. */
export function BillingSummaryTable() {
  const [data, setData] = useState(null);
  const [error, setError] = useState('');

  useEffect(() => {
    api('/billing/summary').then((res) => setData(res.data)).catch((err) => setError(err.message));
  }, []);

  const cell = (r, v, fmt = (x) => x) => (r.suppressed ? 'Disamarkan' : fmt(v));
  const columns = [
    { key: 'studyProgramName', header: 'Program studi', render: (r) => `${r.studyProgramCode} ${r.studyProgramName}` },
    { key: 'invoices', header: 'Tagihan', num: true, render: (r) => cell(r, r.invoices) },
    { key: 'settled', header: 'Lunas', num: true, render: (r) => cell(r, r.settled) },
    { key: 'unsettled', header: 'Belum lunas', num: true, render: (r) => cell(r, r.unsettled) },
    { key: 'billed', header: 'Ditagihkan', num: true, render: (r) => cell(r, r.billed, fmtRp) },
    { key: 'paid', header: 'Terbayar', num: true, render: (r) => cell(r, r.paid, fmtRp) },
  ];

  return (
    <>
      {error && <Alert>{error}</Alert>}
      {data && !data.period && <Alert tone="warning">Belum ada periode akademik aktif.</Alert>}
      {data?.period && <p className="t-body muted summary-note">Periode {data.period.label}. Kelompok kurang dari {data.minGroup} tagihan disamarkan untuk Pimpinan.</p>}
      <DataTable columns={columns} rows={(data?.programs || []).map((p) => ({ ...p, id: p.studyProgramId }))} loading={!data && !error} empty="Belum ada data." />
    </>
  );
}

export default function BillingSummaryPage() {
  return (
    <>
      <PageHeader title="Ringkasan tagihan" subtitle="Agregat per program studi, tanpa data per orang." />
      <BillingSummaryTable />
    </>
  );
}
