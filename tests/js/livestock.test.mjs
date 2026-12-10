// Fase 2: eartag, registrasi, perpindahan, foto. Jalankan: node --test tests/js/*.test.mjs
import test from 'node:test';
import assert from 'node:assert/strict';
import { normalizeTag, findByTag } from '../../public/assets/js/core/format.js';
import { call, API_URL, DEMO_PASSWORD } from './_client.mjs';

const tokenOf = async (email) => (await call('POST', '/auth/login', { email, password: DEMO_PASSWORD })).data.token;
// JPEG 1×1 asli: backend memeriksa isi file, bukan tipe yang dikirim klien.
const JPEG_1PX = Buffer.from('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=', 'base64');
const sync = async (token, entity_type, payload) => (await call('POST', '/sync', { device_id: 't', items: [{ client_ref_id: crypto.randomUUID(), entity_type, payload }] }, token)).data.results[0];
const animal = { tag_code: 'TEST-001', initial_weight_kg: 18.5, breed_id: 1, sex: 'BETINA', birth_date: '2026-01-10', category: 'BAKALAN', farm_id: 1, barn_id: 2, origin: 'BELI' };

test('normalisasi kode eartag dan pencarian tag lama', () => {
  assert.equal(normalizeTag(' caprina:cap-000123 '), 'CAP-000123');
  assert.equal(normalizeTag('CAP 0001 23'), 'CAP000123');
  assert.equal(normalizeTag(null), '');
  const list = [{ id: 1, tag_code: 'B', previous_tags: ['A'] }];
  assert.deepEqual(findByTag('B', list), { animal: list[0], replaced: false });
  assert.deepEqual(findByTag('A', list), { animal: list[0], replaced: true });
  assert.equal(findByTag('C', list), null);
});

test('registrasi: ID eartag unik, bobot awal jadi timbang pertama, dokter tidak boleh', async () => {
  const op = await tokenOf('petugas@caprina.test');
  const ok = await sync(op, 'ANIMAL', animal);
  assert.equal(ok.status, 'DITERIMA');
  const dup = await sync(op, 'ANIMAL', { ...animal, tag_code: 'test-001' });
  assert.match(dup.message, /sudah dipakai/);
  const vet = await sync(await tokenOf('dokter@caprina.test'), 'ANIMAL', { ...animal, tag_code: 'TEST-002' });
  assert.equal(vet.status, 'DITOLAK');
  const otherFarm = await sync(op, 'ANIMAL', { ...animal, tag_code: 'TEST-003', farm_id: 2, barn_id: 4 });
  assert.equal(otherFarm.status, 'DITOLAK');
  const tl = (await call('GET', `/animals/${ok.entity_id}/timeline`, null, op)).data.map((e) => e.type);
  assert.deepEqual(tl.sort(), ['REGISTRASI', 'TIMBANG']);
});

test('ganti eartag: tag lama dicabut, scan tag lama menunjuk pengganti, kode tidak dipakai ulang', async () => {
  const op = await tokenOf('petugas@caprina.test');
  assert.equal((await sync(op, 'TAG', { animal_id: 1, new_tag_code: 'NEW-0001', reason: 'RUSAK' })).status, 'DITERIMA');
  const scan = (await call('GET', '/scan/CAP-000001', null, op)).data;
  assert.equal(scan.replaced_by, 'NEW-0001');
  assert.equal((await sync(op, 'TAG', { animal_id: 4, new_tag_code: 'CAP-000001', reason: 'HILANG' })).status, 'DITOLAK');
  const list = (await call('GET', '/animals?q=NEW-0001', null, op)).data.items;
  assert.deepEqual(list[0].previous_tags, ['CAP-000001']);
  assert.equal((await call('GET', '/scan/CAP-000002', null, op)).error_code, '403'); // farm 2, petugas hanya farm 1
  assert.equal((await call('GET', '/scan/TIDAK-ADA', null, op)).error_code, '404');
});

test('pindah kandang semua peran; ubah status Owner/FM; batal status hanya Owner', async () => {
  const op = await tokenOf('petugas@caprina.test');
  const fm = await tokenOf('manager@caprina.test');
  const owner = await tokenOf('owner@caprina.test');
  const move = (tok, to) => sync(tok, 'MOVEMENT', { animal_id: 7, movement_type: 'PINDAH_KANDANG', to_barn_id: to, reason: 'Penyesuaian' });
  assert.equal((await move(op, 3)).status, 'DITERIMA');
  assert.match((await move(op, 4)).message, /peternakan yang sama/);
  const status = (tok) => sync(tok, 'MOVEMENT', { animal_id: 7, movement_type: 'UBAH_STATUS', to_status: 'TERJUAL', reason: 'Dijual' });
  assert.equal((await status(op)).status, 'DITOLAK');
  assert.equal((await status(fm)).status, 'DITERIMA');
  const revert = (tok) => sync(tok, 'MOVEMENT', { animal_id: 7, movement_type: 'BATAL_STATUS', reason: 'Salah catat' });
  assert.equal((await revert(fm)).status, 'DITOLAK');
  assert.equal((await revert(owner)).status, 'DITERIMA');
  assert.match((await sync(op, 'MOVEMENT', { animal_id: 7, movement_type: 'PINDAH_KANDANG', to_barn_id: 1, reason: '' })).message, /Alasan/);
});

test('foto: multipart, idempoten per client_ref_id, jadi foto profil', async () => {
  const op = await tokenOf('petugas@caprina.test');
  const form = () => {
    const f = new FormData();
    f.append('photo', new Blob([JPEG_1PX], { type: 'image/jpeg' }), 'foto.jpg');
    f.append('client_ref_id', '6f1c2b8e-0d4a-4c1e-9b7a-3e5f8a2d1c00'); // UUID seperti crypto.randomUUID() di frontend
    return f;
  };
  const first = await call('POST', '/animals/10/photos', form(), op);
  const again = await call('POST', '/animals/10/photos', form(), op);
  assert.equal(first.data.id, again.data.id);
  const detail = (await call('GET', '/animals/10', null, op)).data;
  assert.equal(detail.main_photo_id, first.data.id);
  const { url } = (await call('GET', `/photos/${first.data.id}/url`, null, op)).data;
  // URL bertanda tangan bisa dibuka tanpa token; tanda tangan palsu ditolak
  assert.equal((await fetch(new URL(url, API_URL))).headers.get('content-type'), 'image/jpeg');
  assert.equal((await fetch(new URL(url.replace(/sig=../, 'sig=00'), API_URL))).status, 403);
  const bad = new FormData();
  bad.append('photo', new Blob(['x'], { type: 'text/plain' }));
  assert.equal((await call('POST', '/animals/10/photos', bad, op)).error_code, '400');
});
