import { useCallback, useEffect, useState } from 'react';
import { api } from '../api';
import { Alert, Badge, Card, DataTable, Input, PageHeader } from '../components/ui';

/**
 * Status lunas atau belum per mahasiswa untuk Staf Akademik dan Staf Prodi (tanpa nominal).
 * Staf Prodi hanya prodinya. Kontrak: GET /billing/status.
 */
export default function BillingStatusPage() {
  const [rows, setRows] = useState([]);
  const [meta, setMeta] = useState(null);
  const [page, setPage] = useState(1);
  const [q, setQ] = useState('');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const load = useCallback(async () => {
    setLoading(true); setError('');
    try {
      const qs = new URLSearchParams({ page, perPage: 10 });
      if (q.trim()) qs.set('q', q.trim());
      const res = await api(`/billing/status?${qs}`);
      setRows(res.data); setMeta(res.meta);
    } catch (err) { setError(err.message); } finally { setLoading(false); }
  }, [page, q]);

  useEffect(() => {
    const t = setTimeout(load, 250);
    return () => clearTimeout(t);
  }, [load]);

  const columns = [
    { key: 'studentIdentity', header: 'NIM', mono: true, render: (r) => r.studentIdentity || '-' },
    { key: 'studentName', header: 'Mahasiswa' },
    { key: 'settled', header: 'Tagihan periode aktif', render: (r) => <Badge tone={r.settled ? 'success' : 'danger'}>{r.settled ? 'Lunas' : 'Belum lunas'}</Badge> },
    { key: 'waiver', header: 'Dispensasi KRS', render: (r) => (r.waiver ? 'Ada' : '-') },
  ];

  return (
    <>
      <PageHeader title="Status pembayaran" subtitle="Hanya status lunas atau belum untuk periode aktif. Nominal dan rincian hanya diketahui Staf Keuangan." />
      {error && <Alert>{error}</Alert>}
      <Card>
        <div className="filter-grid filter-flush">
          <Input label="Cari mahasiswa" value={q} onChange={(e) => { setPage(1); setQ(e.target.value); }} />
        </div>
      </Card>
      <DataTable columns={columns} rows={rows.map((r) => ({ ...r, id: r.studentId }))} loading={loading} meta={meta} onPage={setPage} empty="Belum ada tagihan terbit pada periode aktif." />
    </>
  );
}
