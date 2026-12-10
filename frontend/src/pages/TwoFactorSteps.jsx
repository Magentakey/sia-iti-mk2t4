import { useEffect, useState } from 'react';
import QRCode from 'qrcode';
import { api } from '../api';
import { useAuth } from '../auth/AuthContext';
import { Alert, Button, Input } from '../components/ui';

/** Daftar kode pemulihan: tampil sekali, bisa disalin atau diunduh. */
export function RecoveryCodes({ codes, onDone, doneLabel = 'Saya sudah menyimpan kode ini' }) {
  const [copied, setCopied] = useState(false);
  const text = codes.join('\n');

  async function copy() {
    try {
      await navigator.clipboard.writeText(text);
      setCopied(true);
    } catch { /* clipboard ditolak: pengguna bisa menyalin manual */ }
  }

  function download() {
    const url = URL.createObjectURL(new Blob([`Kode pemulihan SIA ITI (sekali pakai)\n\n${text}\n`], { type: 'text/plain' }));
    const a = document.createElement('a');
    a.href = url;
    a.download = 'kode-pemulihan-sia.txt';
    a.click();
    URL.revokeObjectURL(url);
  }

  return (
    <>
      <Alert tone="warning">Simpan kode ini di tempat aman. Setiap kode hanya bisa dipakai sekali bila ponsel hilang, dan tidak akan ditampilkan lagi.</Alert>
      <ul className="t-body" style={{ listStyle: 'none', padding: 0, margin: 0, display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 4, fontFamily: 'monospace' }}>
        {codes.map((c) => <li key={c}>{c}</li>)}
      </ul>
      <div style={{ display: 'flex', gap: 8 }}>
        <Button type="button" variant="secondary" onClick={copy}>{copied ? 'Tersalin' : 'Salin'}</Button>
        <Button type="button" variant="secondary" onClick={download}>Unduh</Button>
      </div>
      <Button type="button" onClick={onDone}>{doneLabel}</Button>
    </>
  );
}

/** Layar langkah kedua login: kode authenticator (scope 'required') atau pemasangan wajib (scope 'setup'). */
export function TwoFactorStep({ scope, challenge, onExpired, onBack, onFinished }) {
  const { twoFactorStep, commitSession } = useAuth();
  const [setup, setSetup] = useState(null); // { secret, otpauthUri, qr }
  const [code, setCode] = useState('');
  const [recovery, setRecovery] = useState(false);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const [codes, setCodes] = useState(null); // data sesi + kode pemulihan, menunggu "sudah menyimpan"

  useEffect(() => {
    if (scope !== 'setup') return undefined;
    let alive = true;
    twoFactorStep('setup', { challenge })
      .then(async (d) => {
        const qr = await QRCode.toDataURL(d.otpauthUri, { margin: 1, width: 220 });
        if (alive) setSetup({ ...d, qr });
      })
      .catch((e) => (e.status === 401 ? onExpired() : setError(e.message)));
    return () => { alive = false; };
  }, [scope, challenge, twoFactorStep, onExpired]);

  async function submit(e) {
    e.preventDefault();
    setError('');
    setBusy(true);
    try {
      if (scope === 'setup') {
        const data = await twoFactorStep('enable', { challenge, code });
        setCodes(data);
      } else {
        const data = await twoFactorStep('verify', recovery ? { challenge, recoveryCode: code } : { challenge, code });
        commitSession(data);
        onFinished();
      }
    } catch (err) {
      if (err.status === 401) onExpired();
      else if (err.status === 429) setError('Terlalu banyak percobaan. Coba lagi beberapa saat lagi.');
      else setError(err.message);
      setCode('');
    } finally {
      setBusy(false);
    }
  }

  if (codes) {
    return (
      <div className="login-card">
        <h1 className="t-h24">Verifikasi dua langkah aktif</h1>
        <RecoveryCodes codes={codes.recoveryCodes} onDone={() => { commitSession(codes); onFinished(); }} />
      </div>
    );
  }

  return (
    <form className="login-card" onSubmit={submit} noValidate>
      <h1 className="t-h24">{scope === 'setup' ? 'Pasang verifikasi dua langkah' : 'Verifikasi dua langkah'}</h1>
      {scope === 'setup' ? (
        <>
          <p className="t-body muted">Akun kampus wajib memakai Google Authenticator. Pindai QR di bawah dengan aplikasi tersebut, lalu masukkan kode 6 digit yang muncul.</p>
          {setup ? (
            <>
              <img src={setup.qr} alt="QR untuk Google Authenticator" width={220} height={220} style={{ alignSelf: 'center' }} />
              <p className="t-caption muted" style={{ overflowWrap: 'anywhere' }}>Tidak bisa memindai? Masukkan kunci ini secara manual (jenis: berbasis waktu): <strong style={{ fontFamily: 'monospace' }}>{setup.secret}</strong></p>
            </>
          ) : !error && <p className="t-body muted">Menyiapkan kode...</p>}
        </>
      ) : (
        <p className="t-body muted">{recovery ? 'Masukkan salah satu kode pemulihan yang belum terpakai.' : 'Buka Google Authenticator dan masukkan kode 6 digit untuk akun ini.'}</p>
      )}
      {error && <Alert>{error}</Alert>}
      {(scope === 'required' || setup) && (
        <>
          <Input label={recovery ? 'Kode pemulihan' : 'Kode 6 digit'} value={code} onChange={(e) => setCode(e.target.value)}
            inputMode={recovery ? 'text' : 'numeric'} autoComplete="one-time-code" autoFocus maxLength={recovery ? 30 : 7} />
          <Button type="submit" disabled={busy || !code.trim()}>{busy ? 'Memeriksa...' : scope === 'setup' ? 'Aktifkan dan masuk' : 'Verifikasi'}</Button>
        </>
      )}
      {scope === 'required' && (
        <button type="button" className="t-body" style={{ background: 'none', border: 0, color: 'var(--primary-500)', cursor: 'pointer' }} onClick={() => { setRecovery(!recovery); setCode(''); setError(''); }}>
          {recovery ? 'Pakai kode dari aplikasi' : 'Pakai kode pemulihan'}
        </button>
      )}
      <button type="button" className="t-body" style={{ background: 'none', border: 0, color: 'var(--primary-500)', cursor: 'pointer' }} onClick={onBack}>Kembali ke login</button>
    </form>
  );
}

/** Bagian di halaman profil: status, dan buat kode pemulihan baru (butuh password dan kode saat ini). */
export function TwoFactorSettings() {
  const [status, setStatus] = useState(null);
  const [form, setForm] = useState(null); // { password, code } saat form terbuka
  const [codes, setCodes] = useState(null);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  useEffect(() => { api('/me/2fa').then((r) => setStatus(r.data)).catch(() => {}); }, [codes]);

  async function regenerate(e) {
    e.preventDefault();
    setBusy(true);
    setError('');
    try {
      const res = await api('/me/2fa/recovery-codes', { method: 'POST', body: form });
      setCodes(res.data.recoveryCodes);
      setForm(null);
    } catch (err) {
      setError(err.status === 422 ? 'Password atau kode salah.' : err.message);
    } finally {
      setBusy(false);
    }
  }

  if (!status) return null;
  return (
    <section style={{ display: 'grid', gap: 12, maxWidth: 480 }}>
      <h2 className="t-h20">Verifikasi dua langkah</h2>
      <p className="t-body">Status: <strong>{status.enabled ? 'aktif (Google Authenticator)' : 'belum aktif'}</strong>. Kode pemulihan tersisa: {status.recoveryRemaining}.</p>
      {codes ? (
        <RecoveryCodes codes={codes} onDone={() => setCodes(null)} doneLabel="Selesai" />
      ) : form ? (
        <form onSubmit={regenerate} style={{ display: 'grid', gap: 8 }}>
          {error && <Alert>{error}</Alert>}
          <Input label="Password saat ini" type="password" value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} autoComplete="current-password" />
          <Input label="Kode dari Google Authenticator" value={form.code} onChange={(e) => setForm({ ...form, code: e.target.value })} inputMode="numeric" autoComplete="one-time-code" />
          <div style={{ display: 'flex', gap: 8 }}>
            <Button type="submit" disabled={busy || !form.password || !form.code}>Buat kode baru</Button>
            <Button type="button" variant="secondary" onClick={() => { setForm(null); setError(''); }}>Batal</Button>
          </div>
        </form>
      ) : status.enabled && (
        <div><Button variant="secondary" onClick={() => setForm({ password: '', code: '' })}>Buat kode pemulihan baru</Button></div>
      )}
      <p className="t-caption muted">Ponsel hilang dan tidak punya kode pemulihan? Minta Admin mengatur ulang verifikasi akun Anda.</p>
    </section>
  );
}
