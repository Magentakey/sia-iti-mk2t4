import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { Alert, Badge, PageHeader } from '../components/ui';
import { ROLE_LABEL } from '../layout/nav';
import { fmtDate, GENERIC_STATUS } from './recordsShared';

const BILLING = { lunas: ['Lunas', 'success'], sebagian: ['Sebagian', 'warning'], belum_bayar: ['Belum bayar', 'danger'] };
const rupiah = (n) => `Rp ${Number(n || 0).toLocaleString('id-ID')}`;

/** Beranda per role. Kontrak: GET /dashboard (semua angka dihitung server). */
export default function Home() {
  const { user } = useAuth();
  const [data, setData] = useState(null);
  const [error, setError] = useState('');

  useEffect(() => { api('/dashboard').then((r) => setData(r.data)).catch((e) => setError(e.message)); }, []);

  const s = data?.student;
  return (
    <>
      <PageHeader title={`Halo, ${user.name}`} subtitle={`${ROLE_LABEL[user.role] || user.role}${data?.period ? ` · Periode ${data.period.label}` : ''}`} />
      {error && <Alert>{error}</Alert>}
      {s?.onLeave && <Alert tone="warning">Anda sedang cuti pada periode ini. KRS tidak bisa disusun.</Alert>}
      {s?.pendingEvaluations?.length > 0 && (
        <Alert tone="warning">Ada {s.pendingEvaluations.length} kuesioner EDOM yang belum diisi, nilai kelas terkait tertahan. <Link to="/evaluasi">Isi sekarang</Link></Alert>
      )}
      {data?.tasks?.length > 0 && (
        <div className="panel">
          <h2 className="t-h20">Perlu tindakan</h2>
          <ul>{data.tasks.map((t) => <li key={t.url + t.label}><Link to={t.url}>{t.label}</Link> <Badge tone="warning">{t.count}</Badge></li>)}</ul>
        </div>
      )}
      {s && (
        <div className="panel-grid">
          <div className="panel"><div className="t-caption muted">KRS</div><div className="stat">{s.krsStatus ? (GENERIC_STATUS[s.krsStatus]?.[0] || s.krsStatus) : 'Belum ada'}</div><Link to="/krs">Buka KRS</Link></div>
          <div className="panel"><div className="t-caption muted">IPK{s.pendingEvaluations?.length ? ' (sementara)' : ''}</div><div className="stat">{s.gpa ?? '-'}</div><div className="t-caption muted">{s.passedCredits} SKS lulus</div></div>
          <div className="panel"><div className="t-caption muted">Tagihan periode ini</div>
            {s.billing ? <><div className="stat"><Badge tone={BILLING[s.billing.state]?.[1]}>{BILLING[s.billing.state]?.[0]}</Badge></div><div className="t-caption muted">Sisa {rupiah(s.billing.remaining)}</div></> : <div className="stat">-</div>}
            <Link to="/tagihan">Lihat tagihan</Link></div>
          <div className="panel"><div className="t-caption muted">Pesan Dosen PA belum dibaca</div><div className="stat">{s.unreadAdvisory}</div><Link to="/konsultasi">Konsultasi</Link></div>
        </div>
      )}
      {s?.attendanceWarnings?.length > 0 && (
        <Alert tone="warning">Presensi di bawah batas: {s.attendanceWarnings.map((w) => `${w.courseName} (${w.percent}%)`).join(', ')}.</Alert>
      )}
      {data?.today?.length > 0 && (
        <div className="panel"><h2 className="t-h20">Hari ini</h2>
          <ul>{data.today.map((t, i) => <li key={t.id || i}>{t.title || t.courseName || t.name} {t.startsAt ? `· ${fmtDate(t.startsAt)}` : ''}</li>)}</ul></div>
      )}
      <div className="panel">
        <h2 className="t-h20">Pengumuman</h2>
        {data?.announcements?.length ? data.announcements.map((a) => (
          <div key={a.id} style={{ marginBottom: 'var(--space-12)' }}>
            <div className="t-body-m">{a.title}</div>
            <div className="t-caption muted">{a.authorName} · {fmtDate(a.createdAt)}</div>
            <div className="t-body" style={{ whiteSpace: 'pre-wrap' }}>{a.body.length > 200 ? `${a.body.slice(0, 200)}…` : a.body}</div>
          </div>
        )) : <p className="muted">Belum ada pengumuman.</p>}
        <Link to="/pengumuman">Semua pengumuman</Link>
      </div>
    </>
  );
}
