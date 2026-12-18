import { useEffect, useState } from 'react';
import { Trash } from '@phosphor-icons/react';
import { useSearchParams } from 'react-router-dom';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { ClassComments } from '../components/ClassComments';
import { Alert, Button, Input, PageHeader, Select } from '../components/ui';
import { Textarea } from './recordsShared';

const when = (iso) => new Date(iso).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta', dateStyle: 'medium', timeStyle: 'short' });

/**
 * Forum kelas: Dosen pengampu menulis topik, Dosen dan Mahasiswa peserta berkomentar.
 * Kontrak: /forum/classes, /class-offerings/{id}/forum, /class-forum/{id}, /class-forum/{id}/comments.
 */
export default function ClassForumPage() {
  const { user } = useAuth();
  const isLecturer = user.role === 'dosen';
  const [params, setParams] = useSearchParams();
  const [classes, setClasses] = useState(null);
  const [posts, setPosts] = useState(null);
  const [tick, setTick] = useState(0);
  const [form, setForm] = useState({ title: '', body: '' });
  const [errors, setErrors] = useState({});
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [sending, setSending] = useState(false);

  const classId = params.get('classId') || classes?.items[0]?.id || '';

  useEffect(() => {
    api('/forum/classes').then((res) => setClasses(res.data)).catch((err) => setError(err.message));
  }, []);

  useEffect(() => {
    if (!classId) return;
    api(`/class-offerings/${classId}/forum`)
      .then((res) => { setPosts(res.data); setError(''); })
      .catch((err) => setError(err.message));
  }, [classId, tick]);

  async function create(e) {
    e.preventDefault();
    setSending(true);
    setErrors({});
    try {
      await api(`/class-offerings/${classId}/forum`, { method: 'POST', body: form });
      setForm({ title: '', body: '' });
      setNotice('Topik dibuat. Peserta kelas diberi notifikasi.');
      setTick((t) => t + 1);
    } catch (err) {
      const d = err.payload?.error?.details || {};
      setErrors({ title: d.title?.[0], body: d.body?.[0] });
      if (!d.title && !d.body) setError(err.message);
    }
    setSending(false);
  }

  async function remove(post) {
    if (!window.confirm(`Hapus topik "${post.title}" beserta komentarnya?`)) return;
    try {
      await api(`/class-forum/${post.id}`, { method: 'DELETE' });
      setNotice('Topik dihapus.');
      setTick((t) => t + 1);
    } catch (err) {
      setError(err.message);
    }
  }

  const options = (classes?.items || []).map((c) => ({ value: c.id, label: `${c.courseCode} ${c.courseName} kelas ${c.className} (${c.postCount} topik)` }));

  return (
    <>
      <PageHeader title="Forum kelas" subtitle={classes?.period ? `Periode ${classes.period.label}. Topik dari Dosen pengampu, komentar dari seluruh peserta kelas.` : 'Topik dari Dosen pengampu, komentar dari seluruh peserta kelas.'} />
      {error && <Alert>{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}
      {classes && !classes.period && <Alert tone="info">Belum ada periode aktif.</Alert>}
      {classes?.period && options.length === 0 && <Alert tone="info">{isLecturer ? 'Anda belum mengampu kelas pada periode ini.' : 'Belum ada kelas dengan KRS yang disetujui pada periode ini.'}</Alert>}
      {options.length > 0 && (
        <div style={{ display: 'grid', gap: 16 }}>
          <Select label="Kelas" value={classId} options={options} onChange={(e) => { setPosts(null); setParams({ classId: e.target.value }); }} />
          {isLecturer && (
            <form onSubmit={create} className="panel" style={{ display: 'grid', gap: 8 }}>
              <h2 className="t-h16">Topik baru</h2>
              <Input label="Judul" value={form.title} maxLength={150} error={errors.title} onChange={(e) => setForm({ ...form, title: e.target.value })} />
              <Textarea label="Isi" value={form.body} maxLength={2000} error={errors.body} onChange={(e) => setForm({ ...form, body: e.target.value })} />
              <div><Button type="submit" disabled={sending || !form.title.trim() || !form.body.trim()}>{sending ? 'Menyimpan...' : 'Terbitkan topik'}</Button></div>
            </form>
          )}
          {posts?.length === 0 && <p className="t-caption muted">Belum ada topik di kelas ini.</p>}
          {posts?.map((p) => (
            <article key={p.id} className="panel" style={{ display: 'grid', gap: 8 }}>
              <div>
                <h2 className="t-h16">{p.title}</h2>
                <span className="t-caption muted">{p.authorName} · {when(p.createdAt)} WIB</span>
              </div>
              <div className="t-body" style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}>{p.body}</div>
              <ClassComments path={`/class-forum/${p.id}/comments`} initialCount={p.commentCount} />
              {isLecturer && (
                <div>
                  <button className="icon-btn" onClick={() => remove(p)} aria-label={`Hapus topik ${p.title}`}><Trash size={18} /></button>
                </div>
              )}
            </article>
          ))}
        </div>
      )}
    </>
  );
}
