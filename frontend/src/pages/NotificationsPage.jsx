import { useCallback, useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { api } from '../api';
import { timeAgo } from '../components/NotificationBell';
import { Alert, Badge, Button, EmptyState, PageHeader, Skeleton } from '../components/ui';

const KIND = { krs: 'KRS', nilai: 'Nilai', tagihan: 'Tagihan', kalender: 'Kalender', pembelajaran: 'Kuliah', komentar: 'Komentar', umum: 'Info', pengumuman: 'Pengumuman', surat: 'Surat', konsultasi: 'Konsultasi', status: 'Status semester', biodata: 'Biodata', aktivitas: 'Aktivitas', kegiatan: 'Kegiatan', tugas_akhir: 'Tugas akhir', yudisium: 'Yudisium' };

export default function NotificationsPage() {
  const navigate = useNavigate();
  const [items, setItems] = useState([]);
  const [unread, setUnread] = useState(0);
  const [onlyUnread, setOnlyUnread] = useState(false);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await api(`/notifications?limit=100${onlyUnread ? '&unread=1' : ''}`);
      setItems(res.data.items);
      setUnread(res.data.unread);
      setError('');
    } catch (e) {
      setError(e.message);
    } finally {
      setLoading(false);
    }
  }, [onlyUnread]);

  useEffect(() => { load(); }, [load]);

  async function open(n) {
    if (!n.read) await api(`/notifications/${n.id}/read`, { method: 'POST' }).catch(() => {});
    if (n.url) navigate(n.url); else load();
  }

  async function readAll() {
    await api('/notifications/read-all', { method: 'POST' }).catch(() => {});
    load();
  }

  return (
    <>
      <PageHeader title="Notifikasi" subtitle={`${unread} belum dibaca. Pemberitahuan juga dikirim ke email akun Anda.`}
        actions={<>
          <Button variant="secondary" onClick={() => setOnlyUnread(!onlyUnread)}>{onlyUnread ? 'Tampilkan semua' : 'Hanya belum dibaca'}</Button>
          <Button onClick={readAll} disabled={!unread}>Tandai semua dibaca</Button>
        </>} />
      {error && <Alert>{error}</Alert>}
      {loading && items.length === 0 && <div className="notif-list">{[0, 1, 2].map((i) => <div key={i} className="notif-item"><Skeleton width="40%" /></div>)}</div>}
      {!loading && items.length === 0 && <EmptyState title={onlyUnread ? 'Tidak ada notifikasi yang belum dibaca' : 'Belum ada notifikasi'} />}
      <ul className="notif-list">
        {items.map((n) => (
          <li key={n.id}>
            <button onClick={() => open(n)} className={`notif-item ${n.read ? '' : 'is-unread'}`}>
              <span className="notif-row">
                <Badge tone={n.read ? 'neutral' : 'info'}>{KIND[n.kind] || 'Info'}</Badge>
                <strong className="t-body notif-title">{n.title}</strong>
                <span className="t-caption muted notif-time">{timeAgo(n.createdAt)}</span>
              </span>
              <span className="t-body muted notif-body">{n.body}</span>
            </button>
          </li>
        ))}
      </ul>
    </>
  );
}
