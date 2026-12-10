import { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';
import { api, refreshSession, setSessionEndHandler, setToken } from '../api';

const AuthContext = createContext(null);

// Access token hanya di memori. Refresh token ada di cookie httpOnly, jadi halaman yang dimuat
// ulang memulihkan sesi lewat POST /auth/refresh tanpa JavaScript menyentuh token itu.
const REFRESH_MARGIN_MS = 60_000;

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);
  const [photoVersion, setPhotoVersion] = useState(0);
  const timer = useRef(null);

  const clearTimer = () => {
    if (timer.current) clearTimeout(timer.current);
    timer.current = null;
  };

  // Menjadwalkan refresh berikutnya sebelum access token habis; berulang selama sesi hidup.
  const schedule = useCallback(function plan(expiresIn) {
    clearTimer();
    const wait = Math.max(expiresIn * 1000 - REFRESH_MARGIN_MS, 5_000);
    timer.current = setTimeout(async () => {
      try {
        plan((await refreshSession()).expiresIn);
      } catch {
        setToken(null);
        setUser(null);
      }
    }, wait);
  }, []);

  const endSession = useCallback(() => {
    clearTimer();
    setToken(null);
    setUser(null);
  }, []);

  useEffect(() => {
    setSessionEndHandler(endSession);
    let active = true;
    refreshSession()
      .then((data) => {
        if (!active) return;
        setUser(data.user);
        schedule(data.expiresIn);
      })
      .catch(() => {})
      .finally(() => active && setLoading(false));
    return () => {
      active = false;
      clearTimer();
    };
  }, [endSession, schedule]);

  /** Simpan sesi penuh hasil login (atau langkah kedua verifikasi). */
  const commitSession = useCallback((data) => {
    setToken(data.accessToken);
    setUser(data.user);
    schedule(data.expiresIn);
    return data.user;
  }, [schedule]);

  /**
   * Langkah password. Bila server meminta verifikasi dua langkah, hasilnya { twoFactor: 'required'|'setup', challenge }
   * dan sesi belum ada; selain itu sesi langsung dimulai.
   */
  async function login(username, password) {
    const res = await api('/auth/login', { method: 'POST', body: { username, password } });
    if (res.data.twoFactor) return { twoFactor: res.data.twoFactor, challenge: res.data.challenge };
    return { user: commitSession(res.data) };
  }

  /** Langkah verifikasi dua langkah (verify atau enable). Mengembalikan data sesi; panggil commitSession setelah layar tambahan selesai. */
  async function twoFactorStep(path, body) {
    const res = await api(`/auth/2fa/${path}`, { method: 'POST', body });
    return res.data;
  }

  /** Muat ulang data akun (setelah foto atau kontak berubah). */
  async function reloadUser() {
    const res = await api('/me');
    setUser(res.data);
    setPhotoVersion((v) => v + 1);
    return res.data;
  }

  async function logout() {
    try {
      await api('/auth/logout', { method: 'POST' });
    } catch {
      // abaikan: sesi lokal tetap diakhiri
    }
    endSession();
  }

  return <AuthContext.Provider value={{ user, loading, login, logout, reloadUser, photoVersion, twoFactorStep, commitSession }}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth harus dipakai di dalam AuthProvider');
  return ctx;
}
