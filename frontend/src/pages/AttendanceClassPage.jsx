import { useEffect, useState } from 'react';
import { Eye, PencilSimple as Pencil, Plus } from '@phosphor-icons/react';
import { useNavigate, useParams } from 'react-router-dom';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { Alert, Badge, Button, Card, DataTable, EmptyState, Input, Modal, PageHeader, Select, Skeleton, StatTile, Tabs } from '../components/ui';
import { firstErrors } from './gradeShared';
import RoomRequestOfferModal from '../components/RoomRequestOfferModal';
import { fmtDay, fmtPercent, MEETING_STATE } from './attendanceShared';
import { endAfter } from './scheduleShared';

/** Pertemuan dan rekap kehadiran satu kelas. Kontrak: /class-offerings/{id}/meetings, /attendance. */
export default function AttendanceClassPage() {
  const { classId } = useParams();
  const navigate = useNavigate();
  const { user } = useAuth();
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
  const [move, setMove] = useState(null); // { row, date, startTime, endTime, roomId, topic, reason, error }
  const [rooms, setRooms] = useState([]);
  const [notice, setNotice] = useState('');
  const [offer, setOffer] = useState(null);
  const [tab, setTab] = useState('pertemuan');

  const canReschedule = !!info?.canReschedule;
  useEffect(() => {
    if (canReschedule) api(`/rooms?classId=${classId}&perPage=100`).then((r) => setRooms(r.data)).catch(() => setRooms([]));
  }, [canReschedule, classId]);

  async function openExtra(e) {
    e.preventDefault();
    setBusy(true); setError('');
    try {
      await api(`/class-offerings/${classId}/meetings`, { method: 'POST', body: { ...extra, topic: extra.topic || null } });
      setExtra({ date: '', startTime: '', endTime: '', topic: '' });
    } catch (err) {
      setError(Object.values(firstErrors(err))[0] || err.message);
    }
    setBusy(false);
    setTick((t) => t + 1);
  }

  async function submitMove(e) {
    e.preventDefault();
    setBusy(true);
    const { row, date, startTime, endTime, roomId, topic, reason } = move;
    try {
      const res = await api(`/class-meetings/${row.id}`, {
        method: 'PATCH',
        body: { date, startTime, endTime, roomId: roomId || null, topic: topic || null, reason: reason.trim() || null },
      });
      setMove(null);
      setNotice(res.data.studentConflicts > 0
        ? `Jadwal diubah. ${res.data.studentConflicts} mahasiswa bentrok dengan kelas lain; mereka dan Staf Akademik sudah diberi tahu.`
        : `Jadwal diubah.${res.data.holiday ? ` Catatan: tanggal itu libur (${res.data.holiday}).` : ''}`);
      setTick((t) => t + 1);
    } catch (err) {
      const errs = firstErrors(err);
      setMove((m) => ({ ...m, error: Object.values(errs).join(' ') || err.message }));
      const room = rooms.find((o) => o.id === roomId);
      if (errs.roomId && room?.needsRequest && ['dosen', 'staf_akademik', 'staf_prodi'].includes(user.role)) setOffer({ room, reason: errs.roomId });
    }
    setBusy(false);
  }

  async function setExam(id, examType) {
    setBusy(true); setError('');
    try {
      await api(`/class-meetings/${id}/exam`, { method: 'PATCH', body: { examType: examType || null } });
    } catch (err) {
      setError(Object.values(firstErrors(err))[0] || err.message);
    }
    setBusy(false);
    setTick((t) => t + 1);
  }

  function startMove(r) {
    setMove({ row: r, date: r.date, startTime: r.startTime, endTime: r.endTime, roomId: r.roomId || '', topic: r.topic || '', reason: '', error: '' });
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

  if (!info) {
    return (
      <>
        <PageHeader title="Presensi kelas" />
        {error ? <Alert>{error}</Alert> : <Card><div className="stack"><Skeleton width="40%" /><Skeleton width="80%" /><Skeleton width="65%" /></div></Card>}
      </>
    );
  }

  const meetingColumns = [
    { key: 'number', header: 'Ke', num: true },
    { key: 'date', header: 'Tanggal', render: (r) => <>{fmtDay(r.date)}{r.movedFrom && <div className="t-caption muted">Dipindah dari {fmtDay(r.movedFrom.date)}</div>}</> },
    { key: 'time', header: 'Jam', mono: true, render: (r) => `${r.startTime}-${r.endTime}` },
    { key: 'roomCode', header: 'Ruang', render: (r) => r.roomCode || '-' },
    { key: 'examType', header: 'Ujian', render: (r) => (info.canReschedule ? (
      <select className="input cell-select" aria-label={`Jenis pertemuan ${r.number}`} disabled={busy} value={r.examType || ''} onChange={(e) => setExam(r.id, e.target.value)}>
        <option value="">-</option>
        <option value="uts">UTS</option>
        <option value="uas">UAS</option>
      </select>
    ) : (r.examType ? r.examType.toUpperCase() : '-')) },
    { key: 'topic', header: 'Topik', render: (r) => (r.topic ? `${r.topic}${r.extra ? ' (pengganti)' : ''}` : (r.extra ? 'Pengganti/tambahan' : '-')) },
    { key: 'state', header: 'Status', render: (r) => <Badge tone={MEETING_STATE[r.state][1]}>{MEETING_STATE[r.state][0]}</Badge> },
    { key: 'counts', header: 'H / I / S / A', render: (r) => `${r.counts.hadir} / ${r.counts.izin} / ${r.counts.sakit} / ${r.counts.alpa}` },
    { key: '_act', header: '', render: (r) => (
      <span className="row-actions">
        <button className="icon-btn" onClick={() => navigate(`/presensi/pertemuan/${r.id}`)} aria-label={`Buka pertemuan ${r.number}`}><Eye size={18} /></button>
        {info.canReschedule && (
          <button className="icon-btn" onClick={() => startMove(r)} aria-label={`Ganti jadwal pertemuan ${r.number}`} title="Ganti jadwal"><Pencil size={18} /></button>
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
    {
      key: 'eligible', header: 'Kelayakan ujian',
      render: (r) => {
        if (!r.examAllowed) {
          const alasan = r.examBlockReasons.map((x) => (x === 'tagihan' ? 'tagihan' : `presensi di bawah ${summary.minPercent}%`)).join(', ');
          return <Badge tone="danger">{`Ditahan: ${alasan}`}</Badge>;
        }
        return r.eligible === null ? '-' : <Badge tone="success">Layak</Badge>;
      },
    },
  ];

  const roomOptions = [
    { value: '', label: 'Tetap' },
    ...rooms.map((o) => ({ value: o.id, label: `${o.code} (${o.capacity})${o.studyProgramCode ? ` · ${o.studyProgramCode}` : ' · umum'}${o.type === 'lab' ? ' · lab' : ''}${o.needsRequest ? ' · perlu diajukan' : ''}` })),
  ];
  const listPath = info.canManage ? '/presensi' : '/akademik/presensi';

  return (
    <>
      <PageHeader title={`Presensi ${info.courseCode} kelas ${info.className}`} subtitle={info.courseName}
        breadcrumb={[{ label: 'Beranda', to: '/' }, { label: 'Presensi', to: listPath }, { label: `${info.courseCode} kelas ${info.className}` }]} />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone={notice.includes('bentrok') ? 'warning' : 'success'}>{notice}</Alert>}

      <div className="stat-grid">
        <StatTile label="Pertemuan selesai" value={summary.finishedMeetings} />
        <StatTile label="Peserta" value={summary.students.length} />
        <StatTile label="Ditahan dari ujian" value={summary.examBlockedCount} hint={`Batas kehadiran ${summary.minPercent}%`} />
      </div>

      {info.canManage && (
        <Card title="Buka pertemuan" subtitle="Tombol slot aktif hanya pada hari dan jam slot menurut jam server.">
          {info.slots.length === 0 && <EmptyState title="Kelas belum dijadwalkan">Minta Staf Akademik atau Staf Prodi menyusun jadwal.</EmptyState>}
          <div className="row-actions">
            {info.slots.map((s) => (
              <Button key={s.id} icon={Plus} variant={s.openNow ? 'primary' : 'secondary'} disabled={busy || !s.openNow} onClick={() => openMeeting(s.id)}>
                {s.label}
              </Button>
            ))}
          </div>
          {info.meetings.length < 16 && (
            <form className="stack meeting-section mt-16" onSubmit={openExtra}>
              <h3 className="t-h16">Kelas pengganti atau tambahan</h3>
              <p className="t-caption muted">Jam selesai terisi otomatis {info.defaultMinutes} menit setelah jam mulai (1 SKS = 50 menit) dan boleh diubah.</p>
              <div className="form-cols">
                <Input label="Tanggal" type="date" required value={extra.date} onChange={(e) => setExtra({ ...extra, date: e.target.value })} />
                <Input label="Mulai" type="time" required value={extra.startTime} onChange={(e) => setExtra({ ...extra, startTime: e.target.value, endTime: endAfter(e.target.value, info.defaultMinutes) || extra.endTime })} />
                <Input label="Selesai" type="time" required value={extra.endTime} onChange={(e) => setExtra({ ...extra, endTime: e.target.value })} />
                <Input label="Topik" maxLength={200} value={extra.topic} onChange={(e) => setExtra({ ...extra, topic: e.target.value })} />
              </div>
              <div><Button type="submit" variant="secondary" icon={Plus} disabled={busy}>Tambah pertemuan</Button></div>
            </form>
          )}
          <p className="t-caption muted mt-8">Presensi baru bisa diisi saat jam mulai tiba (jam server). Mengganti jadwal satu pertemuan tidak menggeser pertemuan lain.</p>
        </Card>
      )}

      <Tabs tabs={[{ key: 'pertemuan', label: 'Pertemuan' }, { key: 'rekap', label: 'Rekap kehadiran' }]} active={tab} onChange={setTab} />
      {tab === 'pertemuan' && <DataTable columns={meetingColumns} rows={info.meetings} empty="Belum ada pertemuan." />}
      {tab === 'rekap' && (
        <>
          <p className="t-body muted rekap-note">Peserta ditahan dari ujian otomatis bila hadir di bawah {summary.minPercent}%; izin dan sakit tidak dihitung hadir.</p>
          <DataTable columns={summaryColumns} rows={summary.students.map((s) => ({ ...s, id: s.studentId }))} empty="Belum ada peserta." />
        </>
      )}

      {move && (
        <Modal
          title={`Ganti jadwal pertemuan ${move.row.number}`} onClose={() => setMove(null)}
          footer={(
            <>
              <Button type="button" variant="secondary" onClick={() => setMove(null)}>Batal</Button>
              <Button type="submit" form="att-move" disabled={busy}>Simpan jadwal</Button>
            </>
          )}
        >
          <form id="att-move" className="form-grid" onSubmit={submitMove}>
            {move.error && <Alert>{move.error}</Alert>}
            <Input label="Tanggal" type="date" required value={move.date} onChange={(e) => setMove({ ...move, date: e.target.value })} />
            <div className="form-cols">
              <Input label="Mulai" type="time" required value={move.startTime} onChange={(e) => setMove({ ...move, startTime: e.target.value, endTime: endAfter(e.target.value, info.defaultMinutes) || move.endTime })} />
              <Input label="Selesai" type="time" required value={move.endTime} onChange={(e) => setMove({ ...move, endTime: e.target.value })} />
            </div>
            <Select label="Ruang" value={move.roomId} options={roomOptions} onChange={(e) => setMove({ ...move, roomId: e.target.value })} />
            <Input label="Topik" maxLength={200} value={move.topic} onChange={(e) => setMove({ ...move, topic: e.target.value })} />
            <Input label="Alasan" hint="Wajib bila presensi sudah tercatat; presensinya akan dihapus." minLength={5} maxLength={500} value={move.reason} onChange={(e) => setMove({ ...move, reason: e.target.value })} />
          </form>
        </Modal>
      )}

      {offer && move && (
        <RoomRequestOfferModal
          room={offer.room} reason={offer.reason} onClose={() => setOffer(null)}
          defaults={{ meetingId: move.row.id, title: `Kuliah ${info.courseCode} kelas ${info.className} pertemuan ${move.row.number}`, date: move.date, startTime: move.startTime, endTime: move.endTime, participants: Math.min(summary?.students?.length || 0, offer.room.capacity) }}
          onDone={(msg) => { setOffer(null); setMove(null); setNotice(msg); }}
        />
      )}
    </>
  );
}
