import { useCallback, useEffect, useState } from 'react';
import { BookOpen, ClipboardText, DownloadSimple, PencilSimple, Plus, Trash } from '@phosphor-icons/react';
import { useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { api } from '../api';
import { AssignmentSubmissions } from '../components/AssignmentSubmissions';
import { ClassComments } from '../components/ClassComments';
import { Alert, Badge, Button, Card, EmptyState, Field, Input, Modal, PageHeader, Select, Skeleton } from '../components/ui';
import { firstErrors, Textarea } from './recordsShared';

const KIND_OPTIONS = [{ value: 'materi', label: 'Materi' }, { value: 'tugas', label: 'Tugas' }];

const FILE_ACCEPT = '.pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.zip,.txt,.png,.jpg,.jpeg';
const MAX_FILE_BYTES = 5 * 1024 * 1024;
const fmtSize = (b) => (b >= 1024 * 1024 ? `${(b / 1024 / 1024).toFixed(1)} MB` : `${Math.max(1, Math.round(b / 1024))} KB`);

/** Unduh lampiran lewat permintaan berotorisasi (tautan biasa tidak membawa token), lalu simpan sebagai berkas. */
async function downloadFile(m) {
  const blob = await api(`/class-materials/${m.id}/file`, { as: 'blob' });
  const href = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = href;
  a.download = m.file.name;
  document.body.appendChild(a);
  a.click();
  a.remove();
  URL.revokeObjectURL(href);
}

const wib = (iso) => (iso ? new Date(iso).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta', dateStyle: 'medium', timeStyle: 'short' }) : '');
/** Nilai untuk input datetime-local dalam jam WIB (server membaca tanpa offset sebagai WIB). */
const toWibInput = (iso) => (iso ? new Date(iso).toLocaleString('sv-SE', { timeZone: 'Asia/Jakarta' }).replace(' ', 'T').slice(0, 16) : '');

const MEETING_OPTIONS = [{ value: '', label: 'Semua pertemuan' }, ...Array.from({ length: 16 }, (_, i) => ({ value: String(i + 1), label: `Pertemuan ${i + 1}` }))];
const FILTER_KINDS = [{ value: '', label: 'Materi dan tugas' }, ...KIND_OPTIONS];

/**
 * Filter pertemuan, jenis, dan kelas yang tersimpan di alamat. Bila pertemuan dan jenis dipilih (dan kelasnya
 * diketahui), alamatnya menjadi rute per pertemuan: {root}/{kelas}/pertemuan/{no}/{materi|tugas}.
 */
function useFilters(root, basePath, fixedClassId) {
  const params = useParams();
  const [search] = useSearchParams();
  const navigate = useNavigate();
  const current = {
    classId: fixedClassId || params.classId || search.get('kelas') || '',
    no: params.no || search.get('pertemuan') || '',
    jenis: params.jenis || search.get('jenis') || '',
  };
  function change(patch) {
    const next = { ...current, ...patch };
    if (next.classId && next.no && next.jenis) {
      navigate(`${root}/${next.classId}/pertemuan/${next.no}/${next.jenis}`);
      return;
    }
    const q = new URLSearchParams();
    if (!fixedClassId && next.classId) q.set('kelas', next.classId);
    if (next.no) q.set('pertemuan', next.no);
    if (next.jenis) q.set('jenis', next.jenis);
    navigate(q.size ? `${basePath}?${q}` : basePath);
  }
  const match = (m) => (!current.classId || m.classId === current.classId)
    && (!current.no || String(m.meetingNumber) === current.no)
    && (!current.jenis || m.kind === current.jenis);
  return { ...current, change, match };
}

function Filters({ filters, classes }) {
  return (
    <div className="filter-grid">
      {classes && <Select label="Kelas" value={filters.classId} options={[{ value: '', label: 'Semua kelas' }, ...classes]} onChange={(e) => filters.change({ classId: e.target.value })} />}
      <Select label="Pertemuan" value={filters.no} options={MEETING_OPTIONS} onChange={(e) => filters.change({ no: e.target.value })} />
      <Select label="Jenis" value={filters.jenis} options={FILTER_KINDS} onChange={(e) => filters.change({ jenis: e.target.value })} />
    </div>
  );
}

function Item({ m, actions, manage }) {
  const [err, setErr] = useState('');
  const task = m.kind === 'tugas';
  const [openedAt] = useState(() => Date.now());
  const overdue = task && m.dueAt && new Date(m.dueAt).getTime() < openedAt;
  return (
    <Card>
      <div className={`material ${task ? 'is-task' : ''}`}>
        <span className="material-icon" aria-hidden="true">{task ? <ClipboardText size={24} /> : <BookOpen size={24} />}</span>
        <div className="material-main">
          <div className="item-head">
            <h2 className="t-h16">{m.title}</h2>
            <Badge tone={task ? 'warning' : 'info'}>{task ? 'Tugas' : 'Materi'}</Badge>
          </div>
          <div className="t-caption muted">
            {m.meetingNumber ? `Pertemuan ${m.meetingNumber}` : 'Belum terkait pertemuan'}
            {m.courseCode ? ` · ${m.courseCode} ${m.courseName} kelas ${m.className}` : ''} · Diposting {wib(m.createdAt)}
          </div>
        </div>
      </div>
      {task && m.dueAt && (
        <div className="material-due"><Badge tone={overdue ? 'danger' : 'success'}>{overdue ? 'Tenggat lewat' : 'Masih dibuka'}</Badge><span className="t-body-m">{wib(m.dueAt)} WIB</span></div>
      )}
      {m.body && <p className="t-body pre-wrap">{m.body}</p>}
      {(m.url || m.file) && (
        <div className="material-attach">
          {m.file && (
            <Button variant="secondary" icon={DownloadSimple} onClick={() => downloadFile(m).then(() => setErr('')).catch((e) => setErr(e.message))}>
              {m.file.name} ({fmtSize(m.file.size)})
            </Button>
          )}
          {m.url && <a className="t-body material-link" href={m.url} target="_blank" rel="noopener noreferrer">{m.url}</a>}
        </div>
      )}
      {err && <Alert>{err}</Alert>}
      {task && <AssignmentSubmissions task={m} manage={manage} />}
      <ClassComments itemId={m.id} initialCount={m.commentCount} />
      {actions && <div className="material-foot">{actions}</div>}
    </Card>
  );
}

/** Materi dan tugas satu kelas untuk Dosen pengampu. Kontrak: /class-offerings/{id}/materials, /class-materials/{id}. */
export function ClassMaterialsManagePage() {
  const { classId } = useParams();
  const filters = useFilters('/kelas-saya', `/kelas-saya/${classId}/materi`, classId);
  const [info, setInfo] = useState(null);
  const [rows, setRows] = useState([]);
  const [meetings, setMeetings] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [form, setForm] = useState(null);

  const load = useCallback(() => {
    api(`/class-offerings/${classId}/materials`)
      .then((res) => { setRows(res.data); setError(''); })
      .catch((err) => setError(err.message))
      .finally(() => setLoading(false));
  }, [classId]);

  useEffect(() => {
    api(`/class-offerings/${classId}`).then((res) => setInfo(res.data)).catch(() => {});
    // Sekaligus membuat pertemuan 1-16 dari jadwal bila belum ada.
    api(`/class-offerings/${classId}/meetings`).then((res) => setMeetings(res.data.meetings)).catch((err) => setError(err.message));
    load();
  }, [classId, load]);

  async function save(e) {
    e.preventDefault();
    setForm((f) => ({ ...f, saving: true, error: '', errors: {} }));
    try {
      const body = {
        meetingId: form.meetingId || null, kind: form.kind, title: form.title.trim(), body: form.body.trim() || null, url: form.url.trim() || null,
        dueAt: form.kind === 'tugas' ? form.dueAt || null : null,
        allowLate: form.kind === 'tugas' && Boolean(form.allowLate),
        weight: form.kind === 'tugas' ? Number(form.weight) || 0 : null,
      };
      const saved = await api(form.id ? `/class-materials/${form.id}` : `/class-offerings/${classId}/materials`, { method: form.id ? 'PUT' : 'POST', body });
      const id = saved.data.id;
      try {
        if (form.file) {
          const data = new FormData();
          data.append('file', form.file);
          await api(`/class-materials/${id}/file`, { method: 'POST', body: data });
        } else if (form.removeFile && form.id) {
          await api(`/class-materials/${id}/file`, { method: 'DELETE' });
        }
      } catch (fileErr) {
        // Materinya sudah tersimpan; hanya berkasnya yang gagal.
        setForm(null); setNotice(''); setError(`Tersimpan, tetapi berkas gagal: ${fileErr.message}`); load();
        return;
      }
      setForm(null); setNotice('Tersimpan. Mahasiswa peserta diberi tahu.'); setError(''); load();
    } catch (err) {
      const errors = firstErrors(err);
      setForm((f) => ({ ...f, saving: false, errors, error: Object.keys(errors).length ? 'Periksa isian yang ditandai.' : err.message }));
    }
  }

  async function remove(m) {
    if (!window.confirm(`Hapus "${m.title}"?`)) return;
    try { await api(`/class-materials/${m.id}`, { method: 'DELETE' }); setNotice('Dihapus.'); load(); } catch (err) { setNotice(''); setError(err.message); }
  }

  const blank = { meetingId: '', kind: 'materi', title: '', body: '', url: '', dueAt: '', allowLate: false, weight: '', file: null, removeFile: false, errors: {}, error: '' };

  return (
    <>
      <PageHeader
        title={info ? `Materi dan tugas ${info.courseCode} kelas ${info.name}` : 'Materi dan tugas'}
        subtitle={info?.courseName}
        breadcrumb={[{ label: 'Beranda', to: '/' }, { label: 'Kelas saya', to: '/kelas-saya' }, { label: 'Materi dan tugas' }]}
        actions={<Button icon={Plus} disabled={meetings.length === 0} onClick={() => { setNotice(''); setForm({ ...blank, meetingId: meetings.find((x) => String(x.number) === filters.no)?.id || '', kind: filters.jenis || 'materi' }); }}>Tambah</Button>}
      />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      {loading && <Card><Skeleton width="50%" /><br /><Skeleton width="80%" /></Card>}
      {!loading && meetings.length === 0 && (
        <EmptyState title="Kelas ini belum punya pertemuan">Materi dan tugas baru bisa ditambah setelah jadwalnya ada.</EmptyState>
      )}
      {!loading && meetings.length > 0 && rows.length === 0 && !error && <EmptyState title="Belum ada materi atau tugas" />}
      <Card><Filters filters={filters} /></Card>
      {!loading && rows.length > 0 && !rows.some(filters.match) && <EmptyState title="Tidak ada yang cocok dengan filter" />}
      {rows.filter(filters.match).map((m) => (
        <Item key={m.id} m={m} manage actions={(
          <div className="row-actions">
            <Button variant="secondary" icon={PencilSimple} onClick={() => { setNotice(''); setForm({ ...m, meetingId: m.meetingId || '', body: m.body || '', url: m.url || '', dueAt: toWibInput(m.dueAt), fileInfo: m.file, file: null, removeFile: false, errors: {}, error: '' }); }}>Ubah</Button>
            <Button variant="secondary" icon={Trash} onClick={() => remove(m)}>Hapus</Button>
          </div>
        )} />
      ))}
      {form && (
        <Modal title={form.id ? 'Ubah' : 'Tambah materi atau tugas'} onClose={() => setForm(null)}
          footer={<><Button variant="secondary" onClick={() => setForm(null)}>Batal</Button><Button disabled={form.saving} onClick={save}>Simpan</Button></>}>
          <form className="form-grid" onSubmit={save}>
            {form.error && <Alert>{form.error}</Alert>}
            <Select label="Pertemuan" value={form.meetingId} error={form.errors.meetingId}
              options={[{ value: '', label: 'Pilih pertemuan' }, ...meetings.map((x) => ({ value: x.id, label: `Pertemuan ${x.number} · ${x.date}` }))]}
              onChange={(e) => setForm({ ...form, meetingId: e.target.value })} />
            <Select label="Jenis" value={form.kind} options={KIND_OPTIONS} disabled={Boolean(form.id)} onChange={(e) => setForm({ ...form, kind: e.target.value })} />
            <Input label="Judul" value={form.title} error={form.errors.title} onChange={(e) => setForm({ ...form, title: e.target.value })} />
            <Textarea label="Keterangan" value={form.body} error={form.errors.body} maxLength={5000} onChange={(e) => setForm({ ...form, body: e.target.value })} />
            <Input label="Tautan (https)" placeholder="https://" value={form.url} error={form.errors.url} onChange={(e) => setForm({ ...form, url: e.target.value })} />
            <Field label="Berkas (opsional, maksimal 5 MB)" error={form.errors.file} hint="PDF, Word, PowerPoint, Excel, ZIP, teks, atau gambar PNG/JPG.">
              <input type="file" accept={FILE_ACCEPT} onChange={(e) => {
                const f = e.target.files?.[0] || null;
                if (f && f.size > MAX_FILE_BYTES) {
                  setForm({ ...form, file: null, errors: { ...form.errors, file: 'Ukuran berkas maksimal 5 MB.' } }); e.target.value = '';
                  return;
                }
                setForm({ ...form, file: f, removeFile: false, errors: { ...form.errors, file: undefined } });
              }} />
              {form.id && form.fileInfo && !form.file && (
                <label className="t-caption check-line">
                  <input type="checkbox" checked={form.removeFile} onChange={(e) => setForm({ ...form, removeFile: e.target.checked })} />{' '}
                  Hapus berkas saat ini ({form.fileInfo.name})
                </label>
              )}
            </Field>
            {form.kind === 'tugas' && (
              <Input label="Tenggat (WIB)" type="datetime-local" value={form.dueAt} error={form.errors.dueAt} onChange={(e) => setForm({ ...form, dueAt: e.target.value })} />
            )}
            {form.kind === 'tugas' && (
              <label className="t-body">
                Bobot tugas (0-10){' '}
                <input className="input weight-input" type="number" min="0" max="10" step="1" placeholder="0 = tidak dinilai" value={form.weight ?? ''} onChange={(e) => setForm({ ...form, weight: e.target.value })} />
                <span className="t-caption muted block">
                  {Number(form.weight) > 0 ? 'Tugas ini masuk perhitungan nilai komponen tugas.' : 'Bobot 0: tugas ini tidak masuk perhitungan nilai komponen tugas.'}
                </span>
              </label>
            )}
            {form.kind === 'tugas' && (
              <label className="t-body">
                <input type="checkbox" checked={Boolean(form.allowLate)} onChange={(e) => setForm({ ...form, allowLate: e.target.checked })} />{' '}
                Boleh terlambat (diberi tanda)
              </label>
            )}
          </form>
        </Modal>
      )}
    </>
  );
}

/** Materi dan tugas dari kelas milik Mahasiswa pada periode aktif. Kontrak: GET /materials/mine. */
export function ClassMaterialsMinePage() {
  const [data, setData] = useState(null);
  const [error, setError] = useState('');
  const filters = useFilters('/materi-kelas', '/materi-kelas');

  useEffect(() => {
    api('/materials/mine').then((res) => setData(res.data)).catch((err) => setError(err.message));
  }, []);

  return (
    <>
      <PageHeader title="Materi dan tugas" subtitle={data?.period ? `Periode ${data.period.label}. Dari kelas yang KRS-nya sudah disetujui.` : 'Dari kelas yang KRS-nya sudah disetujui.'} />
      {error && <Alert>{error}</Alert>}
      {!data && !error && <Card><Skeleton width="50%" /><br /><Skeleton width="80%" /></Card>}
      {data && !data.period && <EmptyState title="Belum ada periode aktif" />}
      {data?.period && data.items.length === 0 && <EmptyState title="Belum ada materi atau tugas dari dosen" />}
      {data?.items.length > 0 && (
        <Card>
          <Filters filters={filters} classes={[...new Map(data.items.map((m) => [m.classId, { value: m.classId, label: `${m.courseCode} ${m.courseName} kelas ${m.className}` }])).values()]} />
        </Card>
      )}
      {data?.items.length > 0 && !data.items.some(filters.match) && <EmptyState title="Tidak ada yang cocok dengan filter" />}
      {data?.items.filter(filters.match).map((m) => <Item key={m.id} m={m} />)}
    </>
  );
}
