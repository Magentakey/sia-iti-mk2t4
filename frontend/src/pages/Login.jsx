import { useState } from 'react';
import { Link, Navigate, useLocation, useNavigate } from 'react-router-dom';
import { useAuth } from '../auth/AuthContext';
import { Alert, Button, Input } from '../components/ui';
import EmailCodeStep from './EmailCodeStep';

export default function Login() {
  const { user, loading, login } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [errors, setErrors] = useState({});
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);
  const [challenge, setChallenge] = useState(null); // { challenge, emailHint, resendIn } setelah password benar

  if (loading) return null;
  const dest = location.state?.from || '/';
  if (user) return <Navigate to={dest} replace />;

  async function onSubmit(e) {
    e.preventDefault();
    setErrors({});
    setMessage('');
    setBusy(true);
    try {
      const res = await login(username.trim(), password);
      if (res.emailVerification) setChallenge(res);
      else navigate(dest, { replace: true });
    } catch (err) {
      const details = err.payload?.error?.details;
      if (details) setErrors(Object.fromEntries(Object.entries(details).map(([k, v]) => [k, v[0]])));
      else setMessage(err.status === 401 ? 'Username atau password salah.' : err.message);
    } finally {
      setBusy(false);
    }
  }

  function backToPassword(msg) {
    setChallenge(null);
    setPassword('');
    setMessage(msg || '');
  }

  if (challenge) {
    return (
      <div className="login-page">
        <EmailCodeStep challenge={challenge.challenge} emailHint={challenge.emailHint} resendIn={challenge.resendIn}
          onExpired={() => backToPassword('Sesi verifikasi berakhir. Masuk ulang dengan password.')}
          onBack={() => backToPassword('')}
          onFinished={() => navigate(dest, { replace: true })} />
      </div>
    );
  }

  return (
    <div className="login-page">
      <form className="login-card" onSubmit={onSubmit} noValidate>
        <h1 className="t-h24">Masuk SIA</h1>
        <p className="t-body muted">Gunakan akun yang diberikan kampus.</p>
        {location.state?.reset && !message && <Alert tone="success">Password diperbarui. Silakan masuk.</Alert>}
        {message && <Alert>{message}</Alert>}
        <Input label="Username" value={username} onChange={(e) => setUsername(e.target.value)}
          error={errors.username} autoComplete="username" autoFocus />
        <Input label="Password" type="password" value={password} onChange={(e) => setPassword(e.target.value)}
          error={errors.password} autoComplete="current-password" />
        <Button type="submit" disabled={busy}>{busy ? 'Memproses...' : 'Masuk'}</Button>
        <Link to="/forgot-password" className="t-body">Lupa password?</Link>
      </form>
    </div>
  );
}
