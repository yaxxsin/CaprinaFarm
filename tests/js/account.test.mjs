// Fase 5: laporan dan kelola pengguna. Jalankan: node --test tests/js/*.test.mjs
import test from 'node:test';
import assert from 'node:assert/strict';
import { call, API_URL, DEMO_PASSWORD } from './_client.mjs';

const login = (email, password = DEMO_PASSWORD) => call('POST', '/auth/login', { email, password });
const tokenOf = async (email) => (await login(email)).data.token;
const day = new Date().toISOString().slice(0, 10);
const report = (token, extra) => call('POST', '/reports', { type: 'PAKAN', farm_id: '1', date_from: '2026-11-01', date_to: day, format: 'XLSX', ...extra }, token);

test('laporan: hak akses per peran, periode kosong, unduh', async () => {
  const [owner, fm, op, vet] = await Promise.all(['owner', 'manager', 'petugas', 'dokter'].map((r) => tokenOf(`${r}@caprina.test`)));
  assert.equal((await report(op)).error_code, '403');
  assert.equal((await report(vet)).error_code, '403');
  assert.equal((await report(vet, { type: 'KESEHATAN' })).status, 'success');
  assert.equal((await report(fm, { farm_id: '2' })).error_code, '403');
  assert.equal((await report(owner, { date_from: '2020-01-01', date_to: '2020-01-31' })).message, 'Tidak ada data untuk periode ini.');
  assert.match((await report(owner, { date_from: day, date_to: '2026-01-01' })).message, /Rentang tanggal/);
  for (const type of ['POPULASI', 'BOBOT', 'KESEHATAN', 'PAKAN']) assert.ok((await report(owner, { type, farm_id: '' })).data.rows > 0, type);
  const list = (await call('GET', '/reports', null, owner)).data;
  assert.ok(list.length >= 4 && list.length <= 10);
  const d = (await call('GET', `/reports/${list[0].id}/download`, null, owner)).data;
  assert.match(d.filename, /\.csv$/);
  // URL bertanda tangan tanpa token; file asli disimpan saat laporan dibuat
  const text = await (await fetch(new URL(d.url, API_URL))).text();
  assert.match(text, /Kandang;Jenis pakan;Total \(kg\)/);
  assert.equal((await call('GET', `/reports/${list[0].id}/download`, null, fm)).error_code, '404'); // laporan orang lain
  // Populasi: satu baris per kandang yang berisi ternak
  const barns = (await call('GET', '/master/barns', null, owner)).data.filter((b) => b.population > 0).length;
  assert.equal((await report(owner, { type: 'POPULASI', farm_id: '' })).data.rows, barns);
});

test('pengguna: hanya Owner, email unik, sandi sementara wajib diganti, nonaktif langsung keluar', async () => {
  const owner = await tokenOf('owner@caprina.test');
  const fm = await tokenOf('manager@caprina.test');
  assert.equal((await call('GET', '/users', null, fm)).error_code, '403');
  assert.equal((await call('POST', '/users', { full_name: 'X', email: 'manager@caprina.test', role: 'OPERATOR', farm_ids: [1] }, owner)).message, 'Email sudah dipakai akun lain.');
  assert.match((await call('POST', '/users', { full_name: 'X', email: 'x@caprina.test', role: 'OPERATOR', farm_ids: [] }, owner)).message, /minimal satu/);
  const email = `baru${Date.now()}@caprina.test`;
  const { user, temporary_password } = (await call('POST', '/users', { full_name: 'Petugas Baru', email, role: 'OPERATOR', farm_ids: [2] }, owner)).data;
  assert.equal(user.must_change_password, true);
  assert.deepEqual(user.farms.map((f) => f.id), [2]);
  const first = await login(email, temporary_password);
  assert.equal(first.data.user.must_change_password, true);
  const t = first.data.token;
  assert.equal((await call('POST', '/auth/change-password', { current_password: temporary_password, new_password: 'sandiBaru123' }, t)).data.must_change_password, false);
  assert.equal((await call('PATCH', `/users/${user.id}`, { role: 'VET', farm_ids: [1, 2] }, owner)).data.role, 'VET');
  assert.equal((await call('PATCH', `/users/${user.id}`, { is_active: false }, owner)).data.is_active, false);
  assert.equal((await call('GET', '/auth/me', null, t)).error_code, '401');
  assert.equal((await login(email, 'sandiBaru123')).error_code, '403');
  const me = (await call('GET', '/auth/me', null, owner)).data;
  assert.match((await call('PATCH', `/users/${me.id}`, { is_active: false }, owner)).message, /akun sendiri/);
});
