// Klien REST /api/v1. Semua respon berformat { error_code, status, message, data }.
import { config } from './config.js';
import { token } from './auth.js';

export class ApiError extends Error {
  constructor(code, message, data) { super(message); this.code = Number(code); this.data = data; }
}

const OFFLINE_MSG = 'Tidak ada koneksi internet.';

export async function api(method, path, body) {
  let res;
  const isForm = typeof FormData !== 'undefined' && body instanceof FormData;
  if (config.useMock) {
    if (globalThis.navigator?.onLine === false) throw new ApiError(0, OFFLINE_MSG, []); // mock ikut meniru kondisi tanpa sinyal
    const { handle } = await import('./mock-api.js');
    res = await handle(method, path, body, token());
  } else {
    let r;
    try {
      r = await fetch(config.apiBase + path, {
        method,
        // FormData (unggah foto): browser yang mengisi Content-Type multipart beserta boundary.
        headers: { Accept: 'application/json', ...(body && !isForm ? { 'Content-Type': 'application/json' } : {}), ...(token() ? { Authorization: `Bearer ${token()}` } : {}) },
        body: isForm ? body : body ? JSON.stringify(body) : undefined,
      });
    } catch {
      throw new ApiError(0, OFFLINE_MSG, []);
    }
    res = await r.json().catch(() => ({ error_code: String(r.status), status: 'error', message: 'Terjadi kesalahan di server.', data: [] }));
  }
  if (res.status !== 'success') {
    if (res.error_code === '401') dispatchEvent(new CustomEvent('caprina:unauthorized'));
    throw new ApiError(res.error_code, res.message, res.data);
  }
  return res;
}

// Ubah objek filter menjadi query string, membuang nilai kosong.
export const qs = (params) => {
  const s = new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v != null)).toString();
  return s ? `?${s}` : '';
};
