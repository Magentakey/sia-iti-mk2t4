import { useCallback, useEffect, useRef, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Bell } from '@phosphor-icons/react';
import { api } from '../api';

const POLL_MS = 60000;

/** Waktu relatif singkat untuk daftar notifikasi. */
export function timeAgo(iso) {
  if (!iso) return '';
  const diff = Math.max(0, Date.now() - new Date(iso).getTime());
  const m = Math.floor(diff / 60000);
  if (m < 1) return 'baru saja';
  if (m < 60) return `${m} menit lalu`;
  const h = Math.floor(m / 60);
  if (h < 24) return `${h} jam lalu`;
  return new Date(iso).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
}

/** Lonceng di topbar: jumlah belum dibaca dan daftar terbaru. Diperbarui tiap menit dan saat dibuka. */
export default function NotificationBell() {
  const navigate = useNavigate();
  const [open, setOpen] = useState(false);
  const [unread, setUnread] = useState(0);
  const [items, setItems] = useState([]);
  const box = useRef(null);

  const load = useCallback(async () => {
    try {
      const res = await api('/notifications?limit=8');
      setUnread(res.data.unread);
      setItems(res.data.items);
    } catch {
      /* jaringan putus: biarkan tampilan terakhir */
    }
  }, []);

  useEffect(() => {
    load();
    const t = setInterval(() => { if (!document.hidden) load(); }, POLL_MS);
    return () => clearInterval(t);
  }, [load]);

  useEffect(() => {
    if (!open) return undefined;
    const onDown = (e) => { if (box.current && !box.current.contains(e.target)) setOpen(false); };
    const onKey = (e) => { if (e.key === 'Escape') setOpen(false); };
    document.addEventListener('mousedown', onDown);
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('mousedown', onDown);
      document.removeEventListener('keydown', onKey);
    };
  }, [open]);

  async function openItem(n) {
    setOpen(false);
    if (!n.read) {
      await api(`/notifications/${n.id}/read`, { method: 'POST' }).catch(() => {});
      load();
    }
    if (n.url) navigate(n.url);
  }

  async function readAll() {
    await api('/notifications/read-all', { method: 'POST' }).catch(() => {});
    load();
  }

  return (
    <div ref={box} style={{ position: 'relative' }}>
      <button className="icon-btn on-dark" onClick={() => { setOpen(!open); if (!open) load(); }}
        aria-label={unread ? `Notifikasi, ${unread} belum dibaca` : 'Notifikasi'} aria-expanded={open} title="Notifikasi">
        <Bell size={22} />
        {unread > 0 && (
          <span aria-hidden="true" className="t-caption" style={{ position: 'absolute', top: -2, right: -2, minWidth: 18, height: 18, padding: '0 4px', borderRadius: 9, background: 'var(--danger)', color: '#fff', fontSize: 11, lineHeight: '18px', textAlign: 'center' }}>
            {unread > 99 ? '99+' : unread}
          </span>
        )}
      </button>
      {open && (
        <div role="dialog" aria-label="Notifikasi" style={{ position: 'absolute', right: 0, top: 40, width: 360, maxWidth: '90vw', background: '#fff', color: 'var(--neutral-text, #1c1b1f)', borderRadius: 8, boxShadow: '0 8px 24px rgba(0,0,0,.2)', zIndex: 50 }}>
          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', padding: '12px 16px', borderBottom: '1px solid var(--neutral-border, #e0e0e0)' }}>
            <strong className="t-h16">Notifikasi</strong>
            <button className="t-caption" onClick={readAll} disabled={!unread} style={{ background: 'none', border: 0, color: 'var(--primary-500)', cursor: unread ? 'pointer' : 'default', opacity: unread ? 1 : 0.5 }}>Tandai semua dibaca</button>
          </div>
          <ul style={{ listStyle: 'none', margin: 0, padding: 0, maxHeight: 380, overflowY: 'auto' }}>
            {items.length === 0 && <li className="t-body muted" style={{ padding: 16 }}>Belum ada notifikasi.</li>}
            {items.map((n) => (
              <li key={n.id}>
                <button onClick={() => openItem(n)} style={{ display: 'block', width: '100%', textAlign: 'left', padding: '10px 16px', border: 0, borderBottom: '1px solid var(--neutral-border, #eee)', background: n.read ? '#fff' : 'var(--primary-50)', cursor: 'pointer' }}>
                  <span className="t-body-m" style={{ display: 'block', fontWeight: n.read ? 400 : 600 }}>{n.title}</span>
                  <span className="t-caption muted" style={{ display: 'block' }}>{n.body}</span>
                  <span className="t-caption muted">{timeAgo(n.createdAt)}</span>
                </button>
              </li>
            ))}
          </ul>
          <div style={{ padding: 10, textAlign: 'center' }}>
            <Link to="/notifikasi" onClick={() => setOpen(false)} className="t-body-m">Lihat semua</Link>
          </div>
        </div>
      )}
    </div>
  );
}
