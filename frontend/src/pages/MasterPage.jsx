import { useCallback, useEffect, useState } from 'react';
import { MagnifyingGlass, PencilSimple, Plus } from '@phosphor-icons/react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import RefSelect from '../components/RefSelect';
import { Alert, Badge, Button, DataTable, Input, Modal, PageHeader, Select } from '../components/ui';

const PER_PAGE = 10;
const toLocalInput = (iso) => (iso ? iso.slice(0, 16) : '');

const WINDOWS = [
  ['krsOpenAt', 'KRS dibuka'], ['krsCloseAt', 'KRS ditutup'],
  ['krsChangeOpenAt', 'Perubahan KRS dibuka'], ['krsChangeCloseAt', 'Perubahan KRS ditutup'],
  ['classStartAt', 'Kuliah mulai'], ['classEndAt', 'Kuliah selesai'],
  ['gradeOpenAt', 'Input nilai dibuka'], ['gradeCloseAt', 'Input nilai ditutup'],
];

const STATUS_TONE = { draft: 'neutral', aktif: 'success', selesai: 'info' };

// Konfigurasi tiap halaman master. Kontrak: docs/openapi.yaml
export const MASTER = {
  'program-studi': {
    title: 'Program studi', endpoint: '/study-programs', writeRoles: ['staf_akademik', 'admin'], search: true,
    columns: [
      { key: 'code', header: 'Kode', mono: true },
      { key: 'name', header: 'Nama program studi' },
    ],
    fields: [
      { key: 'code', label: 'Kode', type: 'text' },
      { key: 'name', label: 'Nama program studi', type: 'text' },
    ],
  },
  periode: {
    title: 'Periode akademik', endpoint: '/academic-periods', writeRoles: ['staf_akademik'], search: false,
    columns: [
      { key: 'academicYear', header: 'Tahun akademik', mono: true },
      { key: 'semester', header: 'Semester', render: (r) => r.semester },
      { key: 'status', header: 'Status', render: (r) => <Badge tone={STATUS_TONE[r.status]}>{r.status}</Badge> },
    ],
    fields: [
      { key: 'academicYear', label: 'Tahun akademik', type: 'text', hint: 'Contoh: 2026/2027' },
      { key: 'semester', label: 'Semester', type: 'select', options: ['ganjil', 'genap', 'pendek'] },
      ...WINDOWS.map(([key, label]) => ({ key, label, type: 'datetime-local', optional: true })),
    ],
  },
  'mata-kuliah': {
    title: 'Mata kuliah', endpoint: '/courses', writeRoles: ['staf_akademik', 'staf_prodi'], search: true,
    columns: [
      { key: 'code', header: 'Kode', mono: true },
      { key: 'name', header: 'Nama mata kuliah' },
      { key: 'credits', header: 'SKS', num: true },
    ],
    fields: [
      { key: 'code', label: 'Kode', type: 'text' },
      { key: 'name', label: 'Nama mata kuliah', type: 'text' },
      { key: 'credits', label: 'SKS', type: 'number' },
    ],
  },
  kelas: {
    title: 'Kelas ditawarkan', endpoint: '/class-offerings', writeRoles: ['staf_akademik', 'staf_prodi'], search: false,
    periodFilter: true,
    columns: [
      { key: 'courseCode', header: 'Kode', mono: true },
      { key: 'courseName', header: 'Mata kuliah' },
      { key: 'name', header: 'Kelas', mono: true },
      { key: 'lecturerName', header: 'Dosen' },
      { key: 'periodLabel', header: 'Periode' },
      { key: 'quota', header: 'Kuota', num: true },
      { key: 'filled', header: 'Terisi', num: true },
    ],
    // Mata kuliah dan periode ditentukan saat dibuat; yang bisa diubah: dosen, nama kelas, kuota.
    fields: [
      { key: 'courseId', label: 'Mata kuliah', type: 'ref', endpoint: '/courses', optionLabel: (o) => `${o.code} - ${o.name}`, labelKey: 'courseName', lockOnEdit: true },
      { key: 'periodId', label: 'Periode akademik', type: 'ref', endpoint: '/academic-periods', optionLabel: (o) => `${o.academicYear} ${o.semester}${o.status === 'aktif' ? ' (aktif)' : ''}`, labelKey: 'periodLabel', lockOnEdit: true },
      { key: 'lecturerId', label: 'Dosen pengampu', type: 'ref', endpoint: '/lecturers', optionLabel: (o) => o.name, labelKey: 'lecturerName', searchable: true },
      { key: 'name', label: 'Nama kelas', type: 'text', hint: 'Contoh: A' },
      { key: 'quota', label: 'Kuota', type: 'number' },
    ],
  },
};

function emptyForm(fields) {
  return Object.fromEntries(fields.map((f) => [f.key, f.type === 'select' ? f.options[0] : '']));
}

function toPayload(fields, form) {
  const out = {};
  for (const f of fields) {
    const v = form[f.key];
    if (v === '' || v == null) continue;
    if (f.type === 'number') out[f.key] = Number(v);
    else if (f.type === 'datetime-local') out[f.key] = new Date(v).toISOString();
    else out[f.key] = v;
  }
  return out;
}

export default function MasterPage({ config }) {
  const { user } = useAuth();
  const canWrite = config.writeRoles.includes(user.role);
  const [rows, setRows] = useState([]);
  const [meta, setMeta] = useState(null);
  const [page, setPage] = useState(1);
  const [q, setQ] = useState('');
  const [query, setQuery] = useState('');
  const [periods, setPeriods] = useState([]);
  const [periodId, setPeriodId] = useState('');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [editing, setEditing] = useState(null); // null | { id?, form }
  const [formErrors, setFormErrors] = useState({});
  const [saving, setSaving] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const qs = new URLSearchParams({ page, perPage: PER_PAGE });
      if (query) qs.set('q', query);
      if (periodId) qs.set('periodId', periodId);
      const res = await api(`${config.endpoint}?${qs}`);
      setRows(res.data);
      setMeta(res.meta);
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  }, [config.endpoint, page, query, periodId]);

  useEffect(() => { load(); }, [load]);

  // Filter periode (halaman kelas): bawaannya periode yang sedang aktif.
  useEffect(() => {
    if (!config.periodFilter) return;
    api('/academic-periods?perPage=100').then((res) => {
      setPeriods(res.data);
      const aktif = res.data.find((p) => p.status === 'aktif');
      if (aktif) setPeriodId(aktif.id);
    }).catch(() => {});
  }, [config.periodFilter]);

  function openCreate() {
    setFormErrors({});
    setEditing({ form: emptyForm(config.fields) });
  }

  function openEdit(row) {
    setFormErrors({});
    const form = Object.fromEntries(config.fields.map((f) => [
      f.key, f.type === 'datetime-local' ? toLocalInput(row[f.key]) : (row[f.key] ?? ''),
    ]));
    setEditing({ id: row.id, form, row });
  }

  async function save(e) {
    e.preventDefault();
    setSaving(true);
    setFormErrors({});
    try {
      const body = toPayload(config.fields, editing.form);
      if (editing.id) await api(`${config.endpoint}/${editing.id}`, { method: 'PATCH', body });
      else await api(config.endpoint, { method: 'POST', body });
      setEditing(null);
      load();
    } catch (err) {
      const details = err.payload?.error?.details;
      if (details) setFormErrors(Object.fromEntries(Object.entries(details).map(([k, v]) => [k, v[0]])));
      else setFormErrors({ _: err.message });
    } finally {
      setSaving(false);
    }
  }

  const columns = canWrite
    ? [...config.columns, {
        key: '_act', header: '',
        render: (r) => (
          <button className="icon-btn" onClick={() => openEdit(r)} aria-label={`Ubah ${r.name || r.code || ''}`}>
            <PencilSimple size={18} />
          </button>
        ),
      }]
    : config.columns;

  return (
    <>
      <PageHeader
        title={config.title}
        actions={canWrite && <Button icon={Plus} onClick={openCreate}>Tambah</Button>}
      />
      {config.search && (
        <form className="toolbar" onSubmit={(e) => { e.preventDefault(); setPage(1); setQuery(q.trim()); }}>
          <div className="input-wrap grow">
            <MagnifyingGlass size={18} className="input-lead" aria-hidden="true" />
            <input className="input has-lead" placeholder="Cari..." value={q} onChange={(e) => setQ(e.target.value)} aria-label="Cari" />
          </div>
          <Button variant="secondary" type="submit">Cari</Button>
        </form>
      )}
      {config.periodFilter && (
        <div className="toolbar">
          <Select
            label="Periode"
            value={periodId}
            onChange={(e) => { setPage(1); setPeriodId(e.target.value); }}
            options={[{ value: '', label: 'Semua periode' }, ...periods.map((p) => ({ value: p.id, label: `${p.academicYear} ${p.semester}${p.status === 'aktif' ? ' (aktif)' : ''}` }))]}
          />
        </div>
      )}
      {error && <Alert>{error}</Alert>}
      <DataTable columns={columns} rows={rows} loading={loading} meta={meta} onPage={setPage} />

      {editing && (
        <Modal
          title={`${editing.id ? 'Ubah' : 'Tambah'} ${config.title.toLowerCase()}`}
          onClose={() => setEditing(null)}
          footer={(
            <>
              <Button variant="secondary" type="button" onClick={() => setEditing(null)}>Batal</Button>
              <Button type="submit" form="master-form" disabled={saving}>{saving ? 'Menyimpan...' : 'Simpan'}</Button>
            </>
          )}
        >
          <form id="master-form" className="form-grid" onSubmit={save} noValidate>
            {formErrors._ && <Alert>{formErrors._}</Alert>}
            {config.fields.map((f) => {
              const common = {
                label: f.optional ? `${f.label} (opsional)` : f.label,
                value: editing.form[f.key],
                error: formErrors[f.key],
                onChange: (e) => setEditing({ ...editing, form: { ...editing.form, [f.key]: e.target.value } }),
              };
              if (f.type === 'select') {
                return <Select key={f.key} {...common} options={f.options.map((o) => ({ value: o, label: o }))} />;
              }
              if (f.type === 'ref') {
                return (
                  <RefSelect
                    key={f.key} {...common} endpoint={f.endpoint} optionLabel={f.optionLabel} searchable={f.searchable}
                    disabled={Boolean(f.lockOnEdit && editing.id)} currentLabel={editing.row?.[f.labelKey]}
                  />
                );
              }
              return <Input key={f.key} type={f.type} hint={f.hint} {...common} />;
            })}
          </form>
        </Modal>
      )}
    </>
  );
}
