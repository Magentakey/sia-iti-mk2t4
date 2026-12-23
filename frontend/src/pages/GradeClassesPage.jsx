import { useEffect, useState } from 'react';
import { PencilSimple } from '@phosphor-icons/react';
import { useNavigate } from 'react-router-dom';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { Alert, Badge, Card, DataTable, PageHeader, Select } from '../components/ui';

/** Daftar kelas yang diampu dosen untuk mengisi nilai. Kontrak: GET /class-offerings?lecturerId=. */
export default function GradeClassesPage() {
  const { user } = useAuth();
  const navigate = useNavigate();
  const [periods, setPeriods] = useState([]);
  const [periodId, setPeriodId] = useState('');
  const [rows, setRows] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    api('/academic-periods?perPage=100').then((res) => {
      setPeriods(res.data);
      const active = res.data.find((p) => p.status === 'aktif') || res.data[0];
      setPeriodId(active ? active.id : '');
      if (!active) setLoading(false);
    }).catch((err) => { setError(err.message); setLoading(false); });
  }, []);

  useEffect(() => {
    if (!periodId) return;
    api(`/class-offerings?${new URLSearchParams({ perPage: 100, periodId, lecturerId: user.id })}`)
      .then((res) => setRows(res.data))
      .catch((err) => setError(err.message))
      .finally(() => setLoading(false));
  }, [periodId, user.id]);

  const columns = [
    { key: 'courseCode', header: 'Kode', mono: true },
    { key: 'courseName', header: 'Mata kuliah' },
    { key: 'name', header: 'Kelas' },
    { key: 'credits', header: 'SKS', num: true, render: (r) => r.courseCredits },
    { key: 'gradesLocked', header: 'Nilai', render: (r) => (r.gradesLocked ? <Badge tone="success">Terkunci</Badge> : <Badge tone="warning">Belum dikunci</Badge>) },
    {
      key: '_act', header: '',
      render: (r) => (
        <button className="icon-btn" onClick={() => navigate(`/nilai/kelas/${r.id}`)} aria-label={`Nilai ${r.courseCode} kelas ${r.name}`}><PencilSimple size={18} /></button>
      ),
    },
  ];

  return (
    <>
      <PageHeader title="Nilai" subtitle="Atur komponen penilaian, isi nilai, lalu kunci nilai akhir kelas yang Anda ampu." />
      {error && <Alert>{error}</Alert>}
      <Card>
        <div className="filter-grid filter-flush">
          <Select
            label="Periode" value={periodId}
            onChange={(e) => { setLoading(true); setPeriodId(e.target.value); }}
            options={periods.map((p) => ({ value: p.id, label: `${p.academicYear} ${p.semester}` }))}
          />
        </div>
      </Card>
      <DataTable columns={columns} rows={rows} loading={loading} empty="Anda belum mengampu kelas pada periode ini." />
    </>
  );
}
