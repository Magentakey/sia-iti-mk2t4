import { useEffect, useState } from 'react';
import { useParams } from 'react-router-dom';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { Alert, Badge, Button, Card, EmptyState, Input, Modal, PageHeader, Select, Skeleton } from '../components/ui';
import { firstErrors } from './gradeShared';
import AttendanceQrPanel from '../components/AttendanceQrPanel';
import { countStatuses } from './attendanceCount';
import { ATT_STATUS, ATT_TONE, fmtDay, MEETING_STATE } from './attendanceShared';

/**
 * Presensi satu pertemuan. Dosen pengampu mengisi, menutup, dan membuka lagi selama jam kuliah belum lewat;
 * sesudah itu terkunci dan hanya Staf Akademik yang mengoreksi dengan alasan. Kunci diputuskan server (jam server).
 */
export default function AttendanceMeetingPage() {
  const { meetingId } = useParams();
  const { user } = useAuth();
  const [data, setData] = useState(null);
  const [edits, setEdits] = useState({});
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [busy, setBusy] = useState(false);
  const [correcting, setCorrecting] = useState(null); // { student, status, reason, error }
  const [showQr, setShowQr] = useState(false);

  function apply(d) { setData(d); setEdits({}); }

  useEffect(() => {
    api(`/class-meetings/${meetingId}`).then((res) => apply(res.data)).catch((err) => setError(err.message));
  }, [meetingId]);

  async function run(call, okMessage) {
    setBusy(true); setError(''); setNotice('');
    try {
      const res = await call();
      apply(res.data);
      setNotice(okMessage);
      return true;
    } catch (err) {
      setError(Object.values(firstErrors(err))[0] || err.message);
      api(`/class-meetings/${meetingId}`).then((r) => apply(r.data)).catch(() => {});
      return false;
    } finally { setBusy(false); }
  }

  // Hasil scan masuk ke status tersimpan; pilihan dosen yang belum disimpan (edits) tidak disentuh.
  function mergeRecords(rec) {
    setData((d) => (d ? { ...d, students: d.students.map((s) => (rec[s.studentId] && rec[s.studentId] !== s.status ? { ...s, status: rec[s.studentId] } : s)) } : d));
  }

  const base = `/class-meetings/${meetingId}`;
  const save = () => run(() => api(`${base}/attendance`, { method: 'PUT', body: { entries: Object.entries(edits).map(([studentId, status]) => ({ studentId, status })) } }), 'Presensi disimpan.');
  const markAll = (status) => setEdits(Object.fromEntries(data.students.map((s) => [s.studentId, status])));

  async function submitCorrection(e) {
    e.preventDefault();
    const ok = await run(() => api(`${base}/attendance/correction`, { method: 'POST', body: { studentId: correcting.student.studentId, status: correcting.status, reason: correcting.reason.trim() } }), 'Koreksi disimpan.');
    if (ok) setCorrecting(null);
    else setCorrecting((c) => ({ ...c, error: 'Koreksi ditolak. Periksa status dan alasan.' }));
  }

  if (!data) {
    return (
      <>
        <PageHeader title="Presensi pertemuan" />
        {error ? <Alert>{error}</Alert> : <Card><div className="stack"><Skeleton width="40%" /><Skeleton width="80%" /><Skeleton width="65%" /></div></Card>}
      </>
    );
  }
  const dirty = Object.keys(edits).length > 0;
  const counts = countStatuses(data.students, edits);
  const [stateLabel, stateTone] = MEETING_STATE[data.state];

  return (
    <>
      <PageHeader
        title={`Pertemuan ${data.number} · ${data.courseCode} kelas ${data.className}`}
        subtitle={`${fmtDay(data.date)} · ${data.startTime}-${data.endTime}`}
        actions={<Badge tone={stateTone}>{stateLabel}</Badge>}
        breadcrumb={[{ label: 'Beranda', to: '/' }, { label: 'Presensi', to: user.role === 'dosen' ? '/presensi' : '/akademik/presensi' }, { label: `${data.courseCode} kelas ${data.className}`, to: `/presensi/kelas/${data.classId}` }, { label: `Pertemuan ${data.number}` }]}
      />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      {data.state === 'terkunci' && <Alert tone="info">Jam kuliah sudah lewat, presensi terkunci. Perubahan hanya lewat koreksi Staf Akademik dan tercatat di audit.</Alert>}
      {data.state === 'terlewat' && <Alert tone="warning">Jam kuliah lewat tanpa presensi, jadi tidak dihitung di rekap. Ganti jadwalnya dari halaman kelas bila perlu.</Alert>}
      {data.state === 'dibatalkan' && <Alert tone="warning">Pertemuan dibatalkan. Ganti jadwalnya untuk mengaktifkan lagi.</Alert>}
      {data.movedFrom && <Alert tone="info">Dipindah dari {fmtDay(data.movedFrom.date)} pukul {data.movedFrom.startTime}.</Alert>}
      {data.state === 'ditutup' && <Alert tone="info">Pertemuan ditutup. Buka lagi selama jam kuliah belum lewat bila perlu mengubah presensi.</Alert>}

      <Card title="Daftar hadir">
      {data.students.length === 0 ? <EmptyState title="Belum ada peserta">Peserta muncul setelah KRS disetujui.</EmptyState> : (
      <>
      <div className="row-actions" aria-live="polite">
        {ATT_STATUS.map((o) => <Badge key={o.value} tone={ATT_TONE[o.value]}>{o.label} {counts[o.value] || 0}</Badge>)}
        {counts.kosong > 0 && <Badge tone="neutral">Belum diisi {counts.kosong}</Badge>}
      </div>
      <div className="table-card mt-8">
        <table className="table t-table">
          <thead><tr><th className="t-table-m">NRP</th><th className="t-table-m">Mahasiswa</th><th className="t-table-m">Status</th>{data.canCorrect && <th className="t-table-m" />}</tr></thead>
          <tbody>
            {data.students.map((s) => (
              <tr key={s.studentId}>
                <td className="t-mono13">{s.studentIdentity || '-'}</td>
                <td>{s.studentName}{s.corrected && <div className="t-caption muted">Dikoreksi: {s.correctionReason}</div>}</td>
                <td>
                  {data.canEdit ? (
                    <select className="input" aria-label={`Status ${s.studentName}`} value={edits[s.studentId] ?? s.status ?? ''} onChange={(e) => setEdits({ ...edits, [s.studentId]: e.target.value })}>
                      <option value="">Belum diisi</option>
                      {ATT_STATUS.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                    </select>
                  ) : (s.status ? <Badge tone={ATT_TONE[s.status]}>{ATT_STATUS.find((o) => o.value === s.status).label}</Badge> : <span className="muted">Alpa (tanpa catatan)</span>)}
                </td>
                {data.canCorrect && <td><Button variant="secondary" type="button" onClick={() => setCorrecting({ student: s, status: s.status || 'alpa', reason: '', error: '' })}>Koreksi</Button></td>}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      </>
      )}

      {(data.canEdit || data.canReopen) && (
        <div className="row-actions mt-16">
          {data.canEdit && (
            <>
              <Button variant="secondary" type="button" disabled={busy} onClick={() => markAll('hadir')}>Semua hadir</Button>
              <Button variant="secondary" type="button" onClick={() => setShowQr((v) => !v)}>{showQr ? 'Sembunyikan QR' : 'Tampilkan QR'}</Button>
              <Button type="button" disabled={busy || !dirty} onClick={save}>Simpan presensi</Button>
              <Button variant="secondary" type="button" disabled={busy || dirty} onClick={() => run(() => api(`${base}/close`, { method: 'POST' }), 'Pertemuan ditutup. Mahasiswa tanpa catatan dicatat alpa.')}>Tutup pertemuan</Button>
            </>
          )}
          {data.canReopen && <Button type="button" disabled={busy} onClick={() => run(() => api(`${base}/reopen`, { method: 'POST' }), 'Pertemuan dibuka lagi.')}>Buka lagi</Button>}
        </div>
      )}
      {data.canEdit && showQr && <AttendanceQrPanel meetingId={meetingId} onRecords={mergeRecords} />}
      {data.canEdit && dirty && <p className="t-caption muted mt-8">Simpan perubahan sebelum menutup pertemuan.</p>}
      </Card>

      {correcting && (
        <Modal
          title={`Koreksi presensi ${correcting.student.studentName}`} onClose={() => setCorrecting(null)}
          footer={(
            <>
              <Button variant="secondary" type="button" onClick={() => setCorrecting(null)}>Batal</Button>
              <Button type="submit" form="att-correction" disabled={busy}>Simpan koreksi</Button>
            </>
          )}
        >
          <form id="att-correction" className="form-grid" onSubmit={submitCorrection} noValidate>
            {correcting.error && <Alert>{correcting.error}</Alert>}
            <Select label="Status baru" value={correcting.status} onChange={(e) => setCorrecting({ ...correcting, status: e.target.value })} options={ATT_STATUS} />
            <Input label="Alasan (min. 5 karakter)" value={correcting.reason} maxLength={500} onChange={(e) => setCorrecting({ ...correcting, reason: e.target.value })} />
          </form>
        </Modal>
      )}
    </>
  );
}
