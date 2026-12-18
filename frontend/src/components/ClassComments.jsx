import { useState } from 'react';
import { api } from '../api';
import { Alert, Badge, Button } from './ui';
import { Textarea } from '../pages/recordsShared';

const when = (iso) => new Date(iso).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta', dateStyle: 'medium', timeStyle: 'short' });

/** Kolom komentar satu materi, tugas, atau topik forum. Kontrak: /class-materials/{id}/comments (bawaan) atau path lain yang sebentuk. */
export function ClassComments({ itemId, initialCount, path }) {
  const [open, setOpen] = useState(false);
  const [list, setList] = useState(null);
  const [body, setBody] = useState('');
  const [error, setError] = useState('');
  const [sending, setSending] = useState(false);
  const url = path || `/class-materials/${itemId}/comments`;

  const load = () => api(url).then((res) => { setList(res.data); setError(''); }).catch((e) => setError(e.message));

  function toggle() {
    if (!open) load();
    setOpen(!open);
  }

  async function send(e) {
    e.preventDefault();
    setSending(true);
    try {
      await api(url, { method: 'POST', body: { body } });
      setBody('');
      await load();
    } catch (err) {
      setError(err.payload?.error?.details?.body?.[0] || err.message);
    }
    setSending(false);
  }

  return (
    <div>
      <Button variant="secondary" onClick={toggle} aria-expanded={open}>Komentar ({list ? list.length : initialCount})</Button>
      {open && (
        <div style={{ display: 'grid', gap: 8, marginTop: 8 }}>
          {error && <Alert>{error}</Alert>}
          {list?.length === 0 && <p className="t-caption muted">Belum ada komentar.</p>}
          {list?.map((c) => (
            <div key={c.id}>
              <strong className="t-body-m">{c.authorName}</strong> {c.authorRole === 'dosen' && <Badge tone="info">Dosen</Badge>} <span className="t-caption muted">{when(c.createdAt)} WIB</span>
              <div className="t-body" style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}>{c.body}</div>
            </div>
          ))}
          <form onSubmit={send} style={{ display: 'grid', gap: 8 }}>
            <Textarea label="Tulis komentar" value={body} maxLength={1000} onChange={(e) => setBody(e.target.value)} />
            <div><Button type="submit" disabled={sending || !body.trim()}>{sending ? 'Mengirim...' : 'Kirim'}</Button></div>
          </form>
        </div>
      )}
    </div>
  );
}
