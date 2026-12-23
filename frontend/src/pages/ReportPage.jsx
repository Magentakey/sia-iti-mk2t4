import { useEffect, useState } from 'react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { DownloadSimple } from '@phosphor-icons/react';
import { downloadFile } from './billingShared';
import { Alert, Badge, Button, Card, DataTable, PageHeader, Select, StatTile } from '../components/ui';

const pct = (v) => (v === null || v === undefined ? '-' : `${Number(v).toLocaleString('id-ID', { maximumFractionDigits: 1 })}%`);
const num = (v) => (v === null || v === undefined ? '-' : Number(v).toLocaleString('id-ID'));

/** Laporan agregat per prodi dan periode. Hanya angka ringkasan; kelompok kecil disamarkan untuk Pimpinan (I-02). */
export default function ReportPage() {
  const { user } = useAuth();
  const [periods, setPeriods] = useState([]);
  const [periodId, setPeriodId] = useState('');
  const [data, setData] = useState(null);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    api('/academic-periods?perPage=100').then((res) => setPeriods(res.data)).catch((err) => setError(err.message));
  }, []);

  useEffect(() => {
    api(`/reports/overview${periodId ? `?periodId=${periodId}` : ''}`)
      .then((res) => { setData(res.data); setError(''); })
      .catch((err) => setError(err.message))
      .finally(() => setLoading(false));
  }, [periodId]);

  const masked = <span className="muted" title="Kelompok kurang dari batas minimal, disamarkan">disamarkan</span>;
  const cell = (suppressed, value) => (suppressed ? masked : value);

  const columns = [
    { key: 'code', header: 'Prodi', mono: true, render: (r) => `${r.code} ${r.name}` },
    { key: 'students', header: 'Mahasiswa', num: true, render: (r) => num(r.students) },
    { key: 'krs', header: 'KRS disetujui / total', num: true, render: (r) => (r.krs ? cell(r.krs.suppressed, `${num(r.krs.disetujui)} / ${num(r.krs.total)}`) : '-') },
    { key: 'classes', header: 'Kelas', num: true, render: (r) => (r.classes ? num(r.classes.total) : '-') },
    { key: 'fill', header: 'Keterisian kuota', num: true, render: (r) => (r.classes ? pct(r.classes.fillRate) : '-') },
    { key: 'gradeN', header: 'Nilai terkunci', num: true, render: (r) => (r.grades ? `${num(r.grades.students)} nilai` : '-') },
    { key: 'avg', header: 'Rata-rata nilai', num: true, render: (r) => (r.grades ? cell(r.grades.suppressed, r.grades.average === null ? '-' : num(r.grades.average)) : '-') },
    { key: 'pass', header: 'Kelulusan', num: true, render: (r) => (r.grades ? cell(r.grades.suppressed, pct(r.grades.passRate)) : '-') },
    {
      key: 'att', header: 'Layak ujian', num: true,
      render: (r) => (r.attendance ? cell(r.attendance.suppressed, r.attendance.eligibleRate === null ? '-' : `${pct(r.attendance.eligibleRate)} (${num(r.attendance.eligible)}/${num(r.attendance.measured)})`) : '-'),
    },
  ];

  const letters = ['A', 'AB', 'B', 'BC', 'C', 'D', 'E'];
  const distRows = (data?.programs || []).filter((p) => p.grades && p.grades.distribution).map((p) => ({ id: p.prodiId, code: p.code, ...p.grades.distribution }));
  const distColumns = [{ key: 'code', header: 'Prodi', mono: true }, ...letters.map((l) => ({ key: l, header: l, num: true }))];

  return (
    <>
      <PageHeader
        title="Laporan" subtitle="Ringkasan per prodi untuk satu periode. Hanya angka agregat, tanpa data per orang."
        actions={['admin', 'staf_akademik', 'staf_prodi'].includes(user?.role) && (
          <Button variant="secondary" icon={DownloadSimple} disabled={!data?.period} onClick={() => downloadFile(`/reports/grades/export${periodId ? `?periodId=${periodId}` : ''}`, 'rekap-khs.csv').catch((err) => setError(err.message))}>Unduh rekap KHS (CSV)</Button>
        )}
      />
      {error && <Alert>{error}</Alert>}
      <Card actions={data?.period && <Badge tone={data.period.status === 'aktif' ? 'success' : 'neutral'}>{data.period.academicYear} {data.period.semester}</Badge>}>
        <div className="filter-grid filter-flush">
          <Select
            label="Periode"
            value={periodId}
            onChange={(e) => { setLoading(true); setPeriodId(e.target.value); }}
            options={[{ value: '', label: 'Periode aktif' }, ...periods.map((p) => ({ value: p.id, label: `${p.academicYear} ${p.semester}${p.status === 'aktif' ? ' (aktif)' : ''}` }))]}
          />
        </div>
      </Card>
      {data && !data.period && <Alert tone="info">Belum ada periode aktif. Pilih periode lain untuk melihat laporan.</Alert>}
      {data?.minGroup && <p className="t-caption muted">Angka dari kelompok kurang dari {data.minGroup} orang disamarkan supaya tidak mengenali individu.</p>}
      {data?.period && (
        <div className="stat-grid">
          <StatTile label="Mahasiswa" value={num(data.totals.students)} loading={loading} />
          <StatTile label="Kelas" value={num(data.totals.classes)} loading={loading} />
          <StatTile label="Kuota terisi" value={num(data.totals.filled)} hint={`Dari ${num(data.totals.quota)} kursi`} loading={loading} />
        </div>
      )}
      <DataTable columns={columns} rows={(data?.programs || []).map((p) => ({ ...p, id: p.prodiId }))} loading={loading} empty="Belum ada prodi." />
      {data?.period && (
        <section className="report-section">
          <h2 className="t-h16">Sebaran nilai (kelas terkunci)</h2>
          <DataTable columns={distColumns} rows={distRows} loading={loading} empty="Belum ada nilai terkunci, atau kelompok terlalu kecil." />
        </section>
      )}
    </>
  );
}
