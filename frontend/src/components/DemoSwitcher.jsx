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
    <div ref={box} style={{ position: 'relative' }}>
      <button className="icon-btn on-dark" onClick={() => setOpen(!open)} aria-expanded={open} aria-label="Pindah akun demo" title="Pindah akun (demo)">
        <UserSwitch size={22} />
      </button>
      {open && (
        <div role="dialog" aria-label="Pindah akun demo" style={{ position: 'absolute', right: 0, top: 40, width: 300, maxWidth: '90vw', background: '#fff', color: 'var(--neutral-text, #1c1b1f)', borderRadius: 8, boxShadow: '0 8px 24px rgba(0,0,0,.2)', zIndex: 50 }}>
          <div style={{ padding: '12px 16px', borderBottom: '1px solid var(--neutral-border, #e0e0e0)' }}>
            <strong className="t-h16">Pindah akun (demo)</strong>
            <span className="t-caption muted" style={{ display: 'block' }}>Tanpa login ulang. Hanya akun demo.</span>
          </div>
          {error && <div className="t-caption" role="alert" style={{ padding: '8px 16px', color: 'var(--danger)' }}>{error}</div>}
          <div style={{ maxHeight: 420, overflowY: 'auto' }}>
            {groups.map((g) => (
              <div key={g.role}>
                <div className="t-caption muted" style={{ padding: '8px 16px 4px' }}>{ROLE_LABEL[g.role] || g.role}</div>
                {g.items.map((a) => (
                  <button key={a.username} onClick={() => pick(a)} disabled={busy} aria-current={a.current ? 'true' : undefined}
                    style={{ display: 'block', width: '100%', textAlign: 'left', padding: '6px 16px', border: 0, background: a.current ? 'var(--primary-50)' : '#fff', cursor: a.current || busy ? 'default' : 'pointer' }}>
                    <span className="t-body-m" style={{ display: 'block', fontWeight: a.current ? 600 : 400 }}>{a.name}{a.current ? ' (akun ini)' : ''}</span>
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
