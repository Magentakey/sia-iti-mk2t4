import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { Alert, Badge, Card, EmptyState, PageHeader, Skeleton, StatTile } from '../components/ui';
import { ROLE_LABEL } from '../layout/nav';
import { fmtDate, GENERIC_STATUS } from './recordsShared';

const BILLING = { lunas: ['Lunas', 'success'], sebagian: ['Sebagian', 'warning'], belum_bayar: ['Belum bayar', 'danger'] };
const rupiah = (n) => `Rp ${Number(n || 0).toLocaleString('id-ID')}`;

/** Beranda per role. Kontrak: GET /dashboard (semua angka dihitung server). Tampilan mengikuti Figma A1. */
export default function Home() {
  const { user } = useAuth();
  const [data, setData] = useState(null);
  const [error, setError] = useState('');

  useEffect(() => { api('/dashboard').then((r) => setData(r.data)).catch((e) => setError(e.message)); }, []);

  const loading = !data && !error;
  const s = data?.student;
  const isLearner = user.role === 'mahasiswa' || user.role === 'dosen';
  const tasks = data?.tasks || [];

  return (
    <>
      <PageHeader title={`Halo, ${user.name}`} subtitle={`${ROLE_LABEL[user.role] || user.role}${data?.period ? ` · Periode ${data.period.label}` : ''}`} />
      {error && <Alert>{error}</Alert>}
      {s?.onLeave && <Alert tone="warning">Anda sedang cuti pada periode ini. KRS tidak bisa disusun.</Alert>}
      {s?.pendingEvaluations?.length > 0 && (
        <Alert tone="warning">Ada {s.pendingEvaluations.length} kuesioner EDOM yang belum diisi, nilai kelas terkait tertahan. <Link to="/evaluasi">Isi sekarang</Link></Alert>
      )}
      {s?.attendanceWarnings?.length > 0 && (
        <Alert tone="warning">Presensi di bawah batas: {s.attendanceWarnings.map((w) => `${w.courseName} (${w.percent}%)`).join(', ')}.</Alert>
      )}

      {user.role === 'mahasiswa' && (
        <div className="stat-grid">
          <StatTile loading={loading} text label="KRS" value={s ? (s.krsStatus ? (GENERIC_STATUS[s.krsStatus]?.[0] || s.krsStatus) : 'Belum ada') : ''}
            hint={<Link to="/krs">Buka KRS</Link>} />
          <StatTile loading={loading} label={`IPK${s?.pendingEvaluations?.length ? ' (sementara)' : ''}`} value={s?.gpa ?? '-'}
            hint={s ? `${s.passedCredits} SKS lulus` : ''} />
          <StatTile loading={loading} text label="Tagihan periode ini"
            value={s?.billing ? <Badge tone={BILLING[s.billing.state]?.[1]}>{BILLING[s.billing.state]?.[0]}</Badge> : '-'}
            hint={<>{s?.billing ? `Sisa ${rupiah(s.billing.remaining)} · ` : ''}<Link to="/tagihan">Lihat tagihan</Link></>} />
          <StatTile loading={loading} label="Pesan Dosen PA belum dibaca" value={s?.unreadAdvisory ?? 0}
            hint={<Link to="/konsultasi">Konsultasi</Link>} />
        </div>
      )}

      <div className={`home-grid ${isLearner ? '' : 'is-single'}`}>
        <div>
          {loading && (
            <Card title="Perlu tindakan">
              <Skeleton width="70%" /><br /><br /><Skeleton width="50%" />
            </Card>
          )}
          {!loading && (tasks.length > 0 || user.role !== 'mahasiswa') && (
            <Card title="Perlu tindakan" subtitle="Jumlah per halaman; buka halamannya untuk bertindak">
              {tasks.length > 0 ? (
                <ul className="queue">
                  {tasks.map((t) => (
                    <li key={t.url + t.label} className="queue-row">
                      <span className="t-body-s">{t.label}</span>
                      <span className="queue-end">
                        <span className="t-num14">{t.count}</span>
                        <Link to={t.url} className="link-btn">Buka</Link>
                      </span>
                    </li>
                  ))}
                </ul>
              ) : <EmptyState title="Tidak ada yang menunggu tindakan Anda" />}
            </Card>
          )}
          <Card title="Pengumuman" actions={<Link to="/pengumuman" className="link-btn">Semua pengumuman</Link>}>
            {loading && <Skeleton width="60%" />}
            {!loading && (data?.announcements?.length ? data.announcements.map((a) => (
              <div key={a.id} className="announce">
                <div className="t-body-m">{a.title}</div>
                <div className="t-caption muted">{a.authorName} · {fmtDate(a.createdAt)}</div>
                <div className="t-body announce-body">{a.body.length > 200 ? `${a.body.slice(0, 200)}…` : a.body}</div>
              </div>
            )) : <EmptyState title="Belum ada pengumuman" />)}
          </Card>
        </div>

        {isLearner && (
          <Card title="Hari ini">
            {loading && <Skeleton width="60%" />}
            {!loading && (data?.today?.length > 0 ? (
              <ul className="queue">
                {data.today.map((t, i) => (
                  <li key={t.id || i} className="queue-row">
                    <span className="t-body-s">{t.title || t.courseName || t.name}</span>
                    {t.startsAt && <span className="t-caption muted">{fmtDate(t.startsAt)}</span>}
                  </li>
                ))}
              </ul>
            ) : <EmptyState title="Tidak ada jadwal hari ini" />)}
          </Card>
        )}
      </div>
    </>
  );
}
