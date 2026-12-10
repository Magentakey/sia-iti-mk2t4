import { useEffect, useState } from 'react';
import { Eye, PencilSimple as Pencil, Plus, Trash as Trash2 } from '@phosphor-icons/react';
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

  const [extra, setExtra] = useState({ date: '', startTime: '', endTime: '', topic: '' });
  const [editing, setEditing] = useState(null);

  async function openExtra(e) {
    e.preventDefault();
    setBusy(true); setError('');
    try {
      const body = { ...extra, topic: extra.topic || null };
      if (editing) {
        const row = info.meetings.find((m) => m.id === editing);
        const real = row && row.state !== 'dijadwalkan' && (row.counts.hadir + row.counts.izin + row.counts.sakit) > 0;
        if (real) {
          const reason = window.prompt('Pertemuan ini sudah punya presensi yang akan dihapus. Tulis alasan pemindahan (min. 5 karakter):');
          if (!reason) { setBusy(false); return; }
          body.reason = reason;
        }
      }
      if (editing) {
        await api(`/class-meetings/${editing}`, { method: 'PATCH', body });
      } else {
        await api(`/class-offerings/${classId}/meetings`, { method: 'POST', body });
      }
      setExtra({ date: '', startTime: '', endTime: '', topic: '' });
      setEditing(null);
    } catch (err) {
      setError(Object.values(firstErrors(err))[0] || err.message);
    }
    setBusy(false);
    setTick((t) => t + 1);
  }

  async function cancelMeeting(id) {
    if (!window.confirm('Batalkan pertemuan ini? Nomor pertemuan sesudahnya akan bergeser.')) return;
    setBusy(true); setError('');
    try {
      await api(`/class-meetings/${id}`, { method: 'DELETE' });
    } catch (err) {
      setError(Object.values(firstErrors(err))[0] || err.message);
    }
    setBusy(false);
    setTick((t) => t + 1);
  }

  function startEdit(r) {
    setEditing(r.id);
    setExtra({ date: r.date, startTime: r.startTime, endTime: r.endTime, topic: r.topic || '' });
  }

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
    { key: 'topic', header: 'Topik', render: (r) => (r.topic ? `${r.topic}${r.extra ? ' (pengganti)' : ''}` : (r.extra ? 'Pengganti/tambahan' : '-')) },
    { key: 'state', header: 'Status', render: (r) => <Badge tone={MEETING_STATE[r.state][1]}>{MEETING_STATE[r.state][0]}</Badge> },
    { key: 'counts', header: 'H / I / S / A', render: (r) => `${r.counts.hadir} / ${r.counts.izin} / ${r.counts.sakit} / ${r.counts.alpa}` },
    { key: '_act', header: '', render: (r) => (
      <span className="toolbar">
        <button className="icon-btn" onClick={() => navigate(`/presensi/pertemuan/${r.id}`)} aria-label={`Buka pertemuan ${r.number}`}><Eye size={18} /></button>
        {info.canManage && (
          <button className="icon-btn" onClick={() => startEdit(r)} aria-label={`Pindah jadwal pertemuan ${r.number}`}><Pencil size={18} /></button>
        )}
        {info.canManage && r.state === 'dijadwalkan' && (
          <button className="icon-btn" onClick={() => cancelMeeting(r.id)} aria-label={`Batalkan pertemuan ${r.number}`}><Trash2 size={18} /></button>
        )}
      </span>
    ) },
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
          <p className="t-caption muted">Tombol slot aktif hanya pada hari dan jam slot menurut jam server.</p>
          <h3 className="t-h16">{editing ? 'Pindah jadwal pertemuan' : 'Kelas pengganti atau tambahan'}</h3>
          <form className="toolbar toolbar-wide" onSubmit={openExtra}>
            <label className="field"><span className="t-label">Tanggal</span><input className="input" type="date" required value={extra.date} onChange={(e) => setExtra({ ...extra, date: e.target.value })} /></label>
            <label className="field"><span className="t-label">Mulai</span><input className="input" type="time" required value={extra.startTime} onChange={(e) => setExtra({ ...extra, startTime: e.target.value })} /></label>
            <label className="field"><span className="t-label">Selesai</span><input className="input" type="time" required value={extra.endTime} onChange={(e) => setExtra({ ...extra, endTime: e.target.value })} /></label>
            <label className="field"><span className="t-label">Topik</span><input className="input" maxLength={200} value={extra.topic} onChange={(e) => setExtra({ ...extra, topic: e.target.value })} /></label>
            <Button type="submit" icon={Plus} disabled={busy}>{editing ? 'Simpan jadwal' : 'Tambah pertemuan'}</Button>
            {editing && <Button type="button" variant="secondary" onClick={() => { setEditing(null); setExtra({ date: '', startTime: '', endTime: '', topic: '' }); }}>Batal ubah</Button>}
          </form>
          <p className="t-caption muted">Nomor pertemuan mengikuti urutan waktu: pertemuan berikutnya tidak boleh lebih awal dari yang sebelumnya, dan sebaliknya. Presensi baru bisa diisi saat jam mulai tiba (jam server). Pertemuan yang terlewat (mis. dosen sakit) bisa dipindah ke hari lain statusnya kembali menjadi dijadwalkan. Presensi yang sudah tercatat dihapus dan alasan wajib diisi.</p>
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
