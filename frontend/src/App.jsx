import { useState } from 'react';
import { api, setToken } from './api';

export default function App() {
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState('');
  const [user, setUser] = useState(null);

  async function onSubmit(e) {
    e.preventDefault();
    setError('');
    try {
      const res = await api('/auth/login', { method: 'POST', body: { username, password } });
      setToken(res.data.accessToken);
      setUser(res.data.user);
    } catch (err) {
      setError(err.message);
    }
  }

  if (user) {
    return <p>Halo, {user.name} ({user.role})</p>;
  }

  return (
    <form onSubmit={onSubmit}>
      <h1>Masuk SIA</h1>
      <input placeholder="Username" value={username} onChange={(e) => setUsername(e.target.value)} />
      <input type="password" placeholder="Password" value={password} onChange={(e) => setPassword(e.target.value)} />
      <button type="submit">Masuk</button>
      {error && <p role="alert">{error}</p>}
    </form>
  );
}