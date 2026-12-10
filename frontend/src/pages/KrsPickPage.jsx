import { useCallback, useEffect, useMemo, useState } from 'react';
import { Link, Navigate, useNavigate } from 'react-router-dom';
import { api } from '../api';
import { Alert, Badge, Button, DataTable, PageHeader } from '../components/ui';
import { scheduleText } from './scheduleShared';

/**
 * Pilih mata kuliah KRS: seluruh kelas prodi pada periode aktif, kelas yang sudah tersimpan tercentang.
 * Prasyarat dan batas semester ditampilkan; aturan tetap dihitung ulang server saat simpan.
 * Kontrak: GET /krs/mine, GET /krs/mine/options, PUT /krs/mine/classes.
 */
export default function KrsPickPage() {
  const navigate = useNavigate();
  const [state, setState] = useState(null);      // /krs/mine
  const [options, setOptions] = useState(null);  // /krs/mine/options
  const [selected, setSelected] = useState([]);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [fieldErrors, setFieldErrors] = useState({});

  const load = useCallback(async () => {
    try {
      const [mine, opts] = await Promise.all([api('/krs/mine'), api('/krs/mine/options')]);
      setState(mine.data);
      setOptions(opts.data);
      setSelected((mine.data.krs?.classes || []).map((c) => c.id));
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => { load(); }, [load]);

  const classes = useMemo(() => options?.classes || [], [options]);
  const byId = useMemo(() => Object.fromEntries(classes.map((c) => [c.id, c])), [classes]);
  const limit = state?.creditLimit ?? 0;
  const total = selected.reduce((sum, id) => sum + (byId[id]?.courseCredits || 0), 0);
  const overLimit = total > limit;
  const dupCourse = new Set(selected.map((id) => byId[id]?.courseId)).size !== selected.length;
  const status = state?.krs?.status || null;
  const editable = Boolean(state?.krsOpen) && (!status || status === 'draf' || status === 'ditolak');

  if (!loading && state && !editable) return <Navigate to="/krs" replace />;

  // Satu mata kuliah hanya satu kelas (A atau B): memilih kelas lain dari mata kuliah yang sama menggantikan pilihan sebelumnya.
  const toggle = (c) => setSelected((cur) => {
    if (cur.includes(c.id)) return cur.filter((x) => x !== c.id);
    return [...cur.filter((id) => byId[id]?.courseId !== c.courseId), c.id];
  });

  async function save() {
    setBusy(true); setError(''); setFieldErrors({});
    try {
      await api('/krs/mine/classes', { method: 'PUT', body: { classIds: selected } });
      navigate('/krs', { state: { notice: 'Pilihan kelas tersimpan. Periksa lalu ajukan KRS.' } });
    } catch (err) {
      const details = err.payload?.error?.details || {};
      const perClass = {};
      Object.entries(details).forEach(([k, v]) => {
        const m = k.match(/^classIds\.(\d+)$/);
        if (m && selected[Number(m[1])]) perClass[selected[Number(m[1])]] = v[0];
      });
      setFieldErrors(perClass);
      const general = Object.entries(details).filter(([k]) => !/^classIds\.\d+$/.test(k)).map(([, v]) => v[0]);
      setError(general[0] || (Object.keys(perClass).length ? 'Periksa kelas yang ditandai.' : err.message));
    } finally {
      setBusy(false);
    }
  }

  const columns = [
    {
      key: '_pick', header: '',
      render: (c) => (
        <input
          type="checkbox" checked={selected.includes(c.id)} onChange={() => toggle(c)}
          disabled={busy || (!selected.includes(c.id) && (!c.eligible || c.filled >= c.quota))}
          aria-label={`Pilih ${c.courseCode} kelas ${c.name}`}
        />
      ),
    },
    { key: 'courseCode', header: 'Kode', mono: true },
    {
      key: 'courseName', header: 'Mata kuliah',
      render: (c) => (
        <>
          {c.courseName}
          {!c.eligible && c.reasons.map((r) => <div key={r} className="t-caption" style={{ color: 'var(--danger)' }}>{r}</div>)}
          {fieldErrors[c.id] && <div className="t-body" style={{ color: 'var(--danger)' }}>{fieldErrors[c.id]}</div>}
        </>
      ),
    },
    { key: 'name', header: 'Kelas' },
    { key: 'courseCredits', header: 'SKS', num: true },
    { key: 'minSemester', header: 'Semester', num: true, render: (c) => c.minSemester ?? '-' },
    {
      key: 'prerequisites', header: 'Prasyarat',
      render: (c) => (c.prerequisites.length === 0 ? '-' : c.prerequisites.map((p) => (
        <div key={p.code} className="t-caption">
          {p.code} {p.name} <Badge tone={p.passed ? 'success' : 'danger'}>{p.passed ? 'Lulus' : 'Belum lulus'}</Badge>
        </div>
      ))),
    },
    { key: 'lecturerName', header: 'Dosen', render: (c) => c.lecturerName || '-' },
    { key: 'schedule', header: 'Jadwal', render: (c) => (c.schedule?.length ? scheduleText(c.schedule) : '-') },
    { key: 'seat', header: 'Kursi', num: true, render: (c) => (c.filled >= c.quota ? <Badge tone="danger">Penuh</Badge> : `${c.filled}/${c.quota}`) },
  ];

  return (
    <>
      <PageHeader
        title="Pilih mata kuliah"
        subtitle={options?.period ? `Periode ${options.period.label}${options.studentSemester ? ` · Anda di semester ${options.studentSemester}` : ''}` : 'Belum ada periode aktif.'}
        actions={<Link to="/krs">Kembali ke KRS saya</Link>}
      />
      {error && <Alert>{error}</Alert>}
      {state?.krs?.status === 'ditolak' && <Alert tone="danger">KRS sebelumnya ditolak. Perbaiki pilihan kelas lalu simpan.</Alert>}
      {options && options.studentSemester === null && (
        <Alert tone="info">Angkatan Anda belum tercatat, jadi batas semester mata kuliah belum diperiksa. Hubungi Staf Prodi bila perlu.</Alert>
      )}
      <p className="t-body-m" style={{ margin: 'var(--space-16) 0' }}>
        Total SKS: {total} dari batas {limit}
        {overLimit && <> <Badge tone="danger">Melebihi batas</Badge></>}
        {dupCourse && <> <Badge tone="danger">Mata kuliah ganda</Badge></>}
      </p>
      <DataTable columns={columns} rows={classes} loading={loading} empty="Belum ada kelas ditawarkan untuk prodi Anda pada periode ini." />
      <div className="toolbar toolbar-wide" style={{ marginTop: 'var(--space-16)' }}>
        <Button onClick={save} disabled={busy || selected.length === 0 || overLimit || dupCourse}>{busy ? 'Menyimpan...' : 'Simpan pilihan'}</Button>
        <Button variant="secondary" onClick={() => navigate('/krs')} disabled={busy}>Batal</Button>
      </div>
    </>
  );
}
