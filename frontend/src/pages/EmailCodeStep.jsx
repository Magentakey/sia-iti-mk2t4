import { useEffect, useState } from 'react';
import { useAuth } from '../auth/AuthContext';
import { Alert, Button, Input } from '../components/ui';

/** Langkah kedua login: kode 6 digit yang dikirim ke email akun. Bisa kirim ulang setelah jeda. */
export default function EmailCodeStep({ challenge, emailHint, resendIn = 60, onExpired, onBack, onFinished }) {
  const { verifyStep, commitSession } = useAuth();
  const [code, setCode] = useState('');
  const [error, setError] = useState('');
  const [info, setInfo] = useState('');
  const [busy, setBusy] = useState(false);
  const [hint, setHint] = useState(emailHint);
  const [wait, setWait] = useState(resendIn);

  useEffect(() => {
    if (wait <= 0) return undefined;
    const t = setTimeout(() => setWait((w) => w - 1), 1000);
    return () => clearTimeout(t);
  }, [wait]);

  async function submit(e) {
    e.preventDefault();
    setError('');
    setInfo('');
    setBusy(true);
    try {
      const data = await verifyStep('verify-email', { challenge, code });
      commitSession(data);
      onFinished();
    } catch (err) {
      if (err.status === 401) onExpired();
      else if (err.status === 429) setError('Terlalu banyak percobaan. Coba lagi beberapa saat lagi.');
      else setError(err.message);
      setCode('');
    } finally {
      setBusy(false);
    }
  }

  async function resend() {
    setError('');
    setInfo('');
    try {
      const data = await verifyStep('resend-code', { challenge });
      setHint(data.emailHint);
      setWait(data.resendIn);
      setInfo('Kode baru sudah dikirim.');
    } catch (err) {
      if (err.status === 401) onExpired();
      else setError(err.message);
    }
  }

  return (
    <form className="login-card" onSubmit={submit} noValidate>
      <h1 className="t-h24">Verifikasi email</h1>
      <p className="t-body muted">Kami mengirim kode 6 digit ke <strong>{hint}</strong>. Masukkan kode itu untuk menyelesaikan login. Kode berlaku 10 menit.</p>
      {error && <Alert>{error}</Alert>}
      {info && <Alert tone="success">{info}</Alert>}
      <Input label="Kode 6 digit" value={code} onChange={(e) => setCode(e.target.value)} inputMode="numeric" autoComplete="one-time-code" autoFocus maxLength={7} />
      <Button type="submit" disabled={busy || !code.trim()}>{busy ? 'Memeriksa...' : 'Verifikasi'}</Button>
      <button type="button" className="t-body" disabled={wait > 0} onClick={resend}
        style={{ background: 'none', border: 0, color: wait > 0 ? 'var(--neutral-text-muted)' : 'var(--primary-500)', cursor: wait > 0 ? 'default' : 'pointer' }}>
        {wait > 0 ? `Kirim ulang kode (${wait} detik)` : 'Kirim ulang kode'}
      </button>
      <button type="button" className="t-body" style={{ background: 'none', border: 0, color: 'var(--primary-500)', cursor: 'pointer' }} onClick={onBack}>Kembali ke login</button>
    </form>
  );
}
