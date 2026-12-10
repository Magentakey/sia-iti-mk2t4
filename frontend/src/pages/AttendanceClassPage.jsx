import { useEffect, useState } from 'react';
import { Eye, Plus } from '@phosphor-icons/react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { api } from '../api';
import { Alert, Badge, Button, DataTable, PageHeader } from '../components/ui';
import { firstErrors } from './gradeShared';
import { fmtDay, fmtPercent, MEETING_STATE } from './attendanceShared';

/** Pertemuan dan rekap kehadiran satu kelas. Kontrak: /class-offerings/{id}/meetings, /attendance. */
export default function AttendanceClassPage() {
  const { classId } = useParams();
  const navigate = useNavigate();
  const [info, setInfo] = useState(null);
  const [summary, setSummary] = useState(null);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  const [tick, setTick] = useState(0);

  useEffect(() => {
    Promise.all([api(`/class-offerings/${classId}/meetings`), api(`/class-offerings/${classId}/attendance`)])
      .then(([m, s]) => { setInfo(m.data); setSummary(s.data); })
      .catch((err) => setError(err.message));
  }, [classId, tick]);

  async function openMeeting(slotId) {
    setBusy(true); setError('');
    try {
      const res = await api(`/class-offerings/${classId}/meetings`, { method: 'POST', body: { slotId } });
      navigate(`/presensi/pertemuan/${res.data.id}`);
    } catch (err) {
      setError(Object.values(firstErrors(err))[0] || err.message);
      setBusy(false);
      setTick((t) => t + 1);
    }
  }

  if (!info) return <>{error ? <Alert>{error}</Alert> : null}</>;

  const meetingColumns = [
    { key: 'number', header: 'Ke', num: true },
    { key: 'date', header: 'Tanggal', render: (r) => fmtDay(r.date) },
    { key: 'time', header: 'Jam', mono: true, render: (r) => `${r.startTime}-${r.endTime}` },
    { key: 'state', header: 'Status', render: (r) => <Badge tone={MEETING_STATE[r.state][1]}>{MEETING_STATE[r.state][0]}</Badge> },
    { key: 'counts', header: 'H / I / S / A', render: (r) => `${r.counts.hadir} / ${r.counts.izin} / ${r.counts.sakit} / ${r.counts.alpa}` },
    { key: '_act', header: '', render: (r) => <button className="icon-btn" onClick={() => navigate(`/presensi/pertemuan/${r.id}`)} aria-label={`Buka pertemuan ${r.number}`}><Eye size={18} /></button> },
  ];
  const summaryColumns = [
    { key: 'studentIdentity', header: 'NRP', mono: true, render: (r) => r.studentIdentity || '-' },
    { key: 'studentName', header: 'Mahasiswa' },
    { key: 'hadir', header: 'Hadir', num: true },
    { key: 'izin', header: 'Izin', num: true },
    { key: 'sakit', header: 'Sakit', num: true },
    { key: 'alpa', header: 'Alpa', num: true },
    { key: 'percent', header: 'Kehadiran', num: true, render: (r) => fmtPercent(r.percent) },
    { key: 'eligible', header: 'Ujian', render: (r) => (r.eligible === null ? '-' : <Badge tone={r.eligible ? 'success' : 'danger'}>{r.eligible ? 'Layak' : 'Belum layak'}</Badge>) },
  ];

  return (
    <>
      <PageHeader title={`Presensi ${info.courseCode} kelas ${info.className}`} subtitle={info.courseName} />
      <p className="t-body"><Link to={info.canManage ? '/presensi' : '/akademik/presensi'}>Kembali ke daftar kelas</Link></p>
      {error && <Alert>{error}</Alert>}

      {info.canManage && (
        <section style={{ marginBottom: 'var(--space-24)' }}>
          <h2 className="t-h20">Buka pertemuan</h2>
          {info.slots.length === 0 && <p className="t-body muted">Kelas belum dijadwalkan. Minta Staf Akademik atau Staf Prodi menyusun jadwal.</p>}
          <div className="toolbar toolbar-wide">
            {info.slots.map((s) => (
              <Button key={s.id} icon={Plus} variant={s.openNow ? 'primary' : 'secondary'} disabled={busy || !s.openNow} onClick={() => openMeeting(s.id)}>
                {s.label}
              </Button>
            ))}
          </div>
          <p className="t-caption muted">Tombol aktif hanya pada hari dan jam slot menurut jam server. Tanggal dan jam tidak bisa diatur sendiri.</p>
        </section>
      )}

      <section style={{ marginBottom: 'var(--space-24)' }}>
        <h2 className="t-h20">Pertemuan</h2>
        <DataTable columns={meetingColumns} rows={info.meetings} empty="Belum ada pertemuan." />
      </section>
      <section>
        <h2 className="t-h20">Rekap kehadiran</h2>
        <p className="t-body muted">{summary.finishedMeetings} pertemuan selesai. Layak ujian bila hadir minimal {summary.minPercent}%; izin dan sakit tidak dihitung hadir.</p>
        <DataTable columns={summaryColumns} rows={summary.students.map((s) => ({ ...s, id: s.studentId }))} empty="Belum ada peserta." />
      </section>
    </>
  );
}
