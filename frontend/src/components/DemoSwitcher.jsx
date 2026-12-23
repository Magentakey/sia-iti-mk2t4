import { useEffect, useRef, useState } from 'react';
import { UserSwitch } from '@phosphor-icons/react';
import { api } from '../api';
import { ROLE_LABEL } from '../layout/nav';

/*
 * FITUR SEMENTARA UNTUK DEMO (docs/demo-switch.md): pindah akun tanpa login ulang.
 * Hanya tampil bila server menyalakannya dan akun yang login adalah akun demo; selain itu tidak merender apa pun.
 * Menghapus fitur ini: hapus berkas ini dan satu baris <DemoSwitcher /> di AppShell.
 */
export default function DemoSwitcher() {
  const [accounts, setAccounts] = useState(null);
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const box = useRef(null);

  useEffect(() => {
    let alive = true;
    api('/demo/accounts').then((r) => { if (alive) setAccounts(r.data); }).catch(() => { /* 404: fitur mati atau bukan akun demo */ });
    return () => { alive = false; };
  }, []);

  useEffect(() => {
    if (!open) return undefined;
    const onDown = (e) => { if (box.current && !box.current.contains(e.target)) setOpen(false); };
    const onKey = (e) => { if (e.key === 'Escape') setOpen(false); };
    document.addEventListener('mousedown', onDown);
    document.addEventListener('keydown', onKey);
    return () => { document.removeEventListener('mousedown', onDown); document.removeEventListener('keydown', onKey); };
  }, [open]);

  if (!accounts) return null;

  async function pick(a) {
    if (a.current || busy) return;
    setBusy(true); setError('');
    try {
      await api('/demo/switch', { method: 'POST', body: { username: a.username } });
      // Muat ulang penuh: cookie sesi baru memulihkan sesi akun tujuan dan semua state halaman bersih.
      window.location.assign('/');
    } catch (e) { setError(e.message); setBusy(false); }
  }

  const groups = [];
  accounts.forEach((a) => {
    let g = groups.find((x) => x.role === a.role);
    if (!g) { g = { role: a.role, items: [] }; groups.push(g); }
    g.items.push(a);
  });

  return (
    <div ref={box} className="bell">
      <button className="icon-btn on-dark" onClick={() => setOpen(!open)} aria-expanded={open} aria-label="Pindah akun demo" title="Pindah akun (demo)">
        <UserSwitch size={22} />
      </button>
      {open && (
        <div role="dialog" aria-label="Pindah akun demo" className="bell-panel demo-panel">
          <div className="demo-head">
            <strong className="t-h16">Pindah akun (demo)</strong>
            <span className="t-caption muted">Tanpa login ulang. Hanya akun demo.</span>
          </div>
          {error && <div className="t-caption demo-error" role="alert">{error}</div>}
          <div className="demo-list">
            {groups.map((g) => (
              <div key={g.role}>
                <div className="t-caption muted demo-group">{ROLE_LABEL[g.role] || g.role}</div>
                {g.items.map((a) => (
                  <button key={a.username} onClick={() => pick(a)} disabled={busy} aria-current={a.current ? 'true' : undefined}
                    className={`demo-item ${a.current ? 'is-current' : ''}`}>
                    <span className="t-body demo-name">{a.name}{a.current ? ' (akun ini)' : ''}</span>
                    <span className="t-caption muted">{a.username}</span>
                  </button>
                ))}
              </div>
            ))}
          </div>
        </div>
      )}
    </div>
  );
}
