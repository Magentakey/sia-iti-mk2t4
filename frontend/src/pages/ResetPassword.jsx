import { useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { api } from '../api';
import AuthLayout from '../components/AuthLayout';
import { Alert, Button, Input } from '../components/ui';

export default function ResetPassword() {
  const [params] = useSearchParams();
  const navigate = useNavigate();
  const token = params.get('token') || '';
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [errors, setErrors] = useState({});
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);

  async function onSubmit(e) {
    e.preventDefault();
    setErrors({});
    setMessage('');
    setBusy(true);
    try {
      await api('/auth/reset-password', {
        method: 'POST',
        body: { token, password, passwordConfirmation: confirmation },
      });
      navigate('/login', { replace: true, state: { reset: true } });
    } catch (err) {
      const details = err.payload?.error?.details;
      if (details?.token) setMessage(details.token[0]);
      else if (details) setErrors(Object.fromEntries(Object.entries(details).map(([k, v]) => [k, v[0]])));
      else setMessage(err.status === 429 ? 'Terlalu banyak percobaan. Coba lagi sebentar lagi.' : err.message);
    } finally {
      setBusy(false);
    }
  }

  return (
    <AuthLayout>
      <form className="auth-form" onSubmit={onSubmit} noValidate>
        <h1 className="t-h24">Atur password baru</h1>
        {!token ? (
          <>
            <Alert>Tautan tidak lengkap. Minta tautan baru.</Alert>
            <Link to="/forgot-password" className="link-btn">Minta tautan reset</Link>
          </>
        ) : (
          <>
            {message && <Alert>{message}</Alert>}
            <Input label="Password baru" type="password" value={password} onChange={(e) => setPassword(e.target.value)}
              error={errors.password} hint="Minimal 8 karakter." autoComplete="new-password" autoFocus />
            <Input label="Ulangi password baru" type="password" value={confirmation} onChange={(e) => setConfirmation(e.target.value)}
              error={errors.passwordConfirmation} autoComplete="new-password" />
            <Button type="submit" disabled={busy}>{busy ? 'Memproses...' : 'Simpan password'}</Button>
            {message && <Link to="/forgot-password" className="link-btn">Minta tautan baru</Link>}
          </>
        )}
      </form>
    </AuthLayout>
  );
}
