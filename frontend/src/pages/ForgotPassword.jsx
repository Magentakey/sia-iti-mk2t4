import { useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api';
import AuthLayout from '../components/AuthLayout';
import { Alert, Button, Input } from '../components/ui';

export default function ForgotPassword() {
  const [email, setEmail] = useState('');
  const [error, setError] = useState('');
  const [sent, setSent] = useState(false);
  const [busy, setBusy] = useState(false);

  async function onSubmit(e) {
    e.preventDefault();
    setError('');
    setBusy(true);
    try {
      await api('/auth/forgot-password', { method: 'POST', body: { email: email.trim() } });
      setSent(true);
    } catch (err) {
      const detail = err.payload?.error?.details?.email?.[0];
      setError(detail || (err.status === 429 ? 'Terlalu banyak percobaan. Coba lagi sebentar lagi.' : err.message));
    } finally {
      setBusy(false);
    }
  }

  return (
    <AuthLayout>
      <form className="auth-form" onSubmit={onSubmit} noValidate>
        <h1 className="t-h24">Lupa password</h1>
        {sent ? (
          <>
            <Alert tone="success">Jika email terdaftar, tautan reset password sudah dikirim. Tautan berlaku 30 menit.</Alert>
            <Link to="/login" className="link-btn">Kembali ke halaman masuk</Link>
          </>
        ) : (
          <>
            <p className="t-body muted">Masukkan email akun Anda. Kami kirim tautan untuk mengatur password baru.</p>
            {error && <Alert>{error}</Alert>}
            <Input label="Email" type="email" value={email} onChange={(e) => setEmail(e.target.value)}
              autoComplete="email" autoFocus />
            <Button type="submit" disabled={busy}>{busy ? 'Mengirim...' : 'Kirim tautan'}</Button>
            <Link to="/login" className="link-btn">Kembali ke halaman masuk</Link>
          </>
        )}
      </form>
    </AuthLayout>
  );
}
