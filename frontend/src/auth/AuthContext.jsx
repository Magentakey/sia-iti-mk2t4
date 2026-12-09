import { createContext, useContext, useState } from 'react';
import { api, setToken } from '../api';

const AuthContext = createContext(null);

// Token disimpan di memori (bukan localStorage). Refresh halaman = login ulang,
// sampai endpoint /auth/refresh (cookie httpOnly) tersedia di backend.
export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);

  async function login(username, password) {
    const res = await api('/auth/login', { method: 'POST', body: { username, password } });
    setToken(res.data.accessToken);
    setUser(res.data.user);
    return res.data.user;
  }

  async function logout() {
    try {
      await api('/auth/logout', { method: 'POST' });
    } catch {
      // abaikan: sesi lokal tetap diakhiri
    }
    setToken(null);
    setUser(null);
  }

  return <AuthContext.Provider value={{ user, login, logout }}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth harus dipakai di dalam AuthProvider');
  return ctx;
}
