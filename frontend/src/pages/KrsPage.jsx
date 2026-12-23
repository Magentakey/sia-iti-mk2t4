import { useCallback, useEffect, useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { api } from '../api';
import { Alert, Badge, Button, Card, DataTable, PageHeader } from '../components/ui';
import { useAuth } from '../auth/AuthContext';
import { fmtDate, KRS_STATUS } from './krsShared';
import { scheduleText } from './scheduleShared';

/**
 * KRS saya: isi KRS yang sudah disimpan, status, dan aksi (perbarui, ajukan). Setelah diajukan tidak bisa dibatalkan sendiri.
 * Memilih kelas ada di halaman Pilih mata kuliah (/krs/pilih). Kontrak: /krs/mine.
 */
export default function KrsPage() {
  const navigate = useNavigate();
  const { user } = useAuth();
  const location = useLocation();
  const [state, setState] = useState(null);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState(location.state?.notice || '');

  const load = useCallback(async () => {
    try {
      setState((await api('/krs/mine')).data);
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => { load(); }, [load]);

  const krs = state?.krs;
  const status = krs?.status || null;
  const classes = krs?.classes || [];
  const canEdit = Boolean(state?.krsOpen) && (!status || status === 'draf' || status === 'ditolak');
  const limit = state?.creditLimit ?? 0;

  async function run(path, body, okMessage) {
    setBusy(true); setError(''); setNotice('');
    try {
      await api(path, { method: 'POST', body });
      setNotice(okMessage);
      await load();
    } catch (err) {
      const details = err.payload?.error?.details || {};
      const first = Object.values(details)[0];
      setError((Array.isArray(first) ? first[0] : first) || err.message);
    } finally {
      setBusy(false);
    }
  }

  const onSubmit = () => {
    if (!window.confirm('Ajukan KRS? Setelah diajukan, KRS tidak bisa dibatalkan sendiri.')) return;
    run('/krs/mine/submit', undefined, 'KRS diajukan dan menunggu validasi Dosen PA.');
  };

  const columns = [
    { key: 'courseCode', header: 'Kode', mono: true },
    { key: 'courseName', header: 'Mata kuliah' },
    { key: 'name', header: 'Kelas' },
    { key: 'credits', header: 'SKS', num: true },
    { key: 'lecturerName', header: 'Dosen', render: (c) => c.lecturerName || '-' },
    { key: 'schedule', header: 'Jadwal', render: (c) => (c.schedule?.length ? scheduleText(c.schedule) : '-') },
  ];

  return (
    <>
      <PageHeader
        title="Kartu Rencana Studi"
        subtitle={state?.period ? `Periode ${state.period.label}` : 'Belum ada periode aktif.'}
        actions={(
          <div className="header-actions">
            {status && <Badge tone={KRS_STATUS[status][1]}>{KRS_STATUS[status][0]}</Badge>}
            <Link to="/jadwal" className="btn btn-secondary">Lihat jadwal</Link>
          </div>
        )}
      />
      <Card title="Identitas">
        <dl className="kv-grid">
          <div><dt className="t-caption muted">NIM</dt><dd className="t-mono13">{user.identityNumber || '-'}</dd></div>
          <div><dt className="t-caption muted">Nama</dt><dd className="t-body-m">{user.name}</dd></div>
          <div><dt className="t-caption muted">Program studi</dt><dd className="t-body-m">{user.studyProgram?.name || '-'}</dd></div>
          <div><dt className="t-caption muted">Angkatan</dt><dd className="t-body-m">{user.entryYear || '-'}</dd></div>
          <div><dt className="t-caption muted">Dosen PA</dt><dd className="t-body-m">{krs?.advisorName || user.advisorName || '-'}</dd></div>
          <div>
            <dt className="t-caption muted">Masa KRS</dt>
            <dd className="t-body-m">
              {loading ? <span className="skeleton" /> : (
                <>
                  <Badge tone={state?.krsOpen ? 'success' : 'neutral'}>{state?.krsOpen ? 'Dibuka' : 'Ditutup'}</Badge>
                  {state?.period?.krsOpenAt && <span className="t-body muted"> {fmtDate(state.period.krsOpenAt)} sampai {fmtDate(state.period.krsCloseAt)}</span>}
                </>
              )}
            </dd>
          </div>
        </dl>
      </Card>
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}

      {!loading && state && !state.period && <Alert tone="warning">Belum ada periode akademik aktif. KRS belum bisa diisi.</Alert>}
      {!loading && state?.period && !state.krsOpen && (
        <Alert tone="warning">
          Pengisian KRS sedang ditutup.
        </Alert>
      )}
      {!loading && state && !state.hasAdvisor && (
        <Alert tone="warning">Anda belum memiliki Dosen PA. KRS baru bisa diajukan setelah Staf Akademik atau Staf Prodi menetapkannya.</Alert>
      )}
      {state?.billingBlocked && (
        <Alert tone="warning">Tagihan periode ini belum lunas, jadi KRS belum bisa diajukan. Lihat menu Tagihan saya, atau hubungi Staf Keuangan untuk dispensasi.</Alert>
      )}
      {['diajukan', 'disetujui_pa', 'disetujui'].includes(status) && (
        <p className="t-body muted">
          KRS yang sudah diajukan tidak bisa dibatalkan sendiri. Bila berhalangan, ajukan cuti di menu <Link to="/status-semester">Status semester</Link> atau kirim surat ke Staf Akademik.
        </p>
      )}
      {status === 'diajukan' && <Alert tone="info">KRS Anda menunggu validasi Dosen PA.</Alert>}
      {status === 'disetujui_pa' && <Alert tone="info">Dosen PA sudah menyetujui. KRS menunggu validasi Staf Prodi.</Alert>}
      {status === 'ditolak' && krs && (
        <Alert tone="danger">
          KRS ditolak{krs.head?.note ? ` oleh Staf Prodi: ${krs.head.note}` : ''}{!krs.head?.note && krs.pa?.note ? ` oleh Dosen PA: ${krs.pa.note}` : ''}.
          Perbarui pilihan kelas lalu ajukan kembali.
        </Alert>
      )}
      {(status === 'disetujui_pa' || status === 'disetujui') && krs?.pa?.decidedByName && (
        <p className="t-body muted">
          Disetujui Dosen PA {krs.pa.decidedByName} pada {fmtDate(krs.pa.decidedAt)}{krs.pa.note ? `: ${krs.pa.note}` : ''}.
        </p>
      )}
      {status === 'disetujui' && krs?.head?.decidedByName && (
        <p className="t-body muted">Disetujui Staf Prodi {krs.head.decidedByName} pada {fmtDate(krs.head.decidedAt)}.</p>
      )}

      <Card title={state?.period ? `KRS ${state.period.label}` : 'KRS'} subtitle={`${classes.length} mata kuliah · ${krs?.totalCredits ?? 0} SKS`}>
        <DataTable
          columns={columns} rows={classes} loading={loading}
          empty={canEdit ? 'Belum ada kelas tersimpan. Pilih mata kuliah untuk mengisi KRS.' : 'KRS belum berisi kelas.'}
        />
        <div className="card-foot t-caption">
          <span className="muted">Batas SKS periode ini {limit}.</span>
          <span className="t-body-m">Total {krs?.totalCredits ?? 0} SKS</span>
        </div>
      </Card>

      <div className="row-actions page-status">
        {canEdit && (
          <>
            <Button variant="secondary" onClick={() => navigate('/krs/pilih')} disabled={busy}>{classes.length ? 'Perbarui' : 'Pilih mata kuliah'}</Button>
            {classes.length > 0 && (
              <Button onClick={onSubmit} disabled={busy || !state.hasAdvisor || state.billingBlocked}>
                {busy ? 'Memproses...' : 'Ajukan KRS'}
              </Button>
            )}
          </>
        )}
      </div>
      {classes.length > 0 && <p className="t-body muted">Jadwal pertemuan lengkap ada di menu <Link to="/jadwal">Jadwal</Link>.</p>}
    </>
  );
}
