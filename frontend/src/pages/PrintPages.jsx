import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { Alert, PageHeader, Select } from '../components/ui';
import { fmtDay, PrintButton } from './recordsShared';

/** Kartu ujian UTS/UAS (cetak lewat browser). Kelas dengan presensi di bawah batas tidak dicetak. Kontrak: GET /exam-card/mine?kind=. */
export function ExamCardPage() {
  const [params, setParams] = useSearchParams();
  const kind = params.get('kind') === 'uas' ? 'uas' : 'uts';
  const [d, setD] = useState(null);
  const [error, setError] = useState('');
  useEffect(() => { setD(null); api(`/exam-card/mine?kind=${kind}`).then((r) => setD(r.data)).catch((e) => setError(e.message)); }, [kind]);
  const [today] = useState(() => new Date().toISOString().slice(0, 10));
  const ok = d?.classes?.filter((c) => c.eligible) || [];
  return (
    <>
      <PageHeader title="Kartu ujian" subtitle="Cetak atau simpan sebagai PDF lewat dialog cetak browser." actions={d?.printable && <PrintButton />} />
      <div className="toolbar no-print"><Select label="Jenis ujian" value={kind} onChange={(e) => setParams({ kind: e.target.value })} options={[{ value: 'uts', label: 'UTS' }, { value: 'uas', label: 'UAS' }]} /></div>
      {error && <Alert>{error}</Alert>}
      {d && !d.period && <Alert tone="warning">Belum ada periode aktif.</Alert>}
      {d?.blockedByBilling && <Alert tone="warning">Tagihan periode ini belum lunas, kartu ujian belum bisa dicetak. Hubungi Staf Keuangan.</Alert>}
      {d?.period && !d.blockedByBilling && !d.printable && <Alert tone="warning">Belum ada kelas yang memenuhi syarat presensi (minimal {d.minPercent}%).</Alert>}
      {d?.period && (
        <div className="sheet">
          <h1 className="t-h20">KARTU {kind.toUpperCase()}</h1>
          <p style={{ textAlign: 'center', margin: 0 }}>Periode {d.period.label}</p>
          <p className="ident">Nama: {d.student.name}<br />NIM: {d.student.identity || '-'}<br />Nomor kartu: {d.cardNumber}</p>
          <table>
            <thead><tr><th>No</th><th>Kode</th><th>Mata kuliah</th><th>Kelas</th><th>SKS</th><th>Presensi</th><th>Keterangan</th></tr></thead>
            <tbody>{d.classes.map((c, i) => (
              <tr key={c.classId}><td>{i + 1}</td><td>{c.courseCode}</td><td>{c.courseName}</td><td>{c.className}</td><td>{c.credits}</td>
                <td>{c.attendancePercent === null ? '-' : `${c.attendancePercent}%`}</td><td>{c.eligible ? 'Boleh mengikuti' : `Tidak memenuhi presensi ${d.minPercent}%`}</td></tr>
            ))}</tbody>
          </table>
          <p className="t-caption">Dicetak {fmtDay(today)}. {ok.length} dari {d.classes.length} kelas dapat diikuti.</p>
        </div>
      )}
    </>
  );
}

/** Riwayat perubahan KRS. Kontrak: GET /krs/mine/history. */
export function KrsHistoryPage() {
  const { user } = useAuth();
  const [rows, setRows] = useState([]);
  const [error, setError] = useState('');
  useEffect(() => { if (user.role === 'mahasiswa') api('/krs/mine/history').then((r) => setRows(r.data)).catch((e) => setError(e.message)); }, [user.role]);
  return (
    <>
      <PageHeader title="Riwayat perubahan KRS" subtitle="Catatan setiap perubahan pada KRS Anda." />
      {error && <Alert>{error}</Alert>}
      {rows.length === 0 && !error && <p className="muted">Belum ada riwayat.</p>}
      <ol>{rows.map((r, i) => <li key={r.id || i}><strong>{r.label}</strong> · {new Date(r.at).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' })}{r.actorName ? ` · ${r.actorName}` : ''}{r.fromStatus || r.toStatus ? ` · ${r.fromStatus || '-'} → ${r.toStatus || '-'}` : ''}{r.classCount !== null && r.classCount !== undefined ? ` · ${r.classCount} kelas` : ''}{r.reason ? ` · ${r.reason}` : ''}</li>)}</ol>
    </>
  );
}
