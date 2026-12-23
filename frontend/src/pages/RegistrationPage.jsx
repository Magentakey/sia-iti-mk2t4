import { useCallback, useEffect, useState } from 'react';
import { api } from '../api';
import { Alert, Badge, Card, DataTable, Input, PageHeader, Select } from '../components/ui';
import { REGISTRATION_REASON, REGISTRATION_STATUS } from './billingShared';

/** Daftar registrasi ulang periode aktif untuk Staf Akademik (tanpa nominal). Kontrak: GET /registration. */
export default function RegistrationPage() {
  const [rows, setRows] = useState([]);
  const [meta, setMeta] = useState(null);
  const [programs, setPrograms] = useState([]);
  const [filter, setFilter] = useState({ status: 'belum', studyProgramId: '', q: '' });
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    api('/study-programs?perPage=100').then((res) => setPrograms(res.data)).catch((err) => setError(err.message));
  }, []);

  const load = useCallback(async () => {
    setLoading(true); setError('');
    try {
      const qs = new URLSearchParams({ page, perPage: 10, status: filter.status });
      if (filter.studyProgramId) qs.set('studyProgramId', filter.studyProgramId);
      if (filter.q.trim()) qs.set('q', filter.q.trim());
      const res = await api(`/registration?${qs}`);
      setRows(res.data); setMeta(res.meta);
    } catch (err) { setError(err.message); } finally { setLoading(false); }
  }, [page, filter]);

  useEffect(() => {
    const t = setTimeout(load, 250);
    return () => clearTimeout(t);
  }, [load]);

  const change = (key) => (e) => { setPage(1); setFilter((f) => ({ ...f, [key]: e.target.value })); };
  const code = (id) => programs.find((p) => p.id === id)?.code ?? '-';

  const columns = [
    { key: 'studentIdentity', header: 'NIM', mono: true, render: (r) => r.studentIdentity || '-' },
    { key: 'studentName', header: 'Mahasiswa' },
    { key: 'studyProgramId', header: 'Prodi', render: (r) => code(r.studyProgramId) },
    { key: 'status', header: 'Status', render: (r) => <Badge tone={REGISTRATION_STATUS[r.status][1]}>{REGISTRATION_STATUS[r.status][0]}</Badge> },
    { key: 'reason', header: 'Keterangan', render: (r) => REGISTRATION_REASON[r.reason] },
  ];

  return (
    <>
      <PageHeader title="Registrasi ulang" subtitle="Status periode aktif. Mahasiswa otomatis terdaftar setelah tagihan lunas atau mendapat dispensasi." />
      {error && <Alert>{error}</Alert>}
      <Card>
        <div className="filter-grid filter-flush">
          <Select label="Status" value={filter.status} onChange={change('status')}
            options={Object.entries(REGISTRATION_STATUS).map(([value, [label]]) => ({ value, label }))} />
          <Select label="Program studi" value={filter.studyProgramId} onChange={change('studyProgramId')}
            options={[{ value: '', label: 'Semua prodi' }, ...programs.map((p) => ({ value: p.id, label: p.name }))]} />
          <Input label="Cari mahasiswa" value={filter.q} onChange={change('q')} />
        </div>
      </Card>
      <DataTable columns={columns} rows={rows.map((r) => ({ ...r, id: r.studentId }))} loading={loading} meta={meta} onPage={setPage} empty="Tidak ada mahasiswa pada status ini." />
    </>
  );
}
