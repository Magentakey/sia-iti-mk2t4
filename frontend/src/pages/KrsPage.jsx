import { useCallback, useEffect, useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { api } from '../api';
import { Alert, Badge, Button, DataTable, PageHeader } from '../components/ui';
import { fmtDate, KRS_STATUS } from './krsShared';
import { scheduleText } from './scheduleShared';

/**
 * KRS saya: isi KRS yang sudah disimpan, status, dan aksi (perbarui, ajukan, tarik, batalkan).
 * Memilih kelas ada di halaman Pilih mata kuliah (/krs/pilih). Kontrak: /krs/mine.
 */
export default function KrsPage() {
  const navigate = useNavigate();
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

  const onCancel = () => {
    const reason = window.prompt('Batalkan KRS yang sudah disetujui? Tulis alasan pembatalan (min. 5 karakter). KRS kembali menjadi draf dan kursi dilepas.');
    if (reason) run('/krs/mine/cancel', { reason }, 'KRS dibatalkan. KRS kembali menjadi draf.');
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
        title="KRS saya"
        subtitle={state?.period ? `Periode ${state.period.label}` : 'Belum ada periode aktif.'}
        actions={status && <Badge tone={KRS_STATUS[status][1]}>{KRS_STATUS[status][0]}</Badge>}
      />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}

      {!loading && state && !state.period && <Alert tone="warning">Belum ada periode akademik aktif. KRS belum bisa diisi.</Alert>}
      {!loading && state?.period && !state.krsOpen && (
        <Alert tone="warning">
          Pengisian KRS sedang ditutup.
          {state.period.krsOpenAt && ` Jadwal: ${fmtDate(state.period.krsOpenAt)} sampai ${fmtDate(state.period.krsCloseAt)}.`}
        </Alert>
      )}
      {!loading && state && !state.hasAdvisor && (
        <Alert tone="warning">Anda belum memiliki Dosen PA. KRS baru bisa diajukan setelah Staf Akademik atau Staf Prodi menetapkannya.</Alert>
      )}
      {state?.billingBlocked && (
        <Alert tone="warning">Tagihan periode ini belum lunas, jadi KRS belum bisa diajukan. Lihat menu Tagihan saya, atau hubungi Staf Keuangan untuk dispensasi.</Alert>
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

      <p className="t-body-m" style={{ margin: 'var(--space-16) 0' }}>Total SKS: {krs?.totalCredits ?? 0} dari batas {limit}</p>

      <DataTable
        columns={columns} rows={classes} loading={loading}
        empty={canEdit ? 'Belum ada kelas tersimpan. Pilih mata kuliah untuk mengisi KRS.' : 'KRS belum berisi kelas.'}
      />

      <div className="toolbar toolbar-wide" style={{ marginTop: 'var(--space-16)' }}>
        {canEdit && (
          <>
            <Button variant="secondary" onClick={() => navigate('/krs/pilih')} disabled={busy}>{classes.length ? 'Perbarui' : 'Pilih mata kuliah'}</Button>
            {classes.length > 0 && (
              <Button onClick={() => run('/krs/mine/submit', undefined, 'KRS diajukan dan menunggu validasi Dosen PA.')} disabled={busy || !state.hasAdvisor || state.billingBlocked}>
                {busy ? 'Memproses...' : 'Ajukan KRS'}
              </Button>
            )}
          </>
        )}
        {status === 'diajukan' && <Button variant="secondary" onClick={() => run('/krs/mine/withdraw', undefined, 'Pengajuan ditarik. KRS kembali menjadi draf.')} disabled={busy}>Tarik pengajuan</Button>}
        {(status === 'disetujui_pa' || status === 'disetujui') && (state?.krsOpen || state?.krsChangeOpen) && (
          <Button variant="secondary" onClick={onCancel} disabled={busy}>Batalkan KRS</Button>
        )}
      </div>
      {classes.length > 0 && <p className="t-body muted" style={{ marginTop: 'var(--space-12)' }}>Jadwal pertemuan lengkap ada di menu <Link to="/jadwal">Jadwal</Link>.</p>}
    </>
  );
}
