import { useCallback, useEffect, useState } from 'react';
import { DownloadSimple } from '@phosphor-icons/react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { Alert, Badge, Button, Card, DataTable, Input, PageHeader, Select, StatTile } from '../components/ui';
import { downloadFile } from './billingShared';

const STATUS = [{ value: '', label: 'Semua status' }, { value: 'memenuhi', label: 'Memenuhi' }, { value: 'belum', label: 'Belum memenuhi' }];

/** Rekap poin SKKM per mahasiswa aktif. Staf PKA dan Staf Akademik semua prodi; Staf Prodi hanya prodinya (dicek server). */
export default function SkkmReportPage() {
  const { user } = useAuth();
  const [filter, setFilter] = useState({ q: '', entryYear: '', studyProgramId: '', status: '' });
  const [page, setPage] = useState(1);
  const [programs, setPrograms] = useState([]);
  const [rows, setRows] = useState([]);
  const [meta, setMeta] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const query = useCallback((withPage) => {
    const p = new URLSearchParams();
    Object.entries(filter).forEach(([k, v]) => { if (v !== '') p.set(k, v); });
    if (withPage) p.set('page', page);
    return p.toString();
  }, [filter, page]);

  useEffect(() => {
    if (user.role !== 'staf_prodi') api('/study-programs?perPage=100').then((r) => setPrograms(r.data)).catch(() => {});
  }, [user.role]);

  useEffect(() => {
    api(`/skkm/summary?${query(true)}`)
      .then((r) => { setRows(r.data.map((x) => ({ ...x, id: x.studentId }))); setMeta(r.meta); setError(''); })
      .catch((e) => setError(e.message))
      .finally(() => setLoading(false));
  }, [query]);

  const change = (key) => (e) => { setLoading(true); setPage(1); setFilter((f) => ({ ...f, [key]: e.target.value })); };
  const sum = meta?.summary;
  const columns = [
    { key: 'identity', header: 'NIM', mono: true }, { key: 'name', header: 'Nama' },
    { key: 'program', header: 'Prodi', render: (r) => r.program || '-' }, { key: 'entryYear', header: 'Angkatan', render: (r) => r.entryYear || '-' },
    { key: 'points', header: 'Poin', num: true }, { key: 'minPoints', header: 'Minimal', num: true }, { key: 'remaining', header: 'Kurang', num: true },
    { key: 'pending', header: 'Menunggu', num: true },
    { key: 'met', header: 'Status', render: (r) => <Badge tone={r.met ? 'success' : 'warning'}>{r.met ? 'Memenuhi' : 'Belum'}</Badge> },
  ];

  return (
    <>
      <PageHeader title="Rekap poin SKKM" subtitle="Poin disetujui per mahasiswa aktif terhadap minimal angkatannya. Yang paling kurang di atas."
        actions={<Button variant="secondary" icon={DownloadSimple} onClick={() => downloadFile(`/skkm/summary/export?${query(false)}`, 'rekap-skkm.csv').catch((e) => setError(e.message))}>Unduh CSV</Button>} />
      {error && <Alert>{error}</Alert>}
      <Card>
        <div className="filter-grid filter-flush">
        <Input label="Cari" placeholder="Nama atau NIM" value={filter.q} onChange={change('q')} />
        <Input label="Angkatan" type="number" placeholder="mis. 2023" value={filter.entryYear} onChange={change('entryYear')} />
        {user.role !== 'staf_prodi' && <Select label="Prodi" value={filter.studyProgramId} onChange={change('studyProgramId')} options={[{ value: '', label: 'Semua prodi' }, ...programs.map((p) => ({ value: p.id, label: p.name }))]} />}
        <Select label="Status" value={filter.status} onChange={change('status')} options={STATUS} />
        </div>
      </Card>
      {sum && (
        <div className="stat-grid">
          <StatTile label="Mahasiswa" value={sum.total} hint="Sesuai filter" />
          <StatTile label="Memenuhi" value={sum.met} />
          <StatTile label="Belum memenuhi" value={sum.notMet} />
          <StatTile label="Menunggu validasi" value={sum.pending} hint="Pengajuan" />
        </div>
      )}
      <DataTable columns={columns} rows={rows} loading={loading} meta={meta} onPage={(n) => { setLoading(true); setPage(n); }} empty="Tidak ada mahasiswa yang cocok." />
    </>
  );
}
