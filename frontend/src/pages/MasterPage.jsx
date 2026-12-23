import { useCallback, useEffect, useState } from 'react';
import { Key, MagnifyingGlass, PencilSimple, Plus, UserCircleGear } from '@phosphor-icons/react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import HeadModal from '../components/HeadModal';
import RefSelect from '../components/RefSelect';
import { ROLE_LABEL } from '../layout/nav';
import { Alert, Badge, Field, Button, Card, DataTable, Input, Modal, PageHeader, Select } from '../components/ui';

const PER_PAGE = 10;
// Server mengirim UTC; input datetime-local harus berisi jam perangkat, kalau tidak tiap simpan bergeser 7 jam di WIB.
const toLocalInput = (iso) => {
  if (!iso) return '';
  const d = new Date(iso);
  return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
};

const WINDOWS = [
  ['krsOpenAt', 'KRS dibuka'], ['krsCloseAt', 'KRS ditutup'],
  ['krsChangeOpenAt', 'Perubahan KRS dibuka'], ['krsChangeCloseAt', 'Perubahan KRS ditutup'],
  ['classStartAt', 'Kuliah mulai'], ['classEndAt', 'Kuliah selesai'],
  ['gradeOpenAt', 'Input nilai dibuka'], ['gradeCloseAt', 'Input nilai ditutup'],
];

const STATUS_TONE = { draft: 'neutral', aktif: 'success', selesai: 'info' };

// Staf Prodi hanya mengubah data prodinya sendiri; server tetap yang memutuskan (404 bila di luar prodi).
const ownProgram = (row, user) => user.role !== 'staf_prodi' || (Boolean(user.studyProgramId) && row.studyProgramId === user.studyProgramId);
// Field dengan `roles` hanya tampil dan dikirim untuk role itu.
const visibleTo = (field, role) => !field.roles || field.roles.includes(role);

// Konfigurasi tiap halaman master. Kontrak: docs/openapi.yaml
export const MASTER = {
  'program-studi': {
    title: 'Program studi', endpoint: '/study-programs', writeRoles: ['staf_akademik', 'admin'], search: true,
    headRoles: ['staf_akademik', 'admin'], // boleh menetapkan Kaprodi (PUT /study-programs/{id}/head)
    columns: [
      { key: 'code', header: 'Kode', mono: true },
      { key: 'name', header: 'Nama program studi' },
      { key: 'headName', header: 'Kaprodi', render: (r) => r.headName || '-' },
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
      // Rentang perkuliahan hanya tanggal; jendela lain memakai tanggal dan jam.
      ...WINDOWS.map(([key, label]) => ({ key, label, type: key.startsWith('class') ? 'date' : 'datetime-local', optional: true })),
    ],
  },
  'mata-kuliah': {
    title: 'Mata kuliah', programFilter: true, endpoint: '/courses', writeRoles: ['staf_akademik', 'staf_prodi'], search: true,
    canEdit: ownProgram,
    columns: [
      { key: 'code', header: 'Kode', mono: true },
      { key: 'name', header: 'Nama mata kuliah' },
      { key: 'studyProgramCode', header: 'Prodi', mono: true, render: (r) => r.studyProgramCode || 'Umum' },
      { key: 'credits', header: 'SKS', num: true },
      { key: 'roomType', header: 'Ruang', render: (r) => (r.roomType === 'lab' ? 'Lab' : 'Teori') },
    ],
    fields: [
      { key: 'code', label: 'Kode', type: 'text' },
      { key: 'name', label: 'Nama mata kuliah', type: 'text' },
      { key: 'credits', label: 'SKS', type: 'number' },
      { key: 'roomType', label: 'Jenis ruang yang dibutuhkan', type: 'select', options: ['teori', 'lab'], optional: true },
      // Staf Prodi selalu memakai prodinya sendiri (ditentukan server), jadi field ini hanya untuk Staf Akademik.
      { key: 'studyProgramId', label: 'Program studi', type: 'ref', endpoint: '/study-programs', optionLabel: (o) => `${o.code} - ${o.name}`, roles: ['staf_akademik'], optional: true, nullable: true, placeholder: 'Umum (semua prodi)', hint: 'Kosongkan untuk mata kuliah umum yang dipakai lintas prodi.' },
    ],
  },
  ruang: {
    title: 'Ruang', programFilter: true, endpoint: '/rooms', writeRoles: ['staf_akademik', 'staf_prodi', 'admin'], search: true,
    // Admin semua ruang; Staf Akademik ruang umum; Staf Prodi ruang umum dan prodinya. Server tetap yang memutuskan (403).
    canEdit: (row, user) => user.role === 'admin' || !row.studyProgramId || (user.role === 'staf_prodi' && row.studyProgramId === user.studyProgramId),
    listFilters: [
      { param: 'type', label: 'Jenis', options: [{ value: 'teori', label: 'Teori' }, { value: 'lab', label: 'Lab' }] },
      { param: 'status', label: 'Status', options: [{ value: 'aktif', label: 'Aktif' }, { value: 'nonaktif', label: 'Nonaktif' }] },
    ],
    columns: [
      { key: 'code', header: 'Kode', mono: true },
      { key: 'name', header: 'Nama ruang' },
      { key: 'capacity', header: 'Kapasitas', num: true },
      { key: 'type', header: 'Jenis', render: (r) => (r.type === 'lab' ? 'Lab' : 'Teori') },
      { key: 'studyProgramCode', header: 'Pemilik', render: (r) => r.studyProgramCode || 'Umum' },
      { key: 'status', header: 'Status', render: (r) => <Badge tone={r.status === 'aktif' ? 'success' : 'neutral'}>{r.status}</Badge> },
    ],
    fields: [
      { key: 'code', label: 'Kode', type: 'text', hint: 'Huruf, angka, titik, strip. Contoh: LAB-1' },
      { key: 'name', label: 'Nama ruang', type: 'text' },
      { key: 'capacity', label: 'Kapasitas', type: 'number' },
      { key: 'type', label: 'Jenis ruang', type: 'select', options: ['teori', 'lab'], optional: true },
      // Staf Prodi: ruang baru otomatis milik prodinya (ditentukan server). Ruang umum dan penggantian pemilik lewat Staf Akademik atau Admin.
      { key: 'studyProgramId', label: 'Pemilik ruang', type: 'ref', endpoint: '/study-programs', optionLabel: (o) => `${o.code} - ${o.name}`, labelKey: 'studyProgramCode', roles: ['staf_akademik', 'admin'], optional: true, nullable: true, placeholder: 'Umum (semua prodi)', hint: 'Kosongkan untuk ruang umum. Ruang milik prodi hanya diatur Staf Prodi pemilik.' },
      { key: 'status', label: 'Status', type: 'select', options: ['aktif', 'nonaktif'] },
    ],
  },
  kelas: {
    title: 'Kelas ditawarkan', programFilter: true, endpoint: '/class-offerings', writeRoles: ['staf_akademik', 'staf_prodi'], search: false,
    periodFilter: true,
    canEdit: ownProgram,
    columns: [
      { key: 'courseCode', header: 'Kode', mono: true },
      { key: 'courseName', header: 'Mata kuliah' },
      { key: 'studyProgramCode', header: 'Prodi', mono: true, render: (r) => (r.isJoint ? `Gabungan: ${r.programCodes.join(', ')}` : r.studyProgramCode || '-') },
      { key: 'name', header: 'Kelas', mono: true },
      { key: 'lecturerName', header: 'Dosen' },
      { key: 'periodLabel', header: 'Periode' },
      { key: 'quota', header: 'Kuota', num: true },
      { key: 'filled', header: 'Terisi', num: true },
    ],
    // Mata kuliah dan periode ditentukan saat dibuat; yang bisa diubah: dosen, nama kelas, kuota.
    fields: [
      // Staf Prodi hanya ditawari mata kuliah prodinya dan yang umum.
      { key: 'courseId', label: 'Mata kuliah', type: 'ref', endpoint: '/courses', optionLabel: (o) => `${o.code} - ${o.name}`, labelKey: 'courseName', lockOnEdit: true, refParams: (u) => (u.role === 'staf_prodi' && u.studyProgramId ? { studyProgramId: u.studyProgramId } : undefined) },
      { key: 'periodId', label: 'Periode akademik', type: 'ref', endpoint: '/academic-periods', optionLabel: (o) => `${o.academicYear} ${o.semester}${o.status === 'aktif' ? ' (aktif)' : ''}`, labelKey: 'periodLabel', lockOnEdit: true },
      { key: 'lecturerId', label: 'Dosen pengampu', type: 'ref', endpoint: '/lecturers', optionLabel: (o) => o.name, labelKey: 'lecturerName', searchable: true },
      { key: 'name', label: 'Nama kelas', type: 'text', hint: 'Contoh: A' },
      { key: 'quota', label: 'Kuota', type: 'number' },
      // Jenis kelas dan prodi kelas tidak bisa diubah setelah dibuat. Kosong = ikut prodi mata kuliah, lalu prodi dosen.
      { key: 'isJoint', label: 'Jenis kelas', type: 'select', asBool: true, roles: ['staf_akademik'], createOnly: true, options: [{ value: 'false', label: 'Kelas satu prodi' }, { value: 'true', label: 'Gabungan lintas prodi' }], hint: 'Kelas gabungan hanya boleh di ruang umum dan diatur Staf Akademik.' },
      { key: 'studyProgramId', label: 'Program studi kelas', type: 'ref', endpoint: '/study-programs', optionLabel: (o) => `${o.code} - ${o.name}`, roles: ['staf_akademik'], createOnly: true, optional: true, placeholder: 'Ikuti mata kuliah atau dosen', hint: 'Staf Prodi otomatis memakai prodinya sendiri.', showWhen: (form) => form.isJoint !== 'true' },
      { key: 'programIds', label: 'Prodi peserta (minimal 2)', type: 'programs', roles: ['staf_akademik'], showWhen: (form, row) => form.isJoint === 'true' || Boolean(row?.isJoint) },
    ],
  },
  akun: {
    title: 'Akun pengguna', programFilter: true, endpoint: '/users', writeRoles: ['admin'], readRoles: ['admin'], search: true, resetPassword: true,
    listFilters: [
      { param: 'role', label: 'Role', options: Object.entries(ROLE_LABEL).map(([value, label]) => ({ value, label })) },
      { param: 'status', label: 'Status', options: [{ value: 'aktif', label: 'Aktif' }, { value: 'nonaktif', label: 'Nonaktif' }] },
    ],
    columns: [
      { key: 'username', header: 'Username', mono: true },
      { key: 'name', header: 'Nama' },
      { key: 'role', header: 'Role', render: (r) => ROLE_LABEL[r.role] || r.role },
      { key: 'identityNumber', header: 'NRP / NIP', mono: true, render: (r) => r.identityNumber || '-' },
      { key: 'entryYear', header: 'Angkatan', render: (r) => r.entryYear || '-' },
      { key: 'status', header: 'Status', render: (r) => <Badge tone={r.status === 'aktif' ? 'success' : 'neutral'}>{r.status}</Badge> },
    ],
    // Username tidak bisa diubah setelah dibuat. Password hanya saat membuat; setelahnya lewat "Atur ulang password".
    fields: [
      { key: 'username', label: 'Username', type: 'text', hint: 'Huruf kecil, angka, titik, garis bawah, atau strip (3-50).', lockOnEdit: true },
      { key: 'name', label: 'Nama lengkap', type: 'text' },
      { key: 'role', label: 'Role', type: 'select', options: Object.entries(ROLE_LABEL).map(([value, label]) => ({ value, label })), lockForSelf: true, hint: 'Mengubah role mengeluarkan akun itu dari semua sesi.' },
      { key: 'studyProgramId', label: 'Program studi', type: 'ref', endpoint: '/study-programs', optionLabel: (o) => `${o.code} - ${o.name}`, optional: true, nullable: true, hint: 'Wajib untuk Staf Prodi, Dosen, dan Mahasiswa.' },
      { key: 'identityNumber', label: 'NRP / NIP / NIDN', type: 'text', optional: true, nullable: true },
      { key: 'email', label: 'Email', type: 'email', optional: true, nullable: true },
      { key: 'phone', label: 'Telepon', type: 'text', optional: true, nullable: true },
      { key: 'entryYear', label: 'Angkatan (tahun masuk)', type: 'number', optional: true, nullable: true, hint: 'Hanya Mahasiswa. Dipakai menghitung semester dan batas mata kuliah KRS.' },
      { key: 'status', label: 'Status akun', type: 'select', options: [{ value: 'aktif', label: 'Aktif' }, { value: 'nonaktif', label: 'Nonaktif' }], lockForSelf: true, hint: 'Akun nonaktif tidak bisa login dan semua sesinya dicabut.' },
      { key: 'password', label: 'Password awal', type: 'password', createOnly: true, hint: 'Minimal 8 karakter.' },
    ],
  },
};

/** Kotak pilih prodi peserta kelas gabungan. */
function ProgramChecks({ label, value, error, onChange }) {
  const [programs, setPrograms] = useState([]);
  useEffect(() => {
    api('/study-programs?perPage=100').then((res) => setPrograms(res.data)).catch(() => setPrograms([]));
  }, []);
  const toggle = (id) => onChange(value.includes(id) ? value.filter((x) => x !== id) : [...value, id]);

  return (
    <Field label={label} error={error}>
      {programs.map((p) => (
        <label key={p.id} className="t-body-m check-row">
          <input type="checkbox" checked={value.includes(p.id)} onChange={() => toggle(p.id)} />
          {p.code} - {p.name}
        </label>
      ))}
    </Field>
  );
}

function optionList(f) {
  return f.options.map((o) => (typeof o === 'string' ? { value: o, label: o } : o));
}

function emptyForm(fields) {
  return Object.fromEntries(fields.map((f) => [f.key, f.type === 'select' ? optionList(f)[0].value : f.type === 'programs' ? [] : '']));
}

function toPayload(fields, form, isEdit, role, row) {
  const out = {};
  for (const f of fields) {
    if (!visibleTo(f, role)) continue;
    if (f.createOnly && isEdit) continue;
    if (f.lockOnEdit && isEdit && f.type !== 'ref') continue;
    if (f.showWhen && !f.showWhen(form, row)) continue;
    const v = form[f.key];
    if (f.type === 'programs') {
      if (v.length) out[f.key] = v;
      continue;
    }
    if (f.asBool) {
      if (v === 'true') out[f.key] = true;
      continue;
    }
    if (v === '' || v == null) {
      // Saat ubah, kolom opsional yang dikosongkan dikirim null agar benar-benar terhapus.
      if (isEdit && f.nullable) out[f.key] = null;
      continue;
    }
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
  const [programs, setPrograms] = useState([]);
  const showProgramFilter = Boolean(config.programFilter) && ['staf_akademik', 'admin'].includes(user.role);
  useEffect(() => {
    if (showProgramFilter) api('/study-programs?perPage=100').then((res) => setPrograms(res.data)).catch(() => setPrograms([]));
  }, [showProgramFilter]);
  const [periodId, setPeriodId] = useState('');
  const [filters, setFilters] = useState({});
  const [resetting, setResetting] = useState(null); // null | { row, password, error, saving }
  const [headFor, setHeadFor] = useState(null); // program studi yang Kaprodinya sedang diubah
  const canSetHead = Boolean(config.headRoles?.includes(user.role));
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
      for (const [k, v] of Object.entries(filters)) if (v) qs.set(k, v);
      const res = await api(`${config.endpoint}?${qs}`);
      setRows(res.data);
      setMeta(res.meta);
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  }, [config.endpoint, page, query, periodId, filters]);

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
      f.key, f.type === 'datetime-local' ? toLocalInput(row[f.key]) : f.type === 'date' ? (row[f.key] ?? '').slice(0, 10) : (row[f.key] ?? ''),
    ]));
    setEditing({ id: row.id, form, row });
  }

  async function save(e) {
    e.preventDefault();
    setSaving(true);
    setFormErrors({});
    try {
      const body = toPayload(config.fields, editing.form, Boolean(editing.id), user.role, editing.row);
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

  async function submitReset(e) {
    e.preventDefault();
    setResetting((r) => ({ ...r, saving: true, error: '' }));
    try {
      await api(`${config.endpoint}/${resetting.row.id}/password`, { method: 'PUT', body: { password: resetting.password } });
      setResetting(null);
    } catch (err) {
      const msg = err.payload?.error?.details?.password?.[0] || err.message;
      setResetting((r) => ({ ...r, saving: false, error: msg }));
    }
  }

  const columns = canWrite
    ? [...config.columns, {
        key: '_act', header: '',
        render: (r) => (
          <div className="row-actions">
            {(config.canEdit ? config.canEdit(r, user) : true) && (
              <button className="icon-btn" onClick={() => openEdit(r)} aria-label={`Ubah ${r.name || r.courseName || r.code || ''}`}>
                <PencilSimple size={18} />
              </button>
            )}
            {canSetHead && (
              <button className="icon-btn" onClick={() => setHeadFor(r)} aria-label={`Atur Kaprodi ${r.name}`}>
                <UserCircleGear size={18} />
              </button>
            )}
            {config.resetPassword && (
              <button className="icon-btn" onClick={() => setResetting({ row: r, password: '', error: '', saving: false })} aria-label={`Atur ulang password ${r.username}`}>
                <Key size={18} />
              </button>
            )}
          </div>
        ),
      }]
    : config.columns;

  return (
    <>
      <PageHeader
        title={config.title}
        actions={canWrite && <Button icon={Plus} onClick={openCreate}>Tambah</Button>}
      />
      {(config.search || config.periodFilter || config.listFilters) && (
        <Card>
          {config.search && (
            <form className="filter-grid filter-flush" onSubmit={(e) => { e.preventDefault(); setPage(1); setQuery(q.trim()); }}>
              <Input label="Cari" placeholder="Ketik lalu tekan Cari" value={q} onChange={(e) => setQ(e.target.value)} />
              <div className="filter-actions"><Button variant="secondary" type="submit" icon={MagnifyingGlass}>Cari</Button></div>
            </form>
          )}
          {(config.periodFilter || config.listFilters || showProgramFilter) && (
            <div className={`filter-grid filter-flush ${config.search ? 'filter-second' : ''}`}>
              {config.periodFilter && (
                <Select
                  label="Periode"
                  value={periodId}
                  onChange={(e) => { setPage(1); setPeriodId(e.target.value); }}
                  options={[{ value: '', label: 'Semua periode' }, ...periods.map((p) => ({ value: p.id, label: `${p.academicYear} ${p.semester}${p.status === 'aktif' ? ' (aktif)' : ''}` }))]}
                />
              )}
              {showProgramFilter && (
                <Select
                  label="Program studi"
                  value={filters.studyProgramId || ''}
                  onChange={(e) => { setPage(1); setFilters({ ...filters, studyProgramId: e.target.value }); }}
                  options={[{ value: '', label: 'Semua program studi' }, ...programs.map((p) => ({ value: p.id, label: `${p.code} - ${p.name}` }))]}
                />
              )}
              {config.listFilters?.map((f) => (
                <Select
                  key={f.param}
                  label={f.label}
                  value={filters[f.param] || ''}
                  onChange={(e) => { setPage(1); setFilters({ ...filters, [f.param]: e.target.value }); }}
                  options={[{ value: '', label: `Semua ${f.label.toLowerCase()}` }, ...f.options]}
                />
              ))}
            </div>
          )}
        </Card>
      )}
      {error && <Alert>{error}</Alert>}
      <DataTable columns={columns} rows={rows} loading={loading} meta={meta} onPage={setPage} empty={query ? 'Tidak ada data yang cocok.' : 'Belum ada data.'} />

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
            {config.fields.filter((f) => visibleTo(f, user.role) && !(f.createOnly && editing.id) && (!f.showWhen || f.showWhen(editing.form, editing.row))).map((f) => {
              const common = {
                label: f.optional ? `${f.label} (opsional)` : f.label,
                hint: f.hint,
                value: editing.form[f.key],
                error: formErrors[f.key],
                onChange: (e) => setEditing({ ...editing, form: { ...editing.form, [f.key]: e.target.value } }),
              };
              if (f.type === 'select') {
                return (
                  <Select
                    key={f.key} {...common} options={optionList(f)}
                    disabled={Boolean(f.lockForSelf && editing.id === user.id)}
                  />
                );
              }
              if (f.type === 'programs') {
                return (
                  <ProgramChecks
                    key={f.key} label={f.label} value={editing.form[f.key]} error={formErrors[f.key]}
                    onChange={(ids) => setEditing({ ...editing, form: { ...editing.form, [f.key]: ids } })}
                  />
                );
              }
              if (f.type === 'ref') {
                return (
                  <RefSelect
                    key={f.key} {...common} endpoint={f.endpoint} optionLabel={f.optionLabel} searchable={f.searchable}
                    params={f.refParams?.(user)} placeholder={f.placeholder}
                    disabled={Boolean(f.lockOnEdit && editing.id)} currentLabel={editing.row?.[f.labelKey]}
                  />
                );
              }
              return <Input key={f.key} type={f.type} {...common} disabled={Boolean(f.lockOnEdit && editing.id)} autoComplete={f.type === 'password' ? 'new-password' : undefined} />;
            })}
          </form>
        </Modal>
      )}
      {headFor && (
        <HeadModal program={headFor} onClose={() => setHeadFor(null)} onSaved={() => { setHeadFor(null); load(); }} />
      )}
      {resetting && (
        <Modal
          title={`Atur ulang password ${resetting.row.username}`}
          onClose={() => setResetting(null)}
          footer={(
            <>
              <Button variant="secondary" type="button" onClick={() => setResetting(null)}>Batal</Button>
              <Button type="submit" form="reset-form" disabled={resetting.saving}>{resetting.saving ? 'Menyimpan...' : 'Atur ulang'}</Button>
            </>
          )}
        >
          <form id="reset-form" className="form-grid" onSubmit={submitReset} noValidate>
            <Input
              label="Password baru" type="password" autoComplete="new-password"
              hint="Minimal 8 karakter. Semua sesi akun ini akan dicabut."
              value={resetting.password} error={resetting.error}
              onChange={(e) => setResetting({ ...resetting, password: e.target.value })}
            />
          </form>
        </Modal>
      )}
    </>
  );
}
