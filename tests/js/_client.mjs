// Klien tes kontrak (plan-backend.md §2.1) ke backend mode testing:
//   docker compose --profile test up -d app-test
//   node --test --test-concurrency=1 tests/js/*.test.mjs
// Satu DB tes bersama, jadi file tes dijalankan berurutan dan DB direset di awal tiap file.
import { readFileSync } from 'node:fs';

export const API_URL = process.env.CAPRINA_API_URL || 'http://localhost:8081/api/v1';
// Kata sandi akun contoh DemoSeeder (dev/tes saja, tidak ikut image production).
export const DEMO_PASSWORD = readFileSync(new URL('../_support/demo-password.txt', import.meta.url), 'utf8').trim();

export async function call(method, path, body, token) {
  const isForm = body instanceof FormData;
  const res = await fetch(API_URL + path, {
    method,
    headers: { Accept: 'application/json', ...(body && !isForm ? { 'Content-Type': 'application/json' } : {}), ...(token ? { Authorization: `Bearer ${token}` } : {}) },
    body: isForm ? body : body ? JSON.stringify(body) : undefined,
  });
  const json = await res.json().catch(() => null);
  if (!json || String(res.status) !== json.error_code) throw new Error(`${method} ${path}: HTTP ${res.status} tidak cocok dengan isi ${JSON.stringify(json)?.slice(0, 200)}`);
  return json;
}

const r = await fetch(`${API_URL}/_test/reset`, { method: 'POST' }).catch(() => null);
if (!r?.ok) throw new Error(`Reset DB tes gagal (HTTP ${r?.status ?? 'tidak terhubung'}). Apakah app-test berjalan dengan CI_ENVIRONMENT=testing?`);
