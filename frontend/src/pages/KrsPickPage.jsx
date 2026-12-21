import { useCallback, useEffect, useMemo, useState } from 'react';
import { Link, Navigate, useNavigate } from 'react-router-dom';
import { api } from '../api';
import { Alert, Badge, Button, Card, EmptyState, Input, PageHeader, Select, Skeleton } from '../components/ui';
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
  const [q, setQ] = useState('');
  const [sem, setSem] = useState('');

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

  const term = q.trim().toLowerCase();
  const shown = classes.filter((c) => (
    (!term || `${c.courseCode} ${c.courseName}`.toLowerCase().includes(term))
    && (!sem || String(c.minSemester) === sem)
  ));
  const semesters = [...new Set(classes.map((c) => c.minSemester).filter((v) => v != null))].sort((a, b) => a - b);
  const draft = selected.map((id) => byId[id]).filter(Boolean);
  const pct = limit > 0 ? Math.min(100, Math.round((total / limit) * 100)) : 0;

  return (
    <>
      <PageHeader
        title="Pilih kelas"
        subtitle={options?.period ? `Periode ${options.period.label}${options.studentSemester ? ` · Semester ${options.studentSemester}` : ''}` : 'Belum ada periode aktif.'}
        actions={(
          <div className="header-actions">
            <Link to="/krs">Kembali ke KRS saya</Link>
            <Button onClick={save} disabled={busy || selected.length === 0 || overLimit || dupCourse}>{busy ? 'Menyimpan...' : 'Simpan pilihan'}</Button>
            <Button variant="secondary" onClick={() => navigate('/krs')} disabled={busy}>Batal</Button>
          </div>
        )}
      />
      {error && <Alert>{error}</Alert>}
      {state?.krs?.status === 'ditolak' && <Alert tone="danger">KRS sebelumnya ditolak. Perbaiki pilihan kelas lalu simpan.</Alert>}
      {options && options.studentSemester === null && (
        <Alert tone="info">Angkatan Anda belum tercatat, jadi batas semester mata kuliah belum diperiksa. Hubungi Staf Prodi bila perlu.</Alert>
      )}
      <div className="pick-grid">
        <Card title="Mata kuliah ditawarkan" subtitle={loading ? undefined : `${classes.length} kelas aktif untuk periode ini`}>
          <div className="pick-filters">
            <Input label="Cari" placeholder="Kode atau nama mata kuliah" value={q} onChange={(e) => setQ(e.target.value)} />
            <Select
              label="Semester" value={sem} onChange={(e) => setSem(e.target.value)}
              options={[{ value: '', label: 'Semua semester' }, ...semesters.map((n) => ({ value: String(n), label: `Semester ${n}` }))]}
            />
          </div>
          {loading && Array.from({ length: 4 }).map((_, i) => <div key={i} className="pick-row"><Skeleton width="70%" /></div>)}
          {!loading && shown.length === 0 && (
            <EmptyState title="Tidak ada kelas">{classes.length ? 'Ubah kata kunci atau filter semester.' : 'Belum ada kelas ditawarkan untuk prodi Anda pada periode ini.'}</EmptyState>
          )}
          {!loading && shown.map((c) => {
            const on = selected.includes(c.id);
            const full = c.filled >= c.quota;
            return (
              <div key={c.id} className={`pick-row ${on ? 'is-selected' : ''}`}>
                <div className="pick-main">
                  <div className="t-body-m"><span className="t-mono13">{c.courseCode}</span> {c.courseName}</div>
                  <div className="t-caption muted">
                    {c.schedule?.length ? scheduleText(c.schedule) : 'Jadwal belum ada'} · {c.courseCredits} SKS · Kelas {c.name} · Semester {c.minSemester ?? '-'} · Kuota {c.filled}/{c.quota}
                  </div>
                  {c.prerequisites.length > 0 && (
                    <div className="t-caption">
                      Prasyarat: {c.prerequisites.map((p) => (
                        <span key={p.code}>{p.code} {p.name} <Badge tone={p.passed ? 'success' : 'danger'}>{p.passed ? 'Lulus' : 'Belum lulus'}</Badge> </span>
                      ))}
                    </div>
                  )}
                  {!c.eligible && c.reasons.map((r) => <div key={r} className="t-caption text-danger" role="alert">{r}</div>)}
                  {fieldErrors[c.id] && <div className="t-caption text-danger" role="alert">{fieldErrors[c.id]}</div>}
                </div>
                <Button
                  variant="secondary" onClick={() => toggle(c)}
                  disabled={busy || (!on && (!c.eligible || full))}
                  aria-label={`${on ? 'Hapus dari draft' : 'Tambah'} ${c.courseCode} kelas ${c.name}`}
                >
                  {on ? 'Hapus dari draft' : (full ? 'Kuota penuh' : 'Tambah')}
                </Button>
              </div>
            );
          })}
        </Card>

        <div>
          <Card title="SKS terpakai">
            <div className="pick-sks t-num13">
              <span>{loading ? '-' : total}</span><span className="muted"> dari {limit}</span>
              {overLimit && <> <Badge tone="danger">Melebihi batas</Badge></>}
              {dupCourse && <> <Badge tone="danger">Mata kuliah ganda</Badge></>}
            </div>
            <div className="progress" role="progressbar" aria-valuemin={0} aria-valuemax={limit} aria-valuenow={total} aria-label="SKS terpakai">
              <div className={`progress-bar ${overLimit ? 'is-over' : ''}`} style={{ width: `${pct}%` }} />
            </div>
            <p className="t-caption muted">Prasyarat, jadwal, dan batas SKS diperiksa server. Kuota dicek paling akhir saat KRS diajukan.</p>
          </Card>
          <Card title="Draft KRS" subtitle={`${draft.length} mata kuliah · ${total} SKS`}>
            {draft.length === 0 && <EmptyState title="Draft kosong">Tambahkan kelas dari daftar.</EmptyState>}
            {draft.map((c) => (
              <div key={c.id} className="draft-row">
                <div>
                  <div className="t-body-m"><span className="t-mono13">{c.courseCode}</span> {c.courseName}</div>
                  <div className="t-caption muted">{c.schedule?.length ? scheduleText(c.schedule) : '-'} · Kelas {c.name}</div>
                </div>
                <span className="t-num13">{c.courseCredits} SKS</span>
              </div>
            ))}
          </Card>
        </div>
      </div>
    </>
  );
}
