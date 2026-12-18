import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { Alert, Badge, Button, DataTable, PageHeader, Select } from '../components/ui';
import FullScheduleModal from './ExamFullScheduleModal';
import { fmtDay, PrintButton } from './recordsShared';

/** Halaman ujian UTS/UAS: jadwal (tanggal, jam, ruang, pengawas) dan kartu ujian (cetak lewat browser). Kelas dengan presensi di bawah batas diblokir kecuali diizinkan dosen atau prodi. Kontrak: GET /exam-card/mine?kind=. */
export function ExamCardPage() {
  const [params, setParams] = useSearchParams();
  const kind = params.get('kind') === 'uas' ? 'uas' : 'uts';
  const [d, setD] = useState(null);
  const [error, setError] = useState('');
  const [showFull, setShowFull] = useState(false);
  useEffect(() => { setD(null); api(`/exam-card/mine?kind=${kind}`).then((r) => setD(r.data)).catch((e) => setError(e.message)); }, [kind]);
  const [today] = useState(() => new Date().toISOString().slice(0, 10));
  const ok = d?.classes?.filter((c) => c.eligible) || [];
  return (
    <>
      <PageHeader title="Ujian UTS/UAS" subtitle="Jadwal, ruang, pengawas, dan kartu ujian. Cetak atau simpan sebagai PDF lewat dialog cetak browser." actions={d?.printable && <PrintButton />} />
      <div className="toolbar no-print"><Select label="Jenis ujian" value={kind} onChange={(e) => setParams({ kind: e.target.value })} options={[{ value: 'uts', label: 'UTS' }, { value: 'uas', label: 'UAS' }]} /><Button variant="secondary" onClick={() => setShowFull(true)}>Jadwal lengkap {kind.toUpperCase()}</Button></div>
      {showFull && <FullScheduleModal kind={kind} onClose={() => setShowFull(false)} />}
      {error && <Alert>{error}</Alert>}
      {d && !d.period && <Alert tone="warning">Belum ada periode aktif.</Alert>}
      {d?.blockedByBilling && <Alert tone="warning">Tagihan periode ini belum lunas, kartu ujian belum bisa dicetak. Hubungi Staf Keuangan.</Alert>}
      {d?.period && d.classes.length > 0 && d.scheduledCount < d.classes.length && <Alert tone="warning">{d.scheduledCount} dari {d.classes.length} kelas sudah dijadwalkan. Kelas lain menunggu Staf Akademik atau Staf Prodi; Anda akan diberi notifikasi.</Alert>}
      {d?.period && !d.blockedByBilling && !d.printable && <Alert tone="warning">Belum ada kelas yang memenuhi syarat presensi (minimal {d.minPercent}%). Hubungi dosen pengampu atau prodi untuk meminta izin mengikuti ujian.</Alert>}
      {d?.period && (
        <div className="sheet">
          <h1 className="t-h20">KARTU {kind.toUpperCase()}</h1>
          <p style={{ textAlign: 'center', margin: 0 }}>Periode {d.period.label}</p>
          <p className="ident">Nama: {d.student.name}<br />NIM: {d.student.identity || '-'}<br />Nomor kartu: {d.cardNumber}</p>
          <table>
            <thead><tr><th>No</th><th>Kode</th><th>Mata kuliah</th><th>Kelas</th><th>Dosen</th><th>SKS</th><th>Tanggal</th><th>Jam</th><th>Ruang</th><th>Pengawas</th><th>Presensi</th><th>Keterangan</th></tr></thead>
            <tbody>{d.classes.map((c, i) => (
              <tr key={c.classId}><td>{i + 1}</td><td>{c.courseCode}</td><td>{c.courseName}</td><td>{c.className}</td><td>{c.lecturerName || '-'}</td><td>{c.credits}</td>
                <td>{c.session ? fmtDay(c.session.date) : 'Belum dijadwalkan'}</td><td>{c.session ? `${c.session.startTime}-${c.session.endTime}` : '-'}</td><td>{c.session?.roomCode || '-'}</td><td>{c.session?.proctorName || '-'}</td>
                <td>{c.attendancePercent === null ? '-' : `${c.attendancePercent}%`}</td><td>{c.exempt ? 'Boleh mengikuti (izin khusus)' : c.eligible ? 'Boleh mengikuti' : `Diblokir: presensi di bawah ${d.minPercent}%`}</td></tr>
            ))}</tbody>
          </table>
          <p className="t-caption">Dicetak {fmtDay(today)}. {ok.length} dari {d.classes.length} kelas dapat diikuti.</p>
        </div>
      )}
    </>
  );
}

const KRS_STATUS = {
  draf: ['Draf', 'neutral'], diajukan: ['Menunggu Dosen PA', 'warning'], disetujui_pa: ['Menunggu Staf Prodi', 'warning'],
  disetujui: ['Disetujui', 'success'], ditolak: ['Ditolak', 'danger'],
};

/** Riwayat KRS per semester dan catatan perubahan periode aktif. Kontrak: GET /krs/mine/semesters, /krs/mine/history. */
export function KrsHistoryPage() {
  const { user } = useAuth();
  const [semesters, setSemesters] = useState(null);
  const [rows, setRows] = useState([]);
  const [error, setError] = useState('');
  useEffect(() => {
    if (user.role !== 'mahasiswa') return;
    api('/krs/mine/semesters').then((r) => setSemesters(r.data)).catch((e) => setError(e.message));
    api('/krs/mine/history').then((r) => setRows(r.data)).catch((e) => setError(e.message));
  }, [user.role]);
  return (
    <>
      <PageHeader title="Riwayat KRS" subtitle="Mata kuliah yang Anda ambil tiap semester." />
      {error && <Alert>{error}</Alert>}
      {!semesters && !error && <p className="muted">Memuat...</p>}
      {semesters?.length === 0 && <p className="muted">Belum ada KRS.</p>}
      {semesters?.map((s) => (
        <section key={s.krsId} style={{ marginBottom: 'var(--space-16)' }}>
          <h2 className="t-h20">{s.periodLabel} <Badge tone={KRS_STATUS[s.status]?.[1]}>{KRS_STATUS[s.status]?.[0] || s.status}</Badge></h2>
          <p className="t-caption muted">{s.classes.length} mata kuliah, {s.totalCredits} SKS</p>
          <DataTable columns={[{ key: 'courseCode', header: 'Kode', mono: true }, { key: 'courseName', header: 'Mata kuliah' }, { key: 'className', header: 'Kelas' }, { key: 'credits', header: 'SKS', num: true }, { key: 'lecturerName', header: 'Dosen' }]}
            rows={s.classes.map((c) => ({ ...c, id: c.classId }))} empty="Belum ada mata kuliah." />
        </section>
      ))}
      <h2 className="t-h20">Catatan perubahan periode aktif</h2>
      {rows.length === 0 && <p className="muted">Belum ada catatan perubahan.</p>}
      <ol>{rows.map((r, i) => <li key={r.id || i}><strong>{r.label}</strong> · {new Date(r.at).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' })}{r.actorName ? ` · ${r.actorName}` : ''}{r.fromStatus || r.toStatus ? ` · ${r.fromStatus || '-'} → ${r.toStatus || '-'}` : ''}{r.classCount !== null && r.classCount !== undefined ? ` · ${r.classCount} kelas` : ''}{r.reason ? ` · ${r.reason}` : ''}</li>)}</ol>
    </>
  );
}
