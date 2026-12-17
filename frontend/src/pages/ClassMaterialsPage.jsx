import { useCallback, useEffect, useState } from 'react';
import { DownloadSimple, PencilSimple, Plus, Trash } from '@phosphor-icons/react';
import { Link, useParams } from 'react-router-dom';
import { api } from '../api';
import { Alert, Badge, Button, Field, Input, Modal, PageHeader, Select } from '../components/ui';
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

function Item({ m, actions }) {
  const [err, setErr] = useState('');
  return (
    <div className="panel">
      <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
        <Badge tone={m.kind === 'tugas' ? 'warning' : 'neutral'}>{m.kind === 'tugas' ? 'Tugas' : 'Materi'}</Badge>
        <h2 className="t-h20" style={{ margin: 0 }}>{m.title}</h2>
      </div>
      <div className="t-caption muted">
        {m.courseCode ? `${m.courseCode} ${m.courseName} kelas ${m.className} · ` : ''}Diposting {wib(m.createdAt)}
        {m.dueAt ? ` · Tenggat ${wib(m.dueAt)} WIB` : ''}
      </div>
      {m.body && <p className="t-body" style={{ whiteSpace: 'pre-wrap' }}>{m.body}</p>}
      {m.url && <p className="t-body"><a href={m.url} target="_blank" rel="noopener noreferrer">{m.url}</a></p>}
      {m.file && (
        <p className="t-body">
          <Button variant="secondary" icon={DownloadSimple} onClick={() => downloadFile(m).then(() => setErr('')).catch((e) => setErr(e.message))}>
            {m.file.name} ({fmtSize(m.file.size)})
          </Button>
        </p>
      )}
      {err && <Alert>{err}</Alert>}
      {actions}
    </div>
  );
}

/** Materi dan tugas satu kelas untuk Dosen pengampu. Kontrak: /class-offerings/{id}/materials, /class-materials/{id}. */
export function ClassMaterialsManagePage() {
  const { classId } = useParams();
  const [info, setInfo] = useState(null);
  const [rows, setRows] = useState([]);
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
    load();
  }, [classId, load]);

  async function save(e) {
    e.preventDefault();
    setForm((f) => ({ ...f, saving: true, error: '', errors: {} }));
    try {
      const body = {
        kind: form.kind, title: form.title.trim(), body: form.body.trim() || null, url: form.url.trim() || null,
        dueAt: form.kind === 'tugas' ? form.dueAt || null : null,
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

  const blank = { kind: 'materi', title: '', body: '', url: '', dueAt: '', file: null, removeFile: false, errors: {}, error: '' };

  return (
    <>
      <PageHeader
        title={info ? `Materi dan tugas ${info.courseCode} kelas ${info.name}` : 'Materi dan tugas'}
        subtitle={info?.courseName}
        actions={<Button icon={Plus} onClick={() => { setNotice(''); setForm(blank); }}>Tambah</Button>}
      />
      <p className="t-body"><Link to="/kelas-saya">Kembali ke Kelas saya</Link></p>
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      {loading && <p className="muted">Memuat…</p>}
      {!loading && rows.length === 0 && !error && <p className="muted">Belum ada materi atau tugas. Hanya teks dan tautan; unggah berkas belum tersedia.</p>}
      {rows.map((m) => (
        <Item key={m.id} m={m} actions={(
          <div className="row-actions">
            <Button variant="secondary" icon={PencilSimple} onClick={() => { setNotice(''); setForm({ ...m, body: m.body || '', url: m.url || '', dueAt: toWibInput(m.dueAt), fileInfo: m.file, file: null, removeFile: false, errors: {}, error: '' }); }}>Ubah</Button>
            <Button variant="secondary" icon={Trash} onClick={() => remove(m)}>Hapus</Button>
          </div>
        )} />
      ))}
      {form && (
        <Modal title={form.id ? 'Ubah' : 'Tambah materi atau tugas'} onClose={() => setForm(null)}
          footer={<><Button variant="secondary" onClick={() => setForm(null)}>Batal</Button><Button disabled={form.saving} onClick={save}>Simpan</Button></>}>
          <form className="form-grid" onSubmit={save}>
            {form.error && <Alert>{form.error}</Alert>}
            <Select label="Jenis" value={form.kind} options={KIND_OPTIONS} onChange={(e) => setForm({ ...form, kind: e.target.value })} />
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
                <label className="t-caption" style={{ display: 'block', marginTop: 4 }}>
                  <input type="checkbox" checked={form.removeFile} onChange={(e) => setForm({ ...form, removeFile: e.target.checked })} />{' '}
                  Hapus berkas saat ini ({form.fileInfo.name})
                </label>
              )}
            </Field>
            {form.kind === 'tugas' && (
              <Input label="Tenggat (WIB)" type="datetime-local" value={form.dueAt} error={form.errors.dueAt} onChange={(e) => setForm({ ...form, dueAt: e.target.value })} />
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

  useEffect(() => {
    api('/materials/mine').then((res) => setData(res.data)).catch((err) => setError(err.message));
  }, []);

  return (
    <>
      <PageHeader title="Materi dan tugas" subtitle={data?.period ? `Periode ${data.period.label}. Dari kelas yang KRS-nya sudah disetujui.` : 'Dari kelas yang KRS-nya sudah disetujui.'} />
      {error && <Alert>{error}</Alert>}
      {!data && !error && <p className="muted">Memuat…</p>}
      {data && !data.period && <p className="muted">Belum ada periode aktif.</p>}
      {data?.period && data.items.length === 0 && <p className="muted">Belum ada materi atau tugas dari dosen.</p>}
      {data?.items.map((m) => <Item key={m.id} m={m} />)}
    </>
  );
}
