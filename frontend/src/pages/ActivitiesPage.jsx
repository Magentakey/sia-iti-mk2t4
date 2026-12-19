import { useCallback, useEffect, useState } from 'react';
import { PencilSimple, Plus, Trash } from '@phosphor-icons/react';
import { api } from '../api';
import EvidenceFile from '../components/EvidenceFile';
import { Alert, Badge, Button, DataTable, Input, Modal, PageHeader, Select } from '../components/ui';
import { fmtDay, firstErrors, GENERIC_STATUS, PrintButton, Textarea, usePaged } from './recordsShared';

const EMPTY = { category: 'lomba', title: '', level: 'kampus', role_name: '', activity_date: '', description: '' };

/** Aktivitas dan prestasi mahasiswa (poin dihitung server). Kontrak: /activities/mine, /activities. */
export function ActivitiesMinePage() {
  const [data, setData] = useState(null);
  const [form, setForm] = useState(null);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const load = useCallback(() => api('/activities/mine').then((r) => setData(r.data)).catch((e) => setError(e.message)), []);
  useEffect(() => { load(); }, [load]);

  async function save(e) {
    e.preventDefault(); setForm((f) => ({ ...f, saving: true, error: '', errors: {} }));
    const { id, errors: _errors, error: _error, saving: _saving, ...body } = form;
    try { await api(id ? `/activities/${id}` : '/activities', { method: id ? 'PUT' : 'POST', body: { ...body, description: body.description || null } }); setForm(null); setNotice('Aktivitas disimpan dan diajukan untuk divalidasi.'); load(); }
    catch (err) { const f = firstErrors(err); setForm((x) => ({ ...x, saving: false, errors: f, error: Object.keys(f).length ? 'Periksa isian yang ditandai.' : err.message })); }
  }
  async function remove(a) { if (window.confirm(`Hapus "${a.title}"?`)) { try { await api(`/activities/${a.id}`, { method: 'DELETE' }); load(); } catch (e) { setError(e.message); } } }

  const required = (data?.requiredCategories || []);
  const cats = Object.entries(data?.categories || {}).map(([value, label]) => ({ value, label: required.some((r) => r.category === value) ? `${label} *` : label }));
  const levels = (data?.levels || []).map((v) => ({ value: v, label: v[0].toUpperCase() + v.slice(1) }));
  const cols = [
    { key: 'title', header: 'Kegiatan' }, { key: 'categoryLabel', header: 'Kategori' }, { key: 'level', header: 'Tingkat' }, { key: 'roleName', header: 'Peran' },
    { key: 'activityDate', header: 'Tanggal', render: (r) => fmtDay(r.activityDate) },
    { key: 'status', header: 'Status', render: (r) => <><Badge tone={GENERIC_STATUS[r.status][1]}>{GENERIC_STATUS[r.status][0]}</Badge>{r.note && <div className="t-caption muted">{r.note}</div>}</> },
    { key: 'points', header: 'Poin', num: true },
    { key: 'file', header: 'Bukti', render: (r) => <EvidenceFile path={`/activities/${r.id}`} file={r.file} canEdit={r.status !== 'disetujui'} onChanged={load} onError={setError} /> },
    { key: '_a', header: '', render: (r) => r.status !== 'disetujui' && (
      <div className="row-actions">
        <button className="icon-btn" aria-label="Ubah" onClick={() => setForm({ id: r.id, category: r.category, title: r.title, level: r.level, role_name: r.roleName, activity_date: r.activityDate, description: r.description || '', errors: {}, error: '' })}><PencilSimple size={18} /></button>
        <button className="icon-btn" aria-label="Hapus" onClick={() => remove(r)}><Trash size={18} /></button>
      </div>) },
  ];
  return (
    <>
      <PageHeader title="Aktivitas dan prestasi" subtitle={data ? `Total poin disetujui ${data.totalPoints} (syarat tugas akhir dan yudisium ${data.minPoints}).` : ''}
        actions={<Button icon={Plus} onClick={() => setForm({ ...EMPTY, errors: {}, error: '' })}>Tambah</Button>} />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      {required.length > 0 && (
        <p className="t-caption muted">
          * Wajib diikuti minimal sekali: {required.map((r) => `${r.label} (${r.done ? 'sudah' : 'belum'})`).join(', ')}.
          Ini hanya pemberitahuan dan tidak menahan pengajuan Anda.
        </p>
      )}
      <DataTable columns={cols} rows={data?.items || []} loading={!data && !error} />
      {form && (
        <Modal title={form.id ? 'Ubah aktivitas' : 'Aktivitas baru'} onClose={() => setForm(null)}
          footer={<><Button variant="secondary" onClick={() => setForm(null)}>Batal</Button><Button disabled={form.saving} onClick={save}>Simpan</Button></>}>
          {form.error && <Alert>{form.error}</Alert>}
          <form className="form-grid" onSubmit={save}>
            <Select label="Kategori" value={form.category} options={cats} error={form.errors.category} onChange={(e) => setForm({ ...form, category: e.target.value })} />
            <Input label="Nama kegiatan" value={form.title} error={form.errors.title} onChange={(e) => setForm({ ...form, title: e.target.value })} />
            <Select label="Tingkat" value={form.level} options={levels} error={form.errors.level} onChange={(e) => setForm({ ...form, level: e.target.value })} />
            <Input label="Peran" value={form.role_name} error={form.errors.role_name} onChange={(e) => setForm({ ...form, role_name: e.target.value })} />
            <Input label="Tanggal" type="date" value={form.activity_date} error={form.errors.activity_date} onChange={(e) => setForm({ ...form, activity_date: e.target.value })} />
            <Textarea label="Keterangan" value={form.description} error={form.errors.description} onChange={(e) => setForm({ ...form, description: e.target.value })} />
            <p className="t-caption muted">Poin ditetapkan sistem setelah divalidasi, dari kategori dan tingkat.</p>
          </form>
        </Modal>
      )}
    </>
  );
}

export function ActivitiesManagePage() {
  const [status, setStatus] = useState('diajukan');
  const [q, setQ] = useState('');
  const { rows, meta, loading, error, setPage, reload } = usePaged('/activities', { status, q });
  const [sel, setSel] = useState(null);
  const [notice, setNotice] = useState('');
  async function act(decision) {
    setSel((s) => ({ ...s, saving: true, error: '' }));
    try { await api(`/activities/${sel.item.id}/decision`, { method: 'POST', body: { decision, note: sel.note.trim() || undefined } }); setSel(null); setNotice('Keputusan tersimpan.'); reload(); }
    catch (err) { const f = firstErrors(err); setSel((s) => ({ ...s, saving: false, error: f.note || err.message })); }
  }
  async function revoke(action) {
    setSel((s) => ({ ...s, saving: true, error: '' }));
    try { await api(`/activities/${sel.item.id}/revoke`, { method: 'POST', body: { action, note: sel.note.trim() } }); setSel(null); setNotice('Persetujuan dibatalkan.'); reload(); }
    catch (err) { const f = firstErrors(err); setSel((s) => ({ ...s, saving: false, error: f.note || err.message })); }
  }
  const cols = [
    { key: 'studentName', header: 'Mahasiswa', render: (r) => `${r.studentIdentity || '-'} ${r.studentName}` },
    { key: 'title', header: 'Kegiatan' }, { key: 'categoryLabel', header: 'Kategori' }, { key: 'level', header: 'Tingkat' },
    { key: 'status', header: 'Status', render: (r) => <Badge tone={GENERIC_STATUS[r.status][1]}>{GENERIC_STATUS[r.status][0]}</Badge> }, { key: 'points', header: 'Poin', num: true },
    { key: '_a', header: '', render: (r) => <Button variant="secondary" onClick={() => setSel({ item: r, note: '', error: '' })}>{r.status === 'diajukan' ? 'Validasi' : r.status === 'disetujui' ? 'Lihat atau batalkan' : 'Lihat'}</Button> },
  ];
  return (
    <>
      <PageHeader title="Validasi aktivitas dan prestasi" subtitle="Poin dihitung otomatis saat disetujui." />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <div className="toolbar toolbar-wide">
        <Select label="Status" value={status} onChange={(e) => setStatus(e.target.value)} options={[{ value: '', label: 'Semua' }, ...['diajukan', 'disetujui', 'ditolak'].map((v) => ({ value: v, label: GENERIC_STATUS[v][0] }))]} />
        <Input label="Cari" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Nama atau NIM" />
      </div>
      <DataTable columns={cols} rows={rows} loading={loading} meta={meta} onPage={setPage} />
      {sel && (
        <Modal title={sel.item.title} onClose={() => setSel(null)}
          footer={sel.item.status === 'diajukan'
            ? <><Button variant="secondary" disabled={sel.saving} onClick={() => act('tolak')}>Tolak</Button><Button disabled={sel.saving} onClick={() => act('setuju')}>Setujui</Button></>
            : sel.item.status === 'disetujui' && <><Button variant="secondary" disabled={sel.saving} onClick={() => revoke('tolak')}>Batalkan dan tolak</Button><Button disabled={sel.saving} onClick={() => revoke('kembalikan')}>Kembalikan ke diajukan</Button></>}>
          {sel.error && <Alert>{sel.error}</Alert>}
          <p>{sel.item.studentName} · {sel.item.categoryLabel} · {sel.item.level} · {sel.item.roleName} · {fmtDay(sel.item.activityDate)}</p>
          {sel.item.description && <p>{sel.item.description}</p>}
          <EvidenceFile path={`/activities/${sel.item.id}`} file={sel.item.file} onError={(m) => setSel((x) => ({ ...x, error: m }))} />
          {sel.item.status === 'diajukan' && <Textarea label="Catatan (wajib bila menolak)" value={sel.note} onChange={(e) => setSel({ ...sel, note: e.target.value })} />}
          {sel.item.status === 'disetujui' && <Textarea label="Alasan pembatalan (wajib; poin direset dan mahasiswa diberi tahu)" value={sel.note} onChange={(e) => setSel({ ...sel, note: e.target.value })} />}
        </Modal>
      )}
    </>
  );
}

/** SKPI. Kontrak: GET /skpi/mine. Cetak lewat browser. */
export function SkpiPage() {
  const [d, setD] = useState(null);
  const [error, setError] = useState('');
  useEffect(() => { api('/skpi/mine').then((r) => setD(r.data)).catch((e) => setError(e.message)); }, []);
  return (
    <>
      <PageHeader title="SKPI" subtitle="Surat Keterangan Pendamping Ijazah: rekap aktivitas yang sudah divalidasi." actions={d && <PrintButton />} />
      {error && <Alert>{error}</Alert>}
      {d && (
        <div className="sheet">
          <h1 className="t-h20">SURAT KETERANGAN PENDAMPING IJAZAH (SKPI)</h1>
          <p className="ident">Nama: {d.student.name}<br />NIM: {d.student.identity || '-'}<br />Program studi: {d.student.program || '-'}<br />Angkatan: {d.student.entryYear || '-'}
            {d.finalProjectTitle && <><br />Judul tugas akhir: {d.finalProjectTitle}</>}</p>
          {d.groups.length === 0 && <p>Belum ada aktivitas yang divalidasi.</p>}
          {d.groups.map((g) => (
            <div key={g.category}>
              <h2 className="t-h16">{g.label} ({g.points} poin)</h2>
              <table><thead><tr><th>Kegiatan</th><th>Tingkat</th><th>Peran</th><th>Tanggal</th><th>Poin</th></tr></thead>
                <tbody>{g.items.map((a) => <tr key={a.id}><td>{a.title}</td><td>{a.level}</td><td>{a.roleName}</td><td>{fmtDay(a.activityDate)}</td><td>{a.points}</td></tr>)}</tbody></table>
            </div>
          ))}
          <p><strong>Total poin: {d.totalPoints}</strong> (minimal {d.minPoints})</p>
        </div>
      )}
    </>
  );
}
