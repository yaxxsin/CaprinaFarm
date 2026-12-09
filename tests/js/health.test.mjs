// Fase 3: timbang, kesehatan, vaksin. Jalankan: node --test tests/js/*.test.mjs
import test from 'node:test';
import assert from 'node:assert/strict';
import { weightDeltaText, dueVaccines, recentVaccine, addDays } from '../../public/assets/js/core/format.js';
import { handle } from '../../public/assets/js/core/mock-api.js';
import { MOCK_PASSWORD } from '../../public/assets/js/mock/data.js';

const call = (m, p, body, token) => handle(m, p, body, token, { delay: 0 });
const tokenOf = async (email) => (await call('POST', '/auth/login', { email, password: MOCK_PASSWORD })).data.token;
let n = 0;
const sync = async (token, entity_type, payload) => (await call('POST', '/sync', { device_id: 't', items: [{ client_ref_id: `h-${++n}`, entity_type, payload }] }, token)).data.results[0];
const animal = async (token, id) => (await call('GET', `/animals/${id}`, null, token)).data;
const day = new Date().toISOString().slice(0, 10);

test('teks perubahan bobot, jatuh tempo, dan vaksin ganda', () => {
  assert.equal(weightDeltaText(40, '2026-11-08', 41.8, '2026-12-08'), '+1,8 kg sejak 08 Nov 2026 · 60 g/hari');
  assert.equal(weightDeltaText(40, '2026-12-08', 38, '2026-12-08'), '−2,0 kg sejak 08 Des 2026');
  assert.equal(weightDeltaText(50.4, '2026-12-03', 38, '2026-12-09'), '−12,4 kg sejak 03 Des 2026 · −2.067 g/hari');
  assert.equal(weightDeltaText(0, null, 30, '2026-12-08'), '');
  assert.equal(addDays('2026-12-30', 5), '2027-01-04');
  const st = [{ vaccine_type_id: 1, last_at: '2026-06-05', next_due_date: '2026-12-02' }, { vaccine_type_id: 3, last_at: '2026-12-01', next_due_date: '2027-03-01' }];
  assert.deepEqual(dueVaccines(st, '2026-12-09').map((s) => s.vaccine_type_id), [1]);
  assert.equal(recentVaccine(st, 3, '2026-12-09'), '2026-12-01');
  assert.equal(recentVaccine(st, 1, '2026-12-09'), null);
});

test('timbang: batas bobot dan BCS, timbangan lama tidak menimpa bobot terakhir', async () => {
  const op = await tokenOf('petugas@caprina.test');
  assert.match((await sync(op, 'WEIGHING', { animal_id: 13, weight_kg: 0 })).message, /0,1 dan 150/);
  assert.match((await sync(op, 'WEIGHING', { animal_id: 13, weight_kg: 40, bcs: 3.3 })).message, /BCS/);
  assert.equal((await sync(op, 'WEIGHING', { animal_id: 13, weight_kg: 44.2, bcs: 3.5, weighed_at: `${day}T08:00:00Z` })).status, 'DITERIMA');
  assert.equal((await sync(op, 'WEIGHING', { animal_id: 13, weight_kg: 30, weighed_at: '2026-01-01T08:00:00Z' })).status, 'DITERIMA');
  const a = await animal(op, 13);
  assert.deepEqual([a.last_weight_kg, a.last_weighed_at], ['44.2', day]);
});

test('periksa: petugas terbatas, kasus terbuka → tindak lanjut, tutup Sembuh/Mati', async () => {
  const op = await tokenOf('petugas@caprina.test');
  const vet = await tokenOf('dokter@caprina.test');
  const exam = (tok, p) => sync(tok, 'HEALTH', { animal_id: 16, mode: 'EXAM', ...p });
  assert.equal((await exam(op, { condition: 'PERAWATAN' })).status, 'DITOLAK');
  assert.equal((await exam(op, { condition: 'MONITORING', medicine: 'Antibiotik' })).status, 'DITOLAK');
  assert.equal((await exam(op, { condition: 'SEHAT' })).status, 'DITERIMA');
  assert.equal((await animal(op, 16)).open_case, null); // Sehat tanpa kasus → langsung selesai
  await exam(op, { condition: 'MONITORING', symptom_tags: ['diare'] });
  const opened = (await animal(op, 16)).open_case;
  assert.equal(opened.initial_condition, 'MONITORING');
  await exam(vet, { condition: 'PERAWATAN', diagnosis: 'Enteritis', medicine: 'Sulfa', medicine_dose: '5 ml' });
  const a = await animal(vet, 16);
  assert.deepEqual([a.open_case.id, a.open_case.followups, a.health_status], [opened.id, 1, 'PERAWATAN']);
  assert.equal((await sync(op, 'HEALTH', { animal_id: 16, mode: 'CLOSE', outcome: 'SEMBUH' })).status, 'DITOLAK');
  assert.equal((await sync(vet, 'HEALTH', { animal_id: 16, mode: 'CLOSE', outcome: 'SEMBUH' })).status, 'DITERIMA');
  assert.deepEqual([(await animal(vet, 16)).open_case, (await animal(vet, 16)).health_status], [null, 'SEHAT']);
  // Data awal: ternak 34 sedang Perawatan dengan kasus terbuka; tutup Mati mengubah status hidupnya.
  assert.ok((await animal(vet, 34)).open_case);
  await sync(vet, 'HEALTH', { animal_id: 34, mode: 'CLOSE', outcome: 'MATI' });
  const dead = await animal(vet, 34);
  assert.deepEqual([dead.life_status, dead.open_case], ['MATI', null]);
});

test('vaksin: petugas tidak boleh, batch kedaluwarsa ditolak, jadwal berikutnya dari master', async () => {
  const op = await tokenOf('petugas@caprina.test');
  const vet = await tokenOf('dokter@caprina.test');
  const base = { animal_id: 19, vaccine_type_id: 3, batch_no: 'OC-1', batch_expiry: '2027-06-01', dose: 5, vaccinated_at: '2026-12-01' };
  assert.equal((await sync(op, 'VACCINATION', base)).status, 'DITOLAK');
  assert.match((await sync(vet, 'VACCINATION', { ...base, batch_expiry: '2026-11-30' })).message, /kedaluwarsa/);
  assert.match((await sync(vet, 'VACCINATION', { ...base, batch_no: ' ' })).message, /batch/);
  assert.equal((await sync(vet, 'VACCINATION', base)).status, 'DITERIMA');
  const s = (await animal(vet, 19)).vaccine_status.find((x) => x.vaccine_type_id === 3);
  assert.deepEqual([s.last_at, s.next_due_date], ['2026-12-01', '2027-03-01']); // +90 hari (obat cacing contoh)
});
