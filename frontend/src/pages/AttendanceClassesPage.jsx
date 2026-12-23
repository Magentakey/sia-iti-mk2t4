import { useEffect, useState } from 'react';
import { ClipboardText } from '@phosphor-icons/react';
import { useNavigate } from 'react-router-dom';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { Alert, Card, DataTable, PageHeader, Select } from '../components/ui';
import { scheduleText } from './scheduleShared';

/** Daftar kelas untuk presensi: Dosen kelas yang diampu; Staf dan Admin semua kelas (Staf Prodi prodinya). */
export default function AttendanceClassesPage() {
  const { user } = useAuth();
  const navigate = useNavigate();
  const isDosen = user.role === 'dosen';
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
    const qs = new URLSearchParams({ perPage: 100, periodId });
    if (isDosen) qs.set('lecturerId', user.id);
    else if (user.role === 'staf_prodi' && user.studyProgramId) qs.set('studyProgramId', user.studyProgramId);
    api(`/class-offerings?${qs}`)
      .then((res) => setRows(res.data))
      .catch((err) => setError(err.message))
      .finally(() => setLoading(false));
  }, [periodId, isDosen, user.id, user.role, user.studyProgramId]);

  const columns = [
    { key: 'courseCode', header: 'Kode', mono: true },
    { key: 'courseName', header: 'Mata kuliah' },
    { key: 'name', header: 'Kelas' },
    { key: 'lecturerName', header: 'Dosen', render: (r) => r.lecturerName || '-' },
    { key: 'schedule', header: 'Jadwal', render: (r) => (r.schedule.length ? scheduleText(r.schedule) : <span className="muted">Belum dijadwalkan</span>) },
    {
      key: '_act', header: '',
      render: (r) => <button className="icon-btn" onClick={() => navigate(`/presensi/kelas/${r.id}`)} aria-label={`Presensi ${r.courseCode} kelas ${r.name}`}><ClipboardText size={18} /></button>,
    },
  ];

  return (
    <>
      <PageHeader
        title="Presensi"
        subtitle={isDosen ? 'Buka pertemuan selama jam kuliah, isi presensi, lalu tutup.' : 'Pantau presensi kelas. Koreksi setelah terkunci oleh Staf Akademik.'}
      />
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
      <DataTable columns={columns} rows={rows} loading={loading} empty="Tidak ada kelas pada periode ini." />
    </>
  );
}
