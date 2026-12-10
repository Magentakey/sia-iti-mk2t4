const BASE = import.meta.env.VITE_API_BASE_URL;

let accessToken = null;
let onSessionEnd = () => {};

export function setToken(token) {
  accessToken = token;
}

// Dipanggil saat sesi tidak bisa dipulihkan (refresh ditolak), agar UI kembali ke login.
export function setSessionEndHandler(fn) {
  onSessionEnd = fn;
}

async function request(path, { method = 'GET', body, as } = {}) {
  const isForm = typeof FormData !== 'undefined' && body instanceof FormData;
  const res = await fetch(`${BASE}${path}`, {
    method,
    credentials: 'include',
    headers: {
      // FormData: biarkan browser menulis Content-Type beserta boundary.
      ...(isForm ? {} : { 'Content-Type': 'application/json' }),
      Accept: as === 'blob' ? 'image/*' : 'application/json',
      ...(accessToken ? { Authorization: `Bearer ${accessToken}` } : {}),
    },
    body: body ? (isForm ? body : JSON.stringify(body)) : undefined,
  });
  if (as === 'blob' && res.ok) return res.blob();
  const json = await res.json().catch(() => null);
  if (!res.ok) {
    const err = new Error(json?.message || 'Terjadi kesalahan');
    err.status = res.status;
    err.payload = json;
    throw err;
  }
  return json;
}

// Satu refresh pada satu waktu. Tanpa ini, React StrictMode (efek dijalankan dua kali) atau
// beberapa request 401 bersamaan memakai refresh token yang sama dan dianggap pemakaian ulang.
let refreshing = null;

export function refreshSession() {
  if (!refreshing) {
    refreshing = request('/auth/refresh', { method: 'POST' })
      .then((res) => {
        accessToken = res.data.accessToken;
        return res.data;
      })
      .finally(() => {
        refreshing = null;
      });
  }
  return refreshing;
}

export async function api(path, options) {
  try {
    return await request(path, options);
  } catch (err) {
    // Access token habis: perbarui sekali lalu ulangi. Endpoint /auth/* tidak diulang.
    if (err.status !== 401 || !accessToken || path.startsWith('/auth/')) throw err;
    try {
      await refreshSession();
    } catch {
      accessToken = null;
      onSessionEnd();
      throw err;
    }
    return request(path, options);
  }
}
