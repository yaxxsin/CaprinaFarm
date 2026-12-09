// Fase 4: pakan, peringatan dini, ringkasan Beranda. Jalankan: node --test tests/js/*.test.mjs
import test from 'node:test';
import assert from 'node:assert/strict';
import { alertKinds, toKg } from '../../public/assets/js/core/format.js';
import { handle } from '../../public/assets/js/core/mock-api.js';
import { MOCK_PASSWORD } from '../../public/assets/js/mock/data.js';

const call = (m, p, body, token) => handle(m, p, body, token, { delay: 0 });
const tokenOf = async (email) => (await call('POST', '/auth/login', { email, password: MOCK_PASSWORD })).data.token;
let n = 0;
const sync = async (token, entity_type, payload) => (await call('POST', '/sync', { device_id: 't', items: [{ client_ref_id: `f-${++n}`, entity_type, payload }] }, token)).data.results[0];

test('jenis peringatan per ternak dan konversi satuan', () => {
  const base = { life_status: 'AKTIF', last_weighed_at: '2026-12-01', vaccine_status: [] };
  assert.deepEqual(alertKinds(base, { weighing_interval_days: 30 }, '2026-12-09'), []);
  assert.deepEqual(alertKinds({ ...base, open_case: { id: 1 }, last_weighed_at: '2026-10-01', vaccine_status: [{ next_due_date: '2026-12-12' }] }, null, '2026-12-09'), ['case', 'vaccine', 'weigh']);
  assert.deepEqual(alertKinds({ ...base, life_status: 'MATI', open_case: { id: 1 } }, null, '2026-12-09'), []);
  assert.equal(toKg(500, 'GRAM'), 0.5);
  assert.equal(toKg(3, 'LITER'), 3);
});

test('pakan: validasi, dokter hewan ditolak, kg per ekor dari ternak aktif', async () => {
  const op = await tokenOf('petugas@caprina.test');
  const vet = await tokenOf('dokter@caprina.test');
  const line = (feed_type_id, quantity, unit = 'KG') => ({ feed_type_id, quantity, unit });
  assert.equal((await sync(vet, 'FEEDING', { barn_id: 1, lines: [line(1, 10)] })).status, 'DITOLAK');
  assert.match((await sync(op, 'FEEDING', { barn_id: 1, lines: [] })).message, /minimal satu/);
  assert.match((await sync(op, 'FEEDING', { barn_id: 1, lines: [line(1, 0)] })).message, /lebih dari 0/);
  assert.match((await sync(op, 'FEEDING', { barn_id: 1, lines: [line(1, 5), line(1, 5)] })).message, /dua kali/);
  assert.match((await sync(op, 'FEEDING', { barn_id: 1, fed_at: '2099-01-01T00:00:00Z', lines: [line(1, 5)] })).message, /masa depan/);
  const ok = await sync(op, 'FEEDING', { barn_id: 1, lines: [line(1, 30), line(2, 2500, 'GRAM')] });
  assert.equal(ok.status, 'DITERIMA');
  const f = (await call('GET', '/feedings?barn_id=1&per_page=1', null, op)).data.items[0];
  assert.equal(f.id, ok.entity_id);
  assert.equal(f.total_kg, 32.5);
  assert.equal(f.kg_per_head, +(32.5 / f.heads_count).toFixed(2));
});

test('Beranda dan /alerts: angka sesuai data ternak, filter ?alert= cocok dengan hitungan', async () => {
  const owner = await tokenOf('owner@caprina.test');
  const s = (await call('GET', '/dashboard/summary?farm_id=1&period=12', null, owner)).data;
  assert.equal(s.trend.length, 12);
  assert.equal(s.feed.length, 12);
  const total = Object.values(s.health).reduce((a, b) => a + b, 0);
  assert.equal(total, s.kpi.population);
  assert.equal(Object.values(s.categories).reduce((a, b) => a + b, 0), s.kpi.population);
  assert.equal(s.trend.at(-1).population, s.kpi.population);
  assert.ok(s.kpi.survival_rate > 0 && s.kpi.survival_rate <= 100);
  assert.ok(s.activities.length <= 10);
  const alerts = (await call('GET', '/alerts?farm_id=1', null, owner)).data;
  assert.deepEqual(alerts, s.alerts);
  for (const a of alerts) assert.equal((await call('GET', `/animals?farm_id=1&alert=${a.kind}`, null, owner)).data.total, a.count);
  const op = await tokenOf('petugas@caprina.test');
  assert.equal((await call('GET', '/dashboard/summary?farm_id=3', null, op)).error_code, '403');
});
