import { useCallback, useEffect, useMemo, useState } from 'react';
import { api } from '../api';
import { Alert, Badge, Button, DataTable, PageHeader } from '../components/ui';
import { fmtDate, KRS_STATUS } from './krsShared';
import { scheduleText } from './scheduleShared';

/** KRS Mahasiswa: pilih kelas, ajukan, tarik. Kontrak: docs/openapi.yaml (/krs/mine). Aturan dihitung ulang di server. */
export default function KrsPage() {
  const [state, setState] = useState(null); // respons /krs/mine
  const [classes, setClasses] = useState([]);
  const [selected, setSelected] = useState([]); // id kelas terpilih (draf lokal)
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [fieldErrors, setFieldErrors] = useState({});
  const [notice, setNotice] = useState('');

  const load = useCallback(async () => {
    try {
      const res = await api('/krs/mine');
      setState(res.data);
      setSelected((res.data.krs?.classes || []).map((c) => c.id));
      if (res.data.period) {
        const list = await api(`/class-offerings?periodId=${res.data.period.id}&perPage=100`);
        setClasses(list.data);
      } else {
        setClasses([]);
      }
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => { load(); }, [load]);

  const krs = state?.krs;
  const status = krs?.status || null;
  const editable = Boolean(state?.krsOpen) && (!status || status === 'draf' || status === 'ditolak');
  const limit = state?.creditLimit ?? 0;

  const byId = useMemo(() => Object.fromEntries(classes.map((c) => [c.id, c])), [classes]);
  const total = selected.reduce((sum, id) => sum + (byId[id]?.courseCredits || 0), 0);
  const overLimit = total > limit;
  const chosenCourses = new Set(selected.map((id) => byId[id]?.courseId));

  function toggle(c) {
    setNotice('');
    setSelected((cur) => (cur.includes(c.id) ? cur.filter((x) => x !== c.id) : [...cur, c.id]));
  }

  // Mengembalikan true bila tersimpan; kesalahan validasi ditampilkan per baris kelas.
  async function save() {
    setError('');
    setFieldErrors({});
    try {
      const res = await api('/krs/mine/classes', { method: 'PUT', body: { classIds: selected } });
      setState((s) => ({ ...s, krs: res.data }));
      return true;
    } catch (err) {
      showError(err);
      return false;
    }
  }

  function showError(err) {
    const details = err.payload?.error?.details || {};
    const perClass = {};
    Object.entries(details).forEach(([k, v]) => {
      const m = k.match(/^classIds\.(\d+)$/);
      if (m && selected[Number(m[1])]) perClass[selected[Number(m[1])]] = v[0];
    });
    setFieldErrors(perClass);
    const general = Object.entries(details).filter(([k]) => !/^classIds\.\d+$/.test(k)).map(([, v]) => v[0]);
    setError(general[0] || (Object.keys(perClass).length ? 'Periksa kelas yang ditandai.' : err.message));
  }

  async function run(fn, okMessage) {
    setBusy(true);
    setNotice('');
    try {
      if (await fn()) {
        setNotice(okMessage);
        await load();
      }
    } finally {
      setBusy(false);
    }
  }

  const onSave = () => run(save, 'Pilihan kelas tersimpan sebagai draf.');

  const onSubmit = () => run(async () => {
    if (!(await save())) return false;
    try {
      await api('/krs/mine/submit', { method: 'POST' });
      return true;
    } catch (err) {
      showError(err);
      return false;
    }
  }, 'KRS diajukan ke Dosen PA.');

  const onWithdraw = () => run(async () => {
    setError('');
    try {
      await api('/krs/mine/withdraw', { method: 'POST' });
      return true;
    } catch (err) {
      showError(err);
      return false;
    }
  }, 'Pengajuan ditarik. KRS kembali menjadi draf.');

  const onCancel = () => {
    const reason = window.prompt('Batalkan KRS yang sudah disetujui? Tulis alasan pembatalan (min. 5 karakter). KRS kembali menjadi draf dan kursi dilepas.');
    if (!reason) return undefined;
    return run(async () => {
      setError('');
      try {
        await api('/krs/mine/cancel', { method: 'POST', body: { reason } });
        return true;
      } catch (err) {
        showError(err);
        return false;
      }
    }, 'KRS dibatalkan. KRS kembali menjadi draf.');
  };

  const columns = [
    ...(editable ? [{
      key: '_pick', header: '',
      render: (c) => (
        <input
          type="checkbox" checked={selected.includes(c.id)} onChange={() => toggle(c)}
          disabled={busy || (c.filled >= c.quota && !selected.includes(c.id))}
          aria-label={`Pilih ${c.courseCode} kelas ${c.name}`}
        />
      ),
    }] : []),
    { key: 'courseCode', header: 'Kode', mono: true },
    {
      key: 'courseName', header: 'Mata kuliah',
      render: (c) => (
        <>
          {c.courseName}
          {fieldErrors[c.id] && <div className="t-body" style={{ color: 'var(--danger)' }}>{fieldErrors[c.id]}</div>}
        </>
      ),
    },
    { key: 'name', header: 'Kelas' },
    { key: 'courseCredits', header: 'SKS', num: true },
    { key: 'lecturerName', header: 'Dosen', render: (c) => c.lecturerName || '-' },
    { key: 'schedule', header: 'Jadwal', render: (c) => (c.schedule?.length ? scheduleText(c.schedule) : '-') },
    {
      key: 'seat', header: 'Kursi', num: true,
      render: (c) => (c.filled >= c.quota ? <Badge tone="danger">Penuh</Badge> : `${c.filled}/${c.quota}`),
    },
  ];

  // Setelah diajukan, yang ditampilkan adalah isi KRS yang dikunci, bukan seluruh kelas ditawarkan.
  const rows = editable ? classes : (krs?.classes || []).map((c) => ({ ...c, courseCredits: c.credits }));

  return (
    <>
      <PageHeader
        title="Kartu Rencana Studi"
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

      {status === 'ditolak' && krs && (
        <Alert tone="danger">
          KRS ditolak{krs.head?.note ? ` oleh Staf Prodi: ${krs.head.note}` : ''}{!krs.head?.note && krs.pa?.note ? ` oleh Dosen PA: ${krs.pa.note}` : ''}.
          Perbaiki pilihan kelas lalu ajukan kembali.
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

      <p className="t-body-m" style={{ margin: 'var(--space-16) 0' }}>
        Total SKS: {editable ? total : krs?.totalCredits ?? 0} dari batas {limit}
        {editable && overLimit && <> <Badge tone="danger">Melebihi batas</Badge></>}
      </p>

      <DataTable
        columns={columns} rows={rows} loading={loading}
        empty={editable ? 'Belum ada kelas ditawarkan untuk prodi Anda pada periode ini.' : 'KRS belum berisi kelas.'}
      />

      <div className="toolbar toolbar-wide" style={{ marginTop: 'var(--space-16)' }}>
        {editable && (
          <>
            <Button variant="secondary" onClick={onSave} disabled={busy}>Simpan draf</Button>
            <Button
              onClick={onSubmit}
              disabled={busy || selected.length === 0 || overLimit || chosenCourses.size !== selected.length || !state.hasAdvisor || state.billingBlocked}
            >
              {busy ? 'Memproses...' : 'Ajukan KRS'}
            </Button>
          </>
        )}
        {status === 'diajukan' && <Button variant="secondary" onClick={onWithdraw} disabled={busy}>Tarik pengajuan</Button>}
        {(status === 'disetujui_pa' || status === 'disetujui') && (state?.krsOpen || state?.krsChangeOpen) && (
          <Button variant="secondary" onClick={onCancel} disabled={busy}>Batalkan KRS</Button>
        )}
      </div>
    </>
  );
}
