import { useCallback, useEffect, useState } from 'react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { timeAgo } from './NotificationBell';
import { Alert, Badge, Button, Modal } from './ui';

const DAY = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

function longDate(iso) {
  const d = new Date(`${iso}T00:00:00Z`);
  return `${DAY[d.getUTCDay()]}, ${d.getUTCDate()} ${d.toLocaleString('id-ID', { month: 'long', timeZone: 'UTC' })} ${d.getUTCFullYear()}`;
}

/** Detail satu pertemuan pembelajaran plus kolom komentar (dosen mengabarkan, mahasiswa menanggapi). Teks komentar dirender sebagai teks biasa. */
export default function MeetingModal({ classId, number, onClose }) {
  const { user } = useAuth();
  const [data, setData] = useState(null);
  const [error, setError] = useState('');
  const [body, setBody] = useState('');
  const [sending, setSending] = useState(false);
  const base = `/schedule/learning/${classId}/${number}`;

  const load = useCallback(async () => {
    try {
      const res = await api(base);
      setData(res.data);
      setError('');
    } catch (e) {
      setError(e.status === 404 ? 'Pertemuan ini tidak ditemukan atau Anda tidak terdaftar di kelasnya.' : e.message);
    }
  }, [base]);

  useEffect(() => { load(); }, [load]);

  async function send(e) {
    e.preventDefault();
    if (!body.trim()) return;
    setSending(true);
    try {
      await api(`${base}/comments`, { method: 'POST', body: { body } });
      setBody('');
      await load();
    } catch (err) {
      setError(err.payload?.error?.details?.body?.[0] || err.message);
    } finally {
      setSending(false);
    }
  }

  const m = data?.meeting;
  return (
    <Modal title={m ? `Pertemuan ${m.number}: ${m.courseName}` : 'Detail pertemuan'} onClose={onClose} wide>
      {error && <Alert>{error}</Alert>}
      {m && (
        <>
          {m.cancelled && <Alert tone="warning">Pertemuan ini dibatalkan.</Alert>}
          {m.movedFromDate && <Alert tone="info">Dipindah dari {longDate(m.movedFromDate)}.</Alert>}
          {m.conflictWith?.length > 0 && <Alert tone="warning">Bentrok dengan {m.conflictWith.join(', ')} di KRS Anda.</Alert>}
          {m.examType && <p className="t-body-m">{m.examType.toUpperCase()}</p>}
          <dl className="t-body" style={{ display: 'grid', gridTemplateColumns: 'max-content 1fr', gap: '4px 16px', margin: 0 }}>
            <dt className="muted">Mata kuliah</dt><dd style={{ margin: 0 }}>{m.courseCode} {m.courseName} (kelas {m.className})</dd>
            <dt className="muted">Tanggal</dt><dd style={{ margin: 0 }}>{longDate(m.date)}</dd>
            <dt className="muted">Waktu</dt><dd style={{ margin: 0 }}>{m.startTime} - {m.endTime}</dd>
            <dt className="muted">Ruang</dt><dd style={{ margin: 0 }}>{m.roomCode || '-'}</dd>
            <dt className="muted">Dosen</dt><dd style={{ margin: 0 }}>{m.lecturerName}</dd>
            <dt className="muted">Peserta</dt><dd style={{ margin: 0 }}>{m.participants} mahasiswa</dd>
          </dl>
          <h3 className="t-h16" style={{ margin: '16px 0 8px' }}>Komentar</h3>
          {data.comments.length === 0 && <p className="t-body muted">Belum ada komentar. Dosen bisa mengabarkan halangan atau perubahan di sini.</p>}
          <ul style={{ listStyle: 'none', margin: 0, padding: 0, display: 'grid', gap: 8, maxHeight: 280, overflowY: 'auto' }}>
            {data.comments.map((c) => (
              <li key={c.id} style={{ padding: '8px 12px', borderRadius: 8, background: c.authorRole === 'dosen' ? 'var(--primary-50)' : 'var(--neutral-subtle)' }}>
                <span style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
                  <strong className="t-body-m">{c.authorId === user.id ? 'Anda' : c.authorName}</strong>
                  {c.authorRole === 'dosen' && <Badge tone="info">Dosen</Badge>}
                  <span className="t-caption muted" style={{ marginLeft: 'auto' }}>{timeAgo(c.createdAt)}</span>
                </span>
                <span className="t-body" style={{ display: 'block', whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}>{c.body}</span>
              </li>
            ))}
          </ul>
          <form onSubmit={send} style={{ marginTop: 12, display: 'grid', gap: 8 }}>
            <label className="t-body-m" htmlFor="meeting-comment">Tulis komentar</label>
            <textarea id="meeting-comment" value={body} onChange={(e) => setBody(e.target.value)} maxLength={1000} rows={3}
              placeholder={user.role === 'dosen' ? 'Contoh: Pertemuan ini ditiadakan, materi diganti tugas mandiri.' : 'Tanggapi pengumuman dosen atau tanyakan hal terkait pertemuan ini.'}
              style={{ width: '100%', padding: 8, borderRadius: 6, border: '1px solid var(--neutral-border, #ccc)', font: 'inherit' }} />
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
              <span className="t-caption muted">{body.length}/1000. Semua peserta kelas dapat melihat komentar ini.</span>
              <Button type="submit" disabled={sending || !body.trim()}>{sending ? 'Mengirim...' : 'Kirim'}</Button>
            </div>
          </form>
        </>
      )}
    </Modal>
  );
}
