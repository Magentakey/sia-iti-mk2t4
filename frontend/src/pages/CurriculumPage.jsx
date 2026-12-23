import { useCallback, useEffect, useState } from 'react';
import { ListBullets, PencilSimple, Plus, Trash } from '@phosphor-icons/react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import RefSelect from '../components/RefSelect';
import { Alert, Badge, Button, Card, DataTable, Input, Modal, PageHeader, Select, Tabs } from '../components/ui';

const PER_PAGE = 10;
const WRITE_ROLES = ['staf_akademik', 'staf_prodi']; // Admin hanya membaca
const STATUS = { draf: ['Draf', 'neutral'], aktif: ['Aktif', 'success'], arsip: ['Arsip', 'info'] };
const SEMESTERS = Array.from({ length: 14 }, (_, i) => ({ value: String(i + 1), label: `Semester ${i + 1}` }));
const STATUS_TABS = [{ key: '', label: 'Semua' }, ...Object.entries(STATUS).map(([key, [label]]) => ({ key, label }))];
const TYPES = [{ value: 'wajib', label: 'Wajib' }, { value: 'pilihan', label: 'Pilihan' }];

const statusOptions = (current) => (current === 'aktif' ? ['aktif', 'arsip'] : ['draf', 'aktif', 'arsip'])
  .map((v) => ({ value: v, label: STATUS[v][0] }));

/** Kurikulum per prodi. Kontrak: docs/openapi.yaml (/curricula, /curricula/{id}/courses). */
export default function CurriculumPage() {
  const { user } = useAuth();
  const isWriter = WRITE_ROLES.includes(user.role);
  // Staf Prodi hanya melihat dan mengelola kurikulum prodinya; server tetap yang memutuskan (daftar disaring, detail luar prodi 404).
  const isProdiStaff = user.role === 'staf_prodi';
  const canManage = (row) => isWriter && row.status !== 'arsip'
    && (user.role !== 'staf_prodi' || (Boolean(user.studyProgramId) && row.studyProgramId === user.studyProgramId));

  const [rows, setRows] = useState([]);
  const [meta, setMeta] = useState(null);
  const [page, setPage] = useState(1);
  const [programs, setPrograms] = useState([]);
  const [programId, setProgramId] = useState('');
  const [status, setStatus] = useState('');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [editing, setEditing] = useState(null); // { id?, form, errors, saving }
  const [composing, setComposing] = useState(null); // { curriculum, rows, add, error, saving, loading }

  const load = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const qs = new URLSearchParams({ page, perPage: PER_PAGE });
      if (programId) qs.set('studyProgramId', programId);
      if (status) qs.set('status', status);
      const res = await api(`/curricula?${qs}`);
      setRows(res.data);
      setMeta(res.meta);
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  }, [page, programId, status]);

  useEffect(() => { load(); }, [load]);

  useEffect(() => {
    api('/study-programs?perPage=100').then((res) => setPrograms(res.data)).catch(() => {});
  }, []);

  const programCode = (id) => programs.find((p) => p.id === id)?.code || '-';

  // ---- Data kurikulum (nama, tahun, status) ----

  function openCreate() {
    setEditing({
      form: { studyProgramId: isProdiStaff ? user.studyProgramId || '' : programId, name: '', year: String(new Date().getFullYear()), status: 'draf' },
      errors: {},
      saving: false,
    });
  }

  function openEdit(row) {
    setEditing({ id: row.id, row, form: { name: row.name, year: String(row.year), status: row.status }, errors: {}, saving: false });
  }

  async function saveMeta(e) {
    e.preventDefault();
    setEditing((c) => ({ ...c, saving: true, errors: {} }));
    try {
      const f = editing.form;
      if (editing.id) {
        await api(`/curricula/${editing.id}`, { method: 'PATCH', body: { name: f.name, year: Number(f.year), status: f.status } });
      } else {
        const body = { name: f.name, year: Number(f.year) };
        if (!isProdiStaff) body.studyProgramId = f.studyProgramId || undefined;
        await api('/curricula', { method: 'POST', body });
      }
      setEditing(null);
      load();
    } catch (err) {
      const details = err.payload?.error?.details;
      const errors = details ? Object.fromEntries(Object.entries(details).map(([k, v]) => [k, v[0]])) : { _: err.message };
      setEditing((c) => ({ ...c, saving: false, errors }));
    }
  }

  // ---- Susunan mata kuliah ----

  async function openCompose(row) {
    setComposing({ curriculum: row, rows: [], add: { courseId: '', semester: '1', type: 'wajib' }, error: '', saving: false, loading: true });
    try {
      const res = await api(`/curricula/${row.id}`);
      setComposing((c) => c && ({
        ...c, loading: false, curriculum: res.data,
        rows: res.data.courses.map((x) => ({ ...x, semester: String(x.semester) })),
      }));
    } catch (err) {
      setComposing((c) => c && ({ ...c, loading: false, error: err.message }));
    }
  }

  const patchRow = (courseId, patch) => setComposing((c) => ({
    ...c, rows: c.rows.map((r) => (r.courseId === courseId ? { ...r, ...patch } : r)),
  }));

  async function addCourse() {
    const { add, rows: current } = composing;
    if (!add.courseId) {
      setComposing((c) => ({ ...c, error: 'Pilih mata kuliah dulu.' }));
      return;
    }
    if (current.some((r) => r.courseId === add.courseId)) {
      setComposing((c) => ({ ...c, error: 'Mata kuliah itu sudah ada di kurikulum.' }));
      return;
    }
    try {
      const course = (await api(`/courses/${add.courseId}`)).data;
      setComposing((c) => ({
        ...c, error: '', add: { ...c.add, courseId: '' },
        rows: [...c.rows, { courseId: course.id, code: course.code, name: course.name, credits: course.credits, semester: add.semester, type: add.type }],
      }));
    } catch (err) {
      setComposing((c) => ({ ...c, error: err.message }));
    }
  }

  async function saveCompose() {
    setComposing((c) => ({ ...c, saving: true, error: '' }));
    try {
      const courses = composing.rows.map((r) => ({ courseId: r.courseId, semester: Number(r.semester), type: r.type }));
      await api(`/curricula/${composing.curriculum.id}/courses`, { method: 'PUT', body: { courses } });
      setComposing(null);
      load();
    } catch (err) {
      const details = err.payload?.error?.details;
      let message = err.message;
      if (details) {
        // Kunci "courses.N.field" diterjemahkan ke kode mata kuliah pada baris itu.
        message = Object.entries(details).map(([key, msgs]) => {
          const index = Number(key.split('.')[1]);
          const code = Number.isInteger(index) ? composing.rows[index]?.code : null;
          return code ? `${code}: ${msgs[0]}` : msgs[0];
        }).join(' ');
      }
      setComposing((c) => ({ ...c, saving: false, error: message }));
    }
  }

  const sorted = composing
    ? [...composing.rows].sort((a, b) => Number(a.semester) - Number(b.semester) || a.code.localeCompare(b.code))
    : [];
  const totalCredits = sorted.reduce((sum, r) => sum + r.credits, 0);
  const editable = composing ? canManage(composing.curriculum) : false;

  const composeColumns = [
    { key: 'code', header: 'Kode', mono: true },
    { key: 'name', header: 'Mata kuliah' },
    { key: 'credits', header: 'SKS', num: true },
    {
      key: 'semester', header: 'Semester',
      render: (r) => (editable
        ? (
          <select className="input cell-select" value={r.semester} aria-label={`Semester ${r.code}`} onChange={(e) => patchRow(r.courseId, { semester: e.target.value })}>
            {SEMESTERS.map((o) => <option key={o.value} value={o.value}>{o.value}</option>)}
          </select>
        )
        : r.semester),
    },
    {
      key: 'type', header: 'Jenis',
      render: (r) => (editable
        ? (
          <select className="input cell-select" value={r.type} aria-label={`Jenis ${r.code}`} onChange={(e) => patchRow(r.courseId, { type: e.target.value })}>
            {TYPES.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
          </select>
        )
        : (r.type === 'wajib' ? 'Wajib' : 'Pilihan')),
    },
    ...(editable ? [{
      key: '_act', header: '',
      render: (r) => (
        <button className="icon-btn" onClick={() => setComposing((c) => ({ ...c, rows: c.rows.filter((x) => x.courseId !== r.courseId) }))} aria-label={`Hapus ${r.code} dari kurikulum`}>
          <Trash size={18} />
        </button>
      ),
    }] : []),
  ];

  const columns = [
    { key: 'name', header: 'Kurikulum' },
    { key: 'studyProgramId', header: 'Prodi', mono: true, render: (r) => programCode(r.studyProgramId) },
    { key: 'year', header: 'Tahun', mono: true },
    { key: 'status', header: 'Status', render: (r) => <Badge tone={STATUS[r.status][1]}>{STATUS[r.status][0]}</Badge> },
    { key: 'courseCount', header: 'MK', num: true },
    { key: 'totalCredits', header: 'SKS', num: true },
    {
      key: '_act', header: '',
      render: (r) => (
        <>
          <button className="icon-btn" onClick={() => openCompose(r)} aria-label={`${canManage(r) ? 'Susun' : 'Lihat'} ${r.name}`}>
            <ListBullets size={18} />
          </button>
          {canManage(r) && (
            <button className="icon-btn" onClick={() => openEdit(r)} aria-label={`Ubah ${r.name}`}>
              <PencilSimple size={18} />
            </button>
          )}
        </>
      ),
    },
  ];

  return (
    <>
      <PageHeader
        title="Kurikulum"
        subtitle={isProdiStaff ? 'Susunan mata kuliah per semester untuk program studi Anda.' : 'Susunan mata kuliah per semester untuk tiap program studi.'}
        actions={isWriter && <Button icon={Plus} onClick={openCreate}>Tambah</Button>}
      />
      {!isProdiStaff && (
        <Card>
          <div className="filter-grid filter-flush">
          <Select
            label="Program studi"
            value={programId}
            onChange={(e) => { setPage(1); setProgramId(e.target.value); }}
            options={[{ value: '', label: 'Semua program studi' }, ...programs.map((p) => ({ value: p.id, label: `${p.code} - ${p.name}` }))]}
          />
          </div>
        </Card>
      )}
      <Tabs tabs={STATUS_TABS} active={status} onChange={(key) => { setPage(1); setStatus(key); }} />
      {error && <Alert>{error}</Alert>}
      <Card>
        <DataTable columns={columns} rows={rows} loading={loading} meta={meta} onPage={setPage} empty={status ? `Belum ada kurikulum berstatus ${STATUS[status][0].toLowerCase()}.` : 'Belum ada kurikulum.'} />
      </Card>

      {editing && (
        <Modal
          title={editing.id ? 'Ubah kurikulum' : 'Tambah kurikulum'}
          onClose={() => setEditing(null)}
          footer={(
            <>
              <Button variant="secondary" type="button" onClick={() => setEditing(null)}>Batal</Button>
              <Button type="submit" form="curriculum-form" disabled={editing.saving}>{editing.saving ? 'Menyimpan...' : 'Simpan'}</Button>
            </>
          )}
        >
          <form id="curriculum-form" className="form-grid" onSubmit={saveMeta} noValidate>
            {editing.errors._ && <Alert>{editing.errors._}</Alert>}
            {!editing.id && !isProdiStaff && (
              <RefSelect
                label="Program studi" endpoint="/study-programs" optionLabel={(o) => `${o.code} - ${o.name}`}
                value={editing.form.studyProgramId} error={editing.errors.studyProgramId}
                onChange={(e) => setEditing({ ...editing, form: { ...editing.form, studyProgramId: e.target.value } })}
              />
            )}
            <Input
              label="Nama kurikulum" hint="Contoh: Kurikulum TI 2026" value={editing.form.name} error={editing.errors.name}
              onChange={(e) => setEditing({ ...editing, form: { ...editing.form, name: e.target.value } })}
            />
            <Input
              label="Tahun berlaku" type="number" value={editing.form.year} error={editing.errors.year}
              onChange={(e) => setEditing({ ...editing, form: { ...editing.form, year: e.target.value } })}
            />
            {editing.id && (
              <Select
                label="Status" value={editing.form.status} error={editing.errors.status}
                hint="Draf, lalu aktif, lalu arsip. Aktif tidak bisa kembali ke draf, dan arsip terkunci."
                options={statusOptions(editing.row.status)}
                onChange={(e) => setEditing({ ...editing, form: { ...editing.form, status: e.target.value } })}
              />
            )}
          </form>
        </Modal>
      )}

      {composing && (
        <Modal
          wide
          title={`${editable ? 'Susun' : 'Lihat'} ${composing.curriculum.name}`}
          onClose={() => setComposing(null)}
          footer={(
            <>
              <Button variant="secondary" type="button" onClick={() => setComposing(null)}>{editable ? 'Batal' : 'Tutup'}</Button>
              {editable && <Button type="button" onClick={saveCompose} disabled={composing.saving || composing.loading}>{composing.saving ? 'Menyimpan...' : 'Simpan susunan'}</Button>}
            </>
          )}
        >
          {composing.error && <Alert>{composing.error}</Alert>}
          {editable && (
            <div className="compose-add">
              <RefSelect
                label="Tambah mata kuliah" endpoint="/courses" searchable
                params={{ studyProgramId: composing.curriculum.studyProgramId }}
                optionLabel={(o) => `${o.code} - ${o.name} (${o.credits} SKS)`}
                value={composing.add.courseId}
                hint="Mata kuliah prodi ini dan mata kuliah umum."
                onChange={(e) => setComposing({ ...composing, add: { ...composing.add, courseId: e.target.value } })}
              />
              <Select
                label="Semester" value={composing.add.semester} options={SEMESTERS}
                onChange={(e) => setComposing({ ...composing, add: { ...composing.add, semester: e.target.value } })}
              />
              <Select
                label="Jenis" value={composing.add.type} options={TYPES}
                onChange={(e) => setComposing({ ...composing, add: { ...composing.add, type: e.target.value } })}
              />
              <Button type="button" variant="secondary" icon={Plus} onClick={addCourse}>Tambahkan</Button>
            </div>
          )}
          <DataTable
            columns={composeColumns}
            rows={sorted.map((r) => ({ ...r, id: r.courseId }))}
            loading={composing.loading}
            empty="Belum ada mata kuliah di kurikulum ini."
          />
          <p className="t-caption muted compose-total">{sorted.length} mata kuliah, {totalCredits} SKS.</p>
        </Modal>
      )}
    </>
  );
}
