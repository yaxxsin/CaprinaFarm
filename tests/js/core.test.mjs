// Jalankan: node --test tests/js/*.test.mjs
import test from 'node:test';
import assert from 'node:assert/strict';
import { ageLabel, adg, weightChangePct, enumLabel, formatDate } from '../../public/assets/js/core/format.js';
import { handle } from '../../public/assets/js/core/mock-api.js';
import { MOCK_PASSWORD } from '../../public/assets/js/mock/data.js';

const call = (m, p, body, token) => handle(m, p, body, token, { delay: 0 });

test('umur dihitung dari tanggal lahir', () => {
  assert.equal(ageLabel('2024-11-09', new Date('2026-12-09T08:00:00')), '2 th 1 bln');
  assert.equal(ageLabel('2026-02-10', new Date('2026-12-09T08:00:00')), '9 bln');
  assert.equal(ageLabel('2026-11-27', new Date('2026-12-09T08:00:00')), '12 hr');
});

test('ADG dan perubahan bobot', () => {
  assert.equal(adg(40, '2026-11-08', 41.8, '2026-12-08'), 60); // contoh di user flow UF-05
  assert.equal(adg(40, '2026-12-08', 41, '2026-12-08'), null);
  assert.equal(Math.round(weightChangePct(40, 30)), -25);
});

test('label enum dan tanggal', () => {
  assert.equal(enumLabel('SIAP_JUAL'), 'Siap jual');
  assert.equal(formatDate('2026-12-08'), '08 Des 2026');
});

test('mock login: salah sandi, nonaktif, berhasil', async () => {
  assert.equal((await call('POST', '/auth/login', { email: 'owner@caprina.test', password: 'x' })).error_code, '401');
  const off = await call('POST', '/auth/login', { email: 'nonaktif@caprina.test', password: MOCK_PASSWORD });
  assert.equal(off.message, 'Akun Anda nonaktif. Hubungi pemilik peternakan.');
  const ok = await call('POST', '/auth/login', { email: 'OWNER@caprina.test', password: MOCK_PASSWORD });
  assert.equal(ok.status, 'success');
  assert.equal(ok.data.user.farms.length, 3);
});

test('mock login dikunci setelah 5 kali gagal', async () => {
  for (let i = 0; i < 5; i++) await call('POST', '/auth/login', { email: 'dokter@caprina.test', password: 'x' });
  const r = await call('POST', '/auth/login', { email: 'dokter@caprina.test', password: MOCK_PASSWORD });
  assert.match(r.message, /5 menit/);
});

test('mock isolasi peternakan dan paginasi', async () => {
  const t = (await call('POST', '/auth/login', { email: 'petugas@caprina.test', password: MOCK_PASSWORD })).data.token;
  assert.equal((await call('GET', '/animals', null, null)).error_code, '401');
  assert.equal((await call('GET', '/animals?farm_id=2', null, t)).error_code, '403');
  const r = await call('GET', '/animals?per_page=5&page=2', null, t);
  assert.equal(r.data.items.length, 5);
  assert.ok(r.data.items.every((a) => a.farm_id === 1));
  const q = await call('GET', '/animals?q=cap-000004', null, t);
  assert.deepEqual(q.data.items.map((a) => a.tag_code), ['CAP-000004']);
});
