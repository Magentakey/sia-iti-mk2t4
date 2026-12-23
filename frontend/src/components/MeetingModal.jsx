import { useCallback, useEffect, useState } from 'react';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { timeAgo } from './NotificationBell';
import RoomRequestOfferModal from './RoomRequestOfferModal';
import { Alert, Badge, Button, EmptyState, Field, Input, Modal, Select, Skeleton } from './ui';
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
  const roomOptions = move && [
    ...(move.rooms.some((o) => o.id === move.roomId) ? [] : [{ value: move.roomId, label: move.roomId ? 'Ruang saat ini' : 'Belum ada ruang' }]),
    ...move.rooms.map((o) => ({ value: o.id, label: `${o.code} (${o.capacity})${o.studyProgramCode ? ` · ${o.studyProgramCode}` : ' · umum'}${o.type === 'lab' ? ' · lab' : ''}${o.needsRequest ? ' · perlu diajukan' : ''}` })),
  ];
  const info = m && [
    ['Mata kuliah', `${m.courseCode} ${m.courseName} (kelas ${m.className})`],
    ['Tanggal', longDate(m.date)],
    ['Waktu', `${m.startTime} - ${m.endTime}`],
    ['Ruang', m.roomCode || '-'],
    ['Dosen', m.lecturerName],
    ['Peserta', `${m.participants} mahasiswa`],
  ];
  return (
    <Modal title={m ? `Pertemuan ${m.number}: ${m.courseName}` : 'Detail pertemuan'} onClose={onClose} wide>
      {error && <Alert>{error}</Alert>}
      {!m && !error && <div className="stack"><Skeleton width="40%" /><Skeleton width="70%" /><Skeleton width="55%" /></div>}
      {m && (
        <div className="stack-lg">
          <div>
            {notice && <Alert tone="success">{notice}</Alert>}
            {m.cancelled && <Alert tone="warning">Pertemuan ini dibatalkan.</Alert>}
            {m.movedFromDate && <Alert tone="info">Dipindah dari {longDate(m.movedFromDate)}.</Alert>}
            {m.conflictWith?.length > 0 && <Alert tone="warning">Bentrok dengan {m.conflictWith.join(', ')} di KRS Anda.</Alert>}
            {m.examType && <p className="meeting-exam"><Badge tone="info">{m.examType.toUpperCase()}</Badge></p>}
            <dl className="kv-grid t-body">
              {info.map(([label, value]) => <div key={label}><dt className="t-caption muted">{label}</dt><dd>{value}</dd></div>)}
            </dl>
          </div>
          {user.role === 'dosen' && !move && <div><Button variant="secondary" onClick={startMove}>Ganti hari / ruang</Button></div>}
          {move && (
            <form onSubmit={submitMove} className="stack-lg meeting-section">
              <h3 className="t-h16">Ganti hari atau ruang pertemuan {m.number}</h3>
              {move.error && <Alert>{move.error}</Alert>}
              <div className="form-cols">
                <Input label="Tanggal baru" type="date" required value={move.date} hint={move.date ? longDate(move.date) : undefined} onChange={(e) => setMove({ ...move, date: e.target.value })} />
                <Select label="Ruang" value={move.roomId} options={roomOptions} onChange={(e) => setMove({ ...move, roomId: e.target.value })} />
                <Input label="Mulai" type="time" required value={move.startTime} onChange={(e) => setMove({ ...move, startTime: e.target.value, endTime: endAfter(e.target.value, move.minutes) || move.endTime })} />
                <Input label="Selesai" type="time" required value={move.endTime} onChange={(e) => setMove({ ...move, endTime: e.target.value })} />
              </div>
              <Input label="Alasan" hint="Wajib bila presensi sudah tercatat; presensinya akan dihapus." minLength={5} maxLength={500} value={move.reason} onChange={(e) => setMove({ ...move, reason: e.target.value })} />
              <span className="t-caption muted">Daftar ruang hanya ruang umum dan ruang prodi Anda. Bila bentrok, pesan menyebut kelas dan jamnya. Mahasiswa mendapat pemberitahuan bila jadwal berubah. Pertemuan lain tidak ikut bergeser.</span>
              <div className="row-actions">
                <Button type="submit" disabled={move.saving}>{move.saving ? 'Menyimpan...' : 'Simpan jadwal'}</Button>
                <Button type="button" variant="secondary" onClick={() => setMove(null)}>Batal</Button>
              </div>
            </form>
          )}
          <section className="stack meeting-section">
            <h3 className="t-h16">Komentar</h3>
            {data.comments.length === 0 && <EmptyState title="Belum ada komentar">Dosen bisa mengabarkan halangan atau perubahan di sini.</EmptyState>}
            {data.comments.length > 0 && (
              <ul className="comment-list">
                {data.comments.map((c) => (
                  <li key={c.id} className={`comment-item ${c.authorRole === 'dosen' ? 'is-lecturer' : ''}`}>
                    <span className="item-head">
                      <strong className="t-body-m">{c.authorId === user.id ? 'Anda' : c.authorName}</strong>
                      {c.authorRole === 'dosen' && <Badge tone="info">Dosen</Badge>}
                      <span className="t-caption muted push-end">{timeAgo(c.createdAt)}</span>
                    </span>
                    <span className="t-body block pre-wrap">{c.body}</span>
                  </li>
                ))}
              </ul>
            )}
            <form onSubmit={send} className="stack">
              <Field label="Tulis komentar" id="meeting-comment" hint={`${body.length}/1000. Semua peserta kelas dapat melihat komentar ini.`}>
                <textarea id="meeting-comment" className="textarea" value={body} onChange={(e) => setBody(e.target.value)} maxLength={1000} rows={3}
                  placeholder={user.role === 'dosen' ? 'Contoh: Pertemuan ini ditiadakan, materi diganti tugas mandiri.' : 'Tanggapi pengumuman dosen atau tanyakan hal terkait pertemuan ini.'} />
              </Field>
              <div className="right"><Button type="submit" variant={move ? 'secondary' : 'primary'} disabled={sending || !body.trim()}>{sending ? 'Mengirim...' : 'Kirim'}</Button></div>
            </form>
          </section>
        </div>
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
