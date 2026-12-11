import { useCallback, useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { api } from '../api';
import { timeAgo } from '../components/NotificationBell';
import { Alert, Badge, Button, PageHeader } from '../components/ui';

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
      {!loading && items.length === 0 && <p className="t-body muted">Belum ada notifikasi.</p>}
      <ul style={{ listStyle: 'none', margin: 0, padding: 0, display: 'grid', gap: 'var(--space-8)' }}>
        {items.map((n) => (
          <li key={n.id}>
            <button onClick={() => open(n)} style={{ width: '100%', textAlign: 'left', padding: 'var(--space-12) var(--space-16)', border: '1px solid var(--neutral-border, #e0e0e0)', borderRadius: 8, background: n.read ? '#fff' : 'var(--primary-50)', cursor: 'pointer' }}>
              <span style={{ display: 'flex', gap: 'var(--space-8)', alignItems: 'center' }}>
                <Badge tone={n.read ? 'neutral' : 'info'}>{KIND[n.kind] || 'Info'}</Badge>
                <strong className="t-body-m" style={{ fontWeight: n.read ? 400 : 600 }}>{n.title}</strong>
                <span className="t-caption muted" style={{ marginLeft: 'auto' }}>{timeAgo(n.createdAt)}</span>
              </span>
              <span className="t-body muted" style={{ display: 'block', marginTop: 4 }}>{n.body}</span>
            </button>
          </li>
        ))}
      </ul>
    </>
  );
}
