const BASE = import.meta.env.VITE_API_BASE_URL;

let accessToken = null;

export function setToken(token) {
  accessToken = token;
}

export async function api(path, { method = 'GET', body } = {}) {
  const res = await fetch(`${BASE}${path}`, {
    method,
    credentials: 'include',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      ...(accessToken ? { Authorization: `Bearer ${accessToken}` } : {}),
    },
    body: body ? JSON.stringify(body) : undefined,
  });
  const json = await res.json().catch(() => null);
  if (!res.ok) {
    const err = new Error(json?.message || 'Terjadi kesalahan');
    err.status = res.status;
    err.payload = json;
    throw err;
  }
  return json;
}