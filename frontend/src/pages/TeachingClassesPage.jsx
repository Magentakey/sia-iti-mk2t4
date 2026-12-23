import { useEffect, useState } from 'react';
import { BookOpenText, CalendarBlank, ClipboardText, ListChecks } from '@phosphor-icons/react';
import { useNavigate } from 'react-router-dom';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { Alert, Card, DataTable, PageHeader, Select } from '../components/ui';
import { scheduleText } from './scheduleShared';

/**
 * Kelas saya (Dosen): kelas yang diampu per periode, dengan pintasan ke presensi, nilai, dan jadwal.
 * Materi dan tugas per kelas hanya teks dan tautan (unggah berkas menunggu penyimpanan yang aman).
 */
export default function TeachingClassesPage() {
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
    const qs = new URLSearchParams({ perPage: 100, periodId, lecturerId: user.id });
    api(`/class-offerings?${qs}`)
      .then((res) => setRows(res.data))
      .catch((err) => setError(err.message))
      .finally(() => setLoading(false));
  }, [periodId, user.id]);

  const columns = [
    { key: 'courseCode', header: 'Kode', mono: true },
    { key: 'courseName', header: 'Mata kuliah' },
    { key: 'name', header: 'Kelas' },
    { key: 'filled', header: 'Mahasiswa', num: true, render: (r) => `${r.filled}/${r.quota}` },
    { key: 'schedule', header: 'Jadwal', render: (r) => (r.schedule.length ? scheduleText(r.schedule) : <span className="muted">Belum dijadwalkan</span>) },
    {
      key: '_act', header: '',
      render: (r) => (
        <span className="row-actions">
          <button className="icon-btn" onClick={() => navigate(`/kelas-saya/${r.id}/materi`)} aria-label={`Materi dan tugas ${r.courseCode} kelas ${r.name}`}><BookOpenText size={18} /></button>
          <button className="icon-btn" onClick={() => navigate(`/presensi/kelas/${r.id}`)} aria-label={`Presensi ${r.courseCode} kelas ${r.name}`}><ClipboardText size={18} /></button>
          <button className="icon-btn" onClick={() => navigate(`/nilai/kelas/${r.id}`)} aria-label={`Nilai ${r.courseCode} kelas ${r.name}`}><ListChecks size={18} /></button>
          <button className="icon-btn" onClick={() => navigate('/jadwal')} aria-label="Jadwal mengajar"><CalendarBlank size={18} /></button>
        </span>
      ),
    },
  ];

  return (
    <>
      <PageHeader title="Kelas saya" subtitle="Kelas yang Anda ampu. Ikon di kanan membuka materi dan tugas, presensi, nilai, dan jadwal kelas." />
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
