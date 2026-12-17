import { useEffect, useState } from 'react';
import { MagnifyingGlass } from '@phosphor-icons/react';
import { api } from '../api';
import { Alert, DataTable, Input, PageHeader } from '../components/ui';

const EMPTY = { action: '', actor: '', objectType: '', from: '', to: '' };

const waktu = (iso) => (iso
  ? new Date(iso).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta', dateStyle: 'medium', timeStyle: 'medium' })
  : '-');

function Values({ label, value }) {
  if (!value || Object.keys(value).length === 0) return null;
  return (
    <div>
      <div className="t-caption muted">{label}</div>
      <pre className="t-mono13" style={{ margin: 0, whiteSpace: 'pre-wrap', wordBreak: 'break-word' }}>{JSON.stringify(value, null, 2)}</pre>
    </div>
  );
}

/** Audit log (Admin, hanya baca). Filter dikirim ke GET /audit-logs; tanggal dibaca sebagai hari WIB. */
export default function AuditLogPage() {
  const [draft, setDraft] = useState(EMPTY);
  const [filters, setFilters] = useState(EMPTY);
  const [page, setPage] = useState(1);
  const [rows, setRows] = useState([]);
  const [meta, setMeta] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    const qs = new URLSearchParams({ page, perPage: 20 });
    Object.entries(filters).forEach(([k, v]) => { if (v) qs.set(k, v); });
    let batal = false;
    api(`/audit-logs?${qs}`)
      .then((res) => { if (!batal) { setRows(res.data); setMeta(res.meta); setError(''); } })
      .catch((err) => { if (!batal) setError(err.message); })
      .finally(() => { if (!batal) setLoading(false); });
    return () => { batal = true; };
  }, [filters, page]);

  const set = (k) => (e) => setDraft((d) => ({ ...d, [k]: e.target.value }));
  const submit = (e) => { e.preventDefault(); setLoading(true); setPage(1); setFilters(draft); };
  const reset = () => { setLoading(true); setPage(1); setDraft(EMPTY); setFilters(EMPTY); };

  const columns = [
    { key: 'createdAt', header: 'Waktu (WIB)', render: (r) => waktu(r.createdAt) },
    { key: 'actorUsername', header: 'Pelaku', mono: true, render: (r) => r.actorUsername || <span className="muted">sistem</span> },
    { key: 'action', header: 'Aksi', mono: true },
    { key: 'objectType', header: 'Objek', render: (r) => (r.objectType ? `${r.objectType}${r.objectId ? ` · ${r.objectId}` : ''}` : '-') },
    {
      key: 'detail', header: 'Rincian',
      render: (r) => {
        const ada = r.reason || r.ipAddress || (r.oldValues && Object.keys(r.oldValues).length) || (r.newValues && Object.keys(r.newValues).length);
        if (!ada) return <span className="muted">-</span>;
        return (
          <details>
            <summary>Lihat</summary>
            {r.reason && <p className="t-body" style={{ margin: '4px 0' }}>Alasan: {r.reason}</p>}
            {r.ipAddress && <p className="t-caption muted" style={{ margin: '4px 0' }}>IP {r.ipAddress}</p>}
            <Values label="Nilai lama" value={r.oldValues} />
            <Values label="Nilai baru" value={r.newValues} />
          </details>
        );
      },
    },
  ];

  return (
    <>
      <PageHeader title="Audit log" subtitle="Catatan aksi penting di sistem. Hanya baca: tidak bisa diubah atau dihapus." />
      {error && <Alert>{error}</Alert>}
      <form className="filter-grid" onSubmit={submit}>
        <Input label="Aksi" placeholder="auth.login_failed" value={draft.action} onChange={set('action')} />
        <Input label="Pelaku" value={draft.actor} onChange={set('actor')} />
        <Input label="Jenis objek" value={draft.objectType} onChange={set('objectType')} />
        <Input label="Dari tanggal" type="date" value={draft.from} onChange={set('from')} />
        <Input label="Sampai tanggal" type="date" value={draft.to} onChange={set('to')} />
        <div className="filter-actions">
          <button className="btn" type="submit"><MagnifyingGlass size={16} /> Cari</button>
          <button className="btn" type="button" onClick={reset}>Atur ulang</button>
        </div>
      </form>
      <DataTable columns={columns} rows={rows} loading={loading} meta={meta} onPage={(p) => { setLoading(true); setPage(p); }} empty="Tidak ada catatan yang cocok." />
    </>
  );
}
