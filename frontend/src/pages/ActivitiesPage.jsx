import { useCallback, useEffect, useState } from 'react';
import { PencilSimple, Plus, Trash } from '@phosphor-icons/react';
import { api } from '../api';
import EvidenceFiles from '../components/EvidenceFiles';
import { Alert, Badge, Button, Card, DataTable, Input, Modal, PageHeader, Select, Skeleton, StatTile } from '../components/ui';
import { useAuth } from '../auth/AuthContext';
import { fmtDay, firstErrors, GENERIC_STATUS, PrintButton, Textarea, usePaged } from './recordsShared';

const EMPTY = { category: 'organisasi', title: '', level: 'kampus', role_name: '', activity_date: '', description: '', lecturer_id: '' };
const LECTURER_STATUS = { menunggu: ['Menunggu dosen', 'warning'], dikonfirmasi: ['Dosen setuju', 'success'], ditolak: ['Dosen menolak', 'danger'] };

/** Pengajuan SKKM mahasiswa (poin dihitung server dari katalog jenis dan tingkat). Kontrak: /activities/mine, /activities/lecturers. */
export function ActivitiesMinePage() {
  const [data, setData] = useState(null);
  const [form, setForm] = useState(null);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const load = useCallback(() => api('/activities/mine').then((r) => setData(r.data)).catch((e) => setError(e.message)), []);
  useEffect(() => { load(); }, [load]);
  const [lecturers, setLecturers] = useState([]);
  useEffect(() => { api('/activities/lecturers').then((r) => setLecturers(r.data)).catch(() => setLecturers([])); }, []);

  async function save(e) {
    e.preventDefault(); setForm((f) => ({ ...f, saving: true, error: '', errors: {} }));
    const { id, errors: _errors, error: _error, saving: _saving, ...body } = form;
    try { await api(id ? `/activities/${id}` : '/activities', { method: id ? 'PUT' : 'POST', body: { ...body, description: body.description || null, lecturer_id: body.lecturer_id || null } }); setForm(null); setNotice('Aktivitas disimpan dan diajukan untuk divalidasi.'); load(); }
    catch (err) { const f = firstErrors(err); setForm((x) => ({ ...x, saving: false, errors: f, error: Object.keys(f).length ? 'Periksa isian yang ditandai.' : err.message })); }
  }
  async function remove(a) { if (window.confirm(`Hapus "${a.title}"?`)) { try { await api(`/activities/${a.id}`, { method: 'DELETE' }); load(); } catch (e) { setError(e.message); } } }

  const required = (data?.requiredCategories || []);
  const kinds = data?.kinds || [];
  const kind = kinds.find((k) => k.key === form?.category);
  const cats = kinds.map((k) => ({ value: k.key, label: `${k.label}${k.required ? ' *' : ''}${k.lecturerRequired ? ' (butuh dosen)' : ''}` }));
  const lecturerOptions = [{ value: '', label: kind?.lecturerRequired ? 'Pilih dosen' : 'Tidak ada' }, ...lecturers.map((l) => ({ value: l.id, label: l.name }))];
  const levels = (data?.levels || []).map((v) => ({ value: v, label: v[0].toUpperCase() + v.slice(1) }));
  const cols = [
    { key: 'title', header: 'Kegiatan' }, { key: 'categoryLabel', header: 'Kategori' }, { key: 'level', header: 'Tingkat' }, { key: 'roleName', header: 'Peran' },
    { key: 'activityDate', header: 'Tanggal', render: (r) => fmtDay(r.activityDate) },
    { key: 'status', header: 'Status', render: (r) => <><Badge tone={GENERIC_STATUS[r.status][1]}>{GENERIC_STATUS[r.status][0]}</Badge>{r.note && <div className="t-caption muted">{r.note}</div>}</> },
    { key: 'lecturerName', header: 'Dosen terkait', render: (r) => (r.lecturerName ? <>{r.lecturerName}<div><Badge tone={LECTURER_STATUS[r.lecturerStatus]?.[1]}>{LECTURER_STATUS[r.lecturerStatus]?.[0]}</Badge></div>{r.lecturerNote && <div className="t-caption muted">{r.lecturerNote}</div>}</> : '-') },
    { key: 'points', header: 'Poin', num: true },
    { key: 'files', header: 'Bukti (maks. 3)', render: (r) => <EvidenceFiles path={`/activities/${r.id}`} files={r.files} canEdit={r.status !== 'disetujui'} onChanged={load} onError={setError} /> },
    { key: '_a', header: '', render: (r) => r.status !== 'disetujui' && (
      <div className="row-actions">
        <button className="icon-btn" aria-label="Ubah" onClick={() => setForm({ id: r.id, category: r.category, title: r.title, level: r.level, role_name: r.roleName, activity_date: r.activityDate, description: r.description || '', lecturer_id: r.lecturerId || '', errors: {}, error: '' })}><PencilSimple size={18} /></button>
        <button className="icon-btn" aria-label="Hapus" onClick={() => remove(r)}><Trash size={18} /></button>
      </div>) },
  ];
  return (
    <>
      <PageHeader title="SKKM: aktivitas dan prestasi" subtitle={data ? `Total poin disetujui ${data.totalPoints} (syarat tugas akhir dan yudisium ${data.minPoints}).` : ''}
        actions={<Button icon={Plus} onClick={() => setForm({ ...EMPTY, errors: {}, error: '' })}>Tambah</Button>} />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      {!data && !error && <Card><Skeleton width="100%" height={96} /></Card>}
      {data && (
        <>
          <div className="stat-grid">
            <StatTile label="Poin disetujui" value={data.totalPoints} hint={`Minimal ${data.minPoints} poin`} />
            <StatTile label="Kekurangan" value={Math.max(data.remainingPoints, 0)} hint={data.remainingPoints > 0 ? 'Poin lagi' : 'Syarat poin terpenuhi'} />
            <StatTile label="Menunggu validasi" value={data.pendingCount} hint={data.pendingCount > 0 ? `Sampai ${data.pendingPoints} poin bila disetujui` : 'Tidak ada pengajuan menunggu'} />
          </div>
          <Card title="Progres poin">
            <div className="progress" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={data.percent} aria-label="Progres poin SKKM">
              <div className={`progress-bar ${data.remainingPoints > 0 ? '' : 'is-done'}`} style={{ width: `${data.percent}%` }} />
            </div>
            {required.length > 0 && (
              <p className="t-caption muted">
                * Wajib diikuti minimal sekali: {required.map((r) => `${r.label} (${r.done ? 'sudah' : 'belum'})`).join(', ')}.
                Ini hanya pemberitahuan dan tidak menahan pengajuan Anda.
              </p>
            )}
            {kinds.length > 0 && (
              <p className="t-caption muted">
                Poin per jenis: {kinds.filter((k) => k.earned > 0).map((k) => `${k.label} ${k.earned}${k.maxPoints ? `/${k.maxPoints}` : ''}`).join(', ') || 'belum ada'}.
              </p>
            )}
          </Card>
        </>
      )}
      <DataTable columns={cols} rows={data?.items || []} loading={!data && !error} empty="Belum ada aktivitas. Pilih Tambah untuk mengajukan." />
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
            <Select label={kind?.lecturerRequired ? 'Dosen terkait (wajib)' : 'Dosen terkait (opsional)'} value={form.lecturer_id} options={lecturerOptions} error={form.errors.lecturer_id}
              hint="Dosen pendamping lomba atau pembimbing kegiatan. Dosen hanya mengonfirmasi, tidak memberi poin." onChange={(e) => setForm({ ...form, lecturer_id: e.target.value })} />
            <Textarea label="Keterangan" value={form.description} error={form.errors.description} onChange={(e) => setForm({ ...form, description: e.target.value })} />
            <p className="t-caption muted">Poin ditetapkan sistem setelah divalidasi Staf PKA, dari jenis kegiatan dan tingkat. Tanggal kegiatan tidak boleh sebelum tahun angkatan. Setelah disimpan, unggah 1 sampai 3 berkas bukti (sertifikat, foto kegiatan, surat tugas) di kolom Bukti; tanpa bukti pengajuan tidak bisa dikonfirmasi dosen atau disetujui.</p>
          </form>
        </Modal>
      )}
    </>
  );
}

function ActivityFacts({ item }) {
  const facts = [['Mahasiswa', item.studentName], ['Jenis', item.categoryLabel], ['Tingkat', item.level], ['Peran', item.roleName], ['Tanggal', fmtDay(item.activityDate)]];
  return (
    <dl className="kv-grid">
      {facts.map(([label, value]) => <div key={label}><dt className="t-caption muted">{label}</dt><dd>{value || '-'}</dd></div>)}
    </dl>
  );
}

/** Validasi SKKM: hanya Staf PKA yang memutuskan; Staf Akademik dan Staf Prodi (prodinya) memantau. */
export function ActivitiesManagePage() {
  const { user } = useAuth();
  const canDecide = user.role === 'staf_pka';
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
    { key: 'lecturerName', header: 'Dosen terkait', render: (r) => (r.lecturerName ? `${r.lecturerName} (${LECTURER_STATUS[r.lecturerStatus]?.[0] || '-'})` : '-') },
    { key: 'status', header: 'Status', render: (r) => <Badge tone={GENERIC_STATUS[r.status][1]}>{GENERIC_STATUS[r.status][0]}</Badge> }, { key: 'points', header: 'Poin', num: true },
    { key: '_a', header: '', render: (r) => <Button variant="secondary" onClick={() => setSel({ item: r, note: '', error: '' })}>{!canDecide ? 'Lihat' : r.status === 'diajukan' ? 'Validasi' : r.status === 'disetujui' ? 'Lihat atau batalkan' : 'Lihat'}</Button> },
  ];
  return (
    <>
      <PageHeader title={canDecide ? 'Validasi SKKM' : 'Pantau SKKM'} subtitle={canDecide ? 'Poin dihitung otomatis saat disetujui. Jenis yang butuh dosen terkait baru bisa disetujui setelah dosen mengonfirmasi.' : 'Hanya Staf PKA yang memvalidasi pengajuan SKKM.'} />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <Card>
        <div className="filter-grid filter-flush">
          <Select label="Status" value={status} onChange={(e) => setStatus(e.target.value)} options={[{ value: '', label: 'Semua' }, ...['diajukan', 'disetujui', 'ditolak'].map((v) => ({ value: v, label: GENERIC_STATUS[v][0] }))]} />
          <Input label="Cari" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Nama atau NIM" />
        </div>
      </Card>
      <DataTable columns={cols} rows={rows} loading={loading} meta={meta} onPage={setPage} empty="Tidak ada pengajuan yang cocok." />
      {sel && (
        <Modal title={sel.item.title} onClose={() => setSel(null)}
          footer={!canDecide ? null : sel.item.status === 'diajukan'
            ? <><Button variant="secondary" disabled={sel.saving} onClick={() => act('tolak')}>Tolak</Button><Button disabled={sel.saving} onClick={() => act('setuju')}>Setujui</Button></>
            : sel.item.status === 'disetujui' && <><Button variant="secondary" disabled={sel.saving} onClick={() => revoke('tolak')}>Batalkan dan tolak</Button><Button disabled={sel.saving} onClick={() => revoke('kembalikan')}>Kembalikan ke diajukan</Button></>}>
          <div className="form-grid">
          {sel.error && <Alert>{sel.error}</Alert>}
          <ActivityFacts item={sel.item} />
          {sel.item.description && <p>{sel.item.description}</p>}
          {sel.item.lecturerName && <p>Dosen terkait: {sel.item.lecturerName} ({LECTURER_STATUS[sel.item.lecturerStatus]?.[0]}){sel.item.lecturerNote ? `: ${sel.item.lecturerNote}` : ''}</p>}
          <EvidenceFiles path={`/activities/${sel.item.id}`} files={sel.item.files} onError={(m) => setSel((x) => ({ ...x, error: m }))} />
          {canDecide && sel.item.status === 'diajukan' && <Textarea label="Catatan (wajib bila menolak)" value={sel.note} onChange={(e) => setSel({ ...sel, note: e.target.value })} />}
          {canDecide && sel.item.status === 'disetujui' && <Textarea label="Alasan pembatalan (wajib; poin direset dan mahasiswa diberi tahu)" value={sel.note} onChange={(e) => setSel({ ...sel, note: e.target.value })} />}
          </div>
        </Modal>
      )}
    </>
  );
}

/** Dosen terkait mengonfirmasi atau menolak kegiatan SKKM mahasiswa (tidak memberi poin). Kontrak: /activities/assigned, /activities/{id}/confirm. */
export function ActivitiesLecturerPage() {
  const [rows, setRows] = useState(null);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [sel, setSel] = useState(null);
  const load = useCallback(() => api('/activities/assigned').then((r) => setRows(r.data)).catch((e) => setError(e.message)), []);
  useEffect(() => { load(); }, [load]);
  async function act(decision) {
    setSel((s) => ({ ...s, saving: true, error: '' }));
    try { await api(`/activities/${sel.item.id}/confirm`, { method: 'POST', body: { decision, note: sel.note.trim() || undefined } }); setSel(null); setNotice('Tanggapan tersimpan.'); load(); }
    catch (err) { const f = firstErrors(err); setSel((s) => ({ ...s, saving: false, error: f.note || err.message })); }
  }
  const cols = [
    { key: 'studentName', header: 'Mahasiswa', render: (r) => `${r.studentIdentity || '-'} ${r.studentName}` },
    { key: 'title', header: 'Kegiatan' }, { key: 'categoryLabel', header: 'Jenis' }, { key: 'level', header: 'Tingkat' },
    { key: 'activityDate', header: 'Tanggal', render: (r) => fmtDay(r.activityDate) },
    { key: 'lecturerStatus', header: 'Tanggapan Anda', render: (r) => <Badge tone={LECTURER_STATUS[r.lecturerStatus]?.[1]}>{LECTURER_STATUS[r.lecturerStatus]?.[0]}</Badge> },
    { key: '_a', header: '', render: (r) => <Button variant="secondary" onClick={() => setSel({ item: r, note: '', error: '' })}>{r.status === 'diajukan' && r.lecturerStatus === 'menunggu' ? 'Tanggapi' : 'Lihat'}</Button> },
  ];
  const open = sel && sel.item.status === 'diajukan' && sel.item.lecturerStatus === 'menunggu';
  return (
    <>
      <PageHeader title="Konfirmasi kegiatan SKKM" subtitle="Mahasiswa menunjuk Anda sebagai dosen pendamping atau pembimbing kegiatan. Anda hanya mengonfirmasi; poin ditetapkan Staf PKA." />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <DataTable columns={cols} rows={rows || []} loading={!rows && !error} empty="Belum ada kegiatan yang menunjuk Anda." />
      {sel && (
        <Modal title={sel.item.title} onClose={() => setSel(null)}
          footer={open && <><Button variant="secondary" disabled={sel.saving} onClick={() => act('tolak')}>Tolak</Button><Button disabled={sel.saving} onClick={() => act('setuju')}>Konfirmasi</Button></>}>
          <div className="form-grid">
          {sel.error && <Alert>{sel.error}</Alert>}
          <ActivityFacts item={sel.item} />
          {sel.item.description && <p>{sel.item.description}</p>}
          <EvidenceFiles path={`/activities/${sel.item.id}`} files={sel.item.files} onError={(m) => setSel((x) => ({ ...x, error: m }))} />
          {open && <Textarea label="Catatan (wajib bila menolak)" value={sel.note} onChange={(e) => setSel({ ...sel, note: e.target.value })} />}
          {sel.item.lecturerNote && <p className="t-caption muted">Catatan Anda: {sel.item.lecturerNote}</p>}
          </div>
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
