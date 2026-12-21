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
    <div ref={box} className="bell">
      <button className="icon-btn on-dark" onClick={() => { setOpen(!open); if (!open) load(); }}
        aria-label={unread ? `Notifikasi, ${unread} belum dibaca` : 'Notifikasi'} aria-expanded={open} title="Notifikasi">
        <Bell size={22} />
        {unread > 0 && <span aria-hidden="true" className="bell-badge">{unread > 99 ? '99+' : unread}</span>}
      </button>
      {open && (
        <div role="dialog" aria-label="Notifikasi" className="bell-panel">
          <div className="bell-head">
            <strong className="t-h16">Notifikasi</strong>
            <button className="link-btn t-caption" onClick={readAll} disabled={!unread}>Tandai semua dibaca</button>
          </div>
          <ul className="bell-list">
            {items.length === 0 && <li className="t-body muted bell-foot">Belum ada notifikasi.</li>}
            {items.map((n) => (
              <li key={n.id}>
                <button onClick={() => openItem(n)} className={`notif-item ${n.read ? '' : 'is-unread'}`}>
                  <span className="t-body notif-title">{n.title}</span>
                  <span className="t-caption muted">{n.body}</span>
                  <span className="t-caption muted">{timeAgo(n.createdAt)}</span>
                </button>
              </li>
            ))}
          </ul>
          <div className="bell-foot">
            <Link to="/notifikasi" onClick={() => setOpen(false)} className="link-btn">Lihat semua</Link>
          </div>
        </div>
      )}
    </div>
  );
}
