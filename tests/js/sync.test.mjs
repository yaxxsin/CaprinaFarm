// Jalankan: node --test tests/js/*.test.mjs
import test from 'node:test';
import assert from 'node:assert/strict';
import { newItem, applyResult, unsentCount, isExpired, S } from '../../public/assets/js/core/sync.js';
import { handle } from '../../public/assets/js/core/mock-api.js';
import { MOCK_PASSWORD } from '../../public/assets/js/mock/data.js';

const call = (m, p, body, token) => handle(m, p, body, token, { delay: 0 });
const login = async (email, password = MOCK_PASSWORD) => (await call('POST', '/auth/login', { email, password })).data;

test('item antrian: client_ref_id dibuat sekali dan ikut di payload', () => {
  const it = newItem({ entity_type: 'WEIGHING', payload: { animal_id: 1, weight_kg: 40 }, label: 'x' }, 3, new Date(), 'uuid-1');
  assert.equal(it.status, S.WAIT);
  assert.equal(it.payload.client_ref_id, 'uuid-1');
  const failed = applyResult(it, { client_ref_id: 'uuid-1', status: 'DITOLAK', message: 'Bobot salah' });
  assert.equal(failed.status, S.FAILED);
  assert.equal(failed.error, 'Bobot salah');
  assert.equal(failed.client_ref_id, 'uuid-1'); // kirim ulang memakai ID yang sama
  const sent = applyResult({ ...failed, status: S.WAIT }, { client_ref_id: 'uuid-1', status: 'DITERIMA', entity_id: 9 });
  assert.deepEqual([sent.status, sent.entity_id, sent.error, sent.attempts], [S.SENT, 9, null, 2]);
});

test('hitungan belum terkirim dan masa simpan riwayat', () => {
  const st = (status, updated_at = new Date().toISOString()) => ({ status, updated_at });
  assert.equal(unsentCount([st(S.WAIT), st(S.SENDING), st(S.FAILED), st(S.SENT), st(S.CANCELLED)]), 3);
  assert.equal(isExpired(st(S.SENT, '2026-01-01T00:00:00Z'), new Date('2026-12-09')), true);
  assert.equal(isExpired(st(S.FAILED, '2026-01-01T00:00:00Z'), new Date('2026-12-09')), false);
});

test('mock /sync idempoten: kirim ulang tidak membuat data ganda', async () => {
  const { token } = await login('petugas@caprina.test');
  const item = { client_ref_id: 'w-1', entity_type: 'WEIGHING', payload: { animal_id: 1, weight_kg: 44.5, weighed_at: '2026-12-09' } };
  const a = (await call('POST', '/sync', { items: [item] }, token)).data.results[0];
  const b = (await call('POST', '/sync', { items: [{ ...item, payload: { ...item.payload, weight_kg: 99 } }] }, token)).data.results[0];
  assert.equal(a.status, 'DITERIMA');
  assert.deepEqual(b, a);
  const animal = (await call('GET', '/animals?q=CAP-000001', null, token)).data.items[0];
  assert.equal(animal.last_weight_kg, '44.5');
});

test('mock /sync: ditolak lalu diperbaiki dengan client_ref_id sama → diterima', async () => {
  const { token } = await login('petugas@caprina.test');
  const bad = { client_ref_id: 'w-2', entity_type: 'WEIGHING', payload: { animal_id: 4, weight_kg: 0 } };
  const r1 = (await call('POST', '/sync', { items: [bad] }, token)).data.results[0];
  assert.deepEqual([r1.status, r1.message], ['DITOLAK', 'Bobot harus antara 0,1 dan 150 kg.']);
  const r2 = (await call('POST', '/sync', { items: [{ ...bad, payload: { animal_id: 4, weight_kg: 38 } }] }, token)).data.results[0];
  assert.equal(r2.status, 'DITERIMA');
  const other = (await call('POST', '/sync', { items: [{ client_ref_id: 'w-3', entity_type: 'WEIGHING', payload: { animal_id: 2, weight_kg: 30 } }] }, token)).data.results[0];
  assert.equal(other.message, 'Anda tidak punya akses untuk tindakan ini.'); // ternak 2 ada di peternakan lain
});

test('mock ganti kata sandi wajib', async () => {
  const { token, user } = await login('baru@caprina.test');
  assert.equal(user.must_change_password, true);
  assert.equal((await call('POST', '/auth/change-password', { current_password: MOCK_PASSWORD, new_password: 'pendek' }, token)).message, 'Kata sandi baru minimal 8 karakter.');
  const r = await call('POST', '/auth/change-password', { current_password: MOCK_PASSWORD, new_password: 'kambing-sehat-1' }, token);
  assert.equal(r.data.must_change_password, false);
  assert.equal((await call('POST', '/auth/login', { email: 'baru@caprina.test', password: MOCK_PASSWORD })).error_code, '401');
  assert.equal((await login('baru@caprina.test', 'kambing-sehat-1')).user.must_change_password, false);
});
