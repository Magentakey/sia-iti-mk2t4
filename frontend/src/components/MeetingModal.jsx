import { useCallback, useEffect, useState } from 'react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { timeAgo } from './NotificationBell';
import RoomRequestOfferModal from './RoomRequestOfferModal';
import { Alert, Badge, Button, Modal } from './ui';
import { endAfter } from '../pages/scheduleShared';

const DAY = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

function longDate(iso) {
  const d = new Date(`${iso}T00:00:00Z`);
  return `${DAY[d.getUTCDay()]}, ${d.getUTCDate()} ${d.toLocaleString('id-ID', { month: 'long', timeZone: 'UTC' })} ${d.getUTCFullYear()}`;
}

/** Detail satu pertemuan pembelajaran plus kolom komentar (dosen mengabarkan, mahasiswa menanggapi). Teks komentar dirender sebagai teks biasa. */
export default function MeetingModal({ classId, number, onClose, onChanged }) {
  const { user } = useAuth();
  const [data, setData] = useState(null);
  const [error, setError] = useState('');
  const [body, setBody] = useState('');
  const [sending, setSending] = useState(false);
  const [move, setMove] = useState(null); // { id, roomId, rooms, date, startTime, endTime, topic, reason, minutes, saving, error }
  const [notice, setNotice] = useState('');
  const [offer, setOffer] = useState(null); // { room, reason }: tawaran mengajukan ruang yang tidak cocok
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

  // Dosen pengampu memindahkan pertemuan langsung dari kalender (PATCH /class-meetings/{id}, aturan sama dengan halaman presensi).
  async function startMove() {
    setError('');
    try {
      const res = await api(`/class-offerings/${classId}/meetings`);
      const row = res.data.meetings.find((x) => x.number === number);
      if (!row) { setError('Pertemuan belum terbentuk. Buka halaman presensi kelas ini terlebih dahulu.'); return; }
      // Hanya ruang yang boleh dipakai kelas ini: ruang umum, ruang prodinya, atau ruang pinjaman yang disetujui.
      const rooms = await api(`/rooms?classId=${classId}&perPage=100`).then((r) => r.data).catch(() => []);
      setMove({ id: row.id, roomId: row.roomId || '', rooms, date: row.date, startTime: row.startTime, endTime: row.endTime, topic: row.topic || '', reason: '', minutes: res.data.defaultMinutes, saving: false, error: '' });
    } catch (err) { setError(err.message); }
  }

  async function submitMove(e) {
    e.preventDefault();
    setMove((v) => ({ ...v, saving: true, error: '' }));
    try {
      const res = await api(`/class-meetings/${move.id}`, {
        method: 'PATCH',
        body: { date: move.date, startTime: move.startTime, endTime: move.endTime, roomId: move.roomId || null, topic: move.topic || null, reason: move.reason.trim() || null },
      });
      setMove(null);
      setNotice((res.data.studentConflicts > 0 ? `Jadwal diubah. ${res.data.studentConflicts} mahasiswa bentrok dengan kelas lain; mereka sudah diberi tahu.` : 'Jadwal diubah.') + (res.data.holiday ? ` Catatan: tanggal itu libur (${res.data.holiday}).` : ''));
      await load();
      onChanged?.();
    } catch (err) {
      const d = err.payload?.error?.details;
      const text = (d && Object.values(d).map((v) => v[0]).join(' ')) || err.message;
      setMove((v) => ({ ...v, saving: false, error: text }));
      const room = move.rooms.find((o) => o.id === move.roomId);
      if (d?.roomId && room?.needsRequest && ['dosen', 'staf_akademik', 'staf_prodi'].includes(user.role)) setOffer({ room, reason: d.roomId[0] });
    }
  }

  const m = data?.meeting;
  return (
    <Modal title={m ? `Pertemuan ${m.number}: ${m.courseName}` : 'Detail pertemuan'} onClose={onClose} wide>
      {error && <Alert>{error}</Alert>}
      {m && (
        <>
          {notice && <Alert tone="success">{notice}</Alert>}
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
          {user.role === 'dosen' && !move && <div style={{ marginTop: 12 }}><Button variant="secondary" onClick={startMove}>Ganti hari / ruang</Button></div>}
          {move && (
            <form onSubmit={submitMove} style={{ marginTop: 12, display: 'grid', gap: 8 }}>
              <h3 className="t-h16" style={{ margin: 0 }}>Ganti hari atau ruang pertemuan {m.number}</h3>
              {move.error && <Alert>{move.error}</Alert>}
              <label className="field"><span className="t-label">Tanggal baru{move.date ? ` (${longDate(move.date)})` : ''}</span>
                <input className="input" type="date" required value={move.date} onChange={(e) => setMove({ ...move, date: e.target.value })} />
              </label>
              <label className="field"><span className="t-label">Mulai</span>
                <input className="input" type="time" required value={move.startTime} onChange={(e) => setMove({ ...move, startTime: e.target.value, endTime: endAfter(e.target.value, move.minutes) || move.endTime })} />
              </label>
              <label className="field"><span className="t-label">Selesai</span>
                <input className="input" type="time" required value={move.endTime} onChange={(e) => setMove({ ...move, endTime: e.target.value })} />
              </label>
              <label className="field"><span className="t-label">Ruang</span>
                <select className="input" value={move.roomId} onChange={(e) => setMove({ ...move, roomId: e.target.value })}>
                  {!move.rooms.some((o) => o.id === move.roomId) && <option value={move.roomId}>{move.roomId ? 'Ruang saat ini' : 'Belum ada ruang'}</option>}
                  {move.rooms.map((o) => <option key={o.id} value={o.id}>{o.code} ({o.capacity}){o.studyProgramCode ? ` · ${o.studyProgramCode}` : ' · umum'}{o.type === 'lab' ? ' · lab' : ''}{o.needsRequest ? ' · perlu diajukan' : ''}</option>)}
                </select>
              </label>
              <label className="field"><span className="t-label">Alasan (wajib bila presensi sudah tercatat, presensinya akan dihapus)</span>
                <input className="input" minLength={5} maxLength={500} value={move.reason} onChange={(e) => setMove({ ...move, reason: e.target.value })} />
              </label>
              <span className="t-caption muted">Daftar ruang hanya ruang umum dan ruang prodi Anda. Bila bentrok, pesan menyebut kelas dan jamnya. Mahasiswa mendapat pemberitahuan bila jadwal berubah. Pertemuan lain tidak ikut bergeser.</span>
              <div style={{ display: 'flex', gap: 8 }}>
                <Button type="submit" disabled={move.saving}>{move.saving ? 'Menyimpan...' : 'Simpan jadwal'}</Button>
                <Button type="button" variant="secondary" onClick={() => setMove(null)}>Batal</Button>
              </div>
            </form>
          )}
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
      {offer && m && (
        <RoomRequestOfferModal
          room={offer.room} reason={offer.reason} onClose={() => setOffer(null)}
          defaults={{ meetingId: move.id, title: `Kuliah ${m.courseCode} kelas ${m.className} pertemuan ${m.number}`, date: move.date, startTime: move.startTime, endTime: move.endTime, participants: Math.min(m.participants || 0, offer.room.capacity) }}
          onDone={(msg) => { setOffer(null); setMove(null); setNotice(msg); }}
        />
      )}
    </Modal>
  );
}
