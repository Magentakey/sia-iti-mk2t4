import { useState } from 'react';
import { PencilSimple, Plus, Trash } from '@phosphor-icons/react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { Alert, Button, Input, Modal, PageHeader, Select } from '../components/ui';
import { ROLE_LABEL } from '../layout/nav';
import { fmtDate, firstErrors, Textarea, usePaged } from './recordsShared';

const MANAGE = ['staf_akademik', 'admin', 'pimpinan'];
const AUDIENCE = [{ value: 'semua', label: 'Semua pengguna' }, ...Object.entries(ROLE_LABEL).map(([value, label]) => ({ value, label }))];

/** Pengumuman kampus. Kontrak: /announcements. Penerbit baru memberi notifikasi ke sasaran. */
export default function AnnouncementsPage() {
  const { user } = useAuth();
  const canManage = MANAGE.includes(user.role);
  const [q, setQ] = useState('');
  const { rows, meta, loading, error, setPage, reload } = usePaged('/announcements', { q }, 5);
  const [form, setForm] = useState(null);
  const [notice, setNotice] = useState('');

  async function save(e) {
    e.preventDefault();
    setForm((f) => ({ ...f, saving: true, error: '', errors: {} }));
    try {
      const body = { title: form.title.trim(), body: form.body.trim(), audience: form.audience };
      await api(form.id ? `/announcements/${form.id}` : '/announcements', { method: form.id ? 'PUT' : 'POST', body });
      setForm(null); setNotice('Pengumuman disimpan.'); reload();
    } catch (err) {
      const errors = firstErrors(err);
      setForm((f) => ({ ...f, saving: false, errors, error: Object.keys(errors).length ? 'Periksa isian yang ditandai.' : err.message }));
    }
  }

  async function remove(a) {
    if (!window.confirm(`Hapus pengumuman "${a.title}"?`)) return;
    try { await api(`/announcements/${a.id}`, { method: 'DELETE' }); setNotice('Pengumuman dihapus.'); reload(); } catch (err) { setNotice(''); alert(err.message); }
  }

  return (
    <>
      <PageHeader title="Pengumuman" subtitle="Informasi resmi kampus untuk Anda."
        actions={canManage && <Button icon={Plus} onClick={() => setForm({ title: '', body: '', audience: 'semua', errors: {}, error: '' })}>Buat pengumuman</Button>} />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      <div className="toolbar"><Input label="Cari" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Judul atau isi" /></div>
      {loading && <p className="muted">Memuat…</p>}
      {!loading && rows.length === 0 && <p className="muted">Belum ada pengumuman.</p>}
      {rows.map((a) => (
        <div className="panel" key={a.id}>
          <h2 className="t-h20">{a.title}</h2>
          <div className="t-caption muted">{a.authorName} · {fmtDate(a.createdAt)} · untuk {a.audience === 'semua' ? 'semua pengguna' : ROLE_LABEL[a.audience]}</div>
          <p className="t-body" style={{ whiteSpace: 'pre-wrap' }}>{a.body}</p>
          {a.canEdit && canManage && (
            <div className="row-actions">
              <Button variant="secondary" icon={PencilSimple} onClick={() => setForm({ ...a, errors: {}, error: '' })}>Ubah</Button>
              <Button variant="secondary" icon={Trash} onClick={() => remove(a)}>Hapus</Button>
            </div>
          )}
        </div>
      ))}
      {meta && meta.totalPages > 1 && (
        <div className="row-actions">
          <Button variant="secondary" disabled={meta.page <= 1} onClick={() => setPage(meta.page - 1)}>Sebelumnya</Button>
          <span className="t-caption muted">Halaman {meta.page} dari {meta.totalPages}</span>
          <Button variant="secondary" disabled={meta.page >= meta.totalPages} onClick={() => setPage(meta.page + 1)}>Berikutnya</Button>
        </div>
      )}
      {form && (
        <Modal title={form.id ? 'Ubah pengumuman' : 'Pengumuman baru'} onClose={() => setForm(null)}
          footer={<><Button variant="secondary" onClick={() => setForm(null)}>Batal</Button><Button disabled={form.saving} onClick={save}>Simpan</Button></>}>
          <form className="form-grid" onSubmit={save}>
            {form.error && <Alert>{form.error}</Alert>}
            <Input label="Judul" value={form.title} error={form.errors.title} onChange={(e) => setForm({ ...form, title: e.target.value })} />
            <Select label="Sasaran" value={form.audience} options={AUDIENCE} onChange={(e) => setForm({ ...form, audience: e.target.value })} />
            <Textarea label="Isi" value={form.body} error={form.errors.body} onChange={(e) => setForm({ ...form, body: e.target.value })} />
          </form>
        </Modal>
      )}
    </>
  );
}
