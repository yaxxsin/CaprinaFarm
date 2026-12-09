// Data contoh untuk mock-api.js (hanya dev). Nama kolom mengikuti erd.md.
// Angka di sini BUKAN nilai bawaan aplikasi. Master vaksin wajib disusun bersama dokter hewan sebelum go-live.
// Kata sandi semua akun contoh ada di MOCK_PASSWORD; hanya berlaku di mock, tidak pernah dikirim ke server.
export const MOCK_PASSWORD = 'caprina123';

export const roles = [
  { id: 1, code: 'OWNER', name: 'Owner' },
  { id: 2, code: 'FARM_MANAGER', name: 'Farm Manager' },
  { id: 3, code: 'OPERATOR', name: 'Petugas Kandang' },
  { id: 4, code: 'VET', name: 'Dokter Hewan' },
];

export const users = [
  { id: 1, role_id: 1, full_name: 'Hendra Wijaya', email: 'owner@caprina.test', phone: '081200000001', must_change_password: false, is_active: true },
  { id: 2, role_id: 2, full_name: 'Sri Rahayu', email: 'manager@caprina.test', phone: '081200000002', must_change_password: false, is_active: true },
  { id: 3, role_id: 3, full_name: 'Dedi Saputra', email: 'petugas@caprina.test', phone: '081200000003', must_change_password: false, is_active: true },
  { id: 4, role_id: 4, full_name: 'drh. Rina Putri', email: 'dokter@caprina.test', phone: '081200000004', must_change_password: false, is_active: true },
  { id: 5, role_id: 3, full_name: 'Agus Nonaktif', email: 'nonaktif@caprina.test', phone: '081200000005', must_change_password: false, is_active: false },
  { id: 6, role_id: 3, full_name: 'Budi Baru', email: 'baru@caprina.test', phone: '081200000006', must_change_password: true, is_active: true },
];

// Owner tidak butuh baris di sini (akses semua farm).
export const user_farms = [
  { user_id: 2, farm_id: 1 },
  { user_id: 3, farm_id: 1 },
  { user_id: 4, farm_id: 1 }, { user_id: 4, farm_id: 2 },
  { user_id: 5, farm_id: 1 },
  { user_id: 6, farm_id: 1 },
];

export const farms = [
  { id: 1, code: 'CAP-A01', name: 'Peternakan Lembang', province: 'Jawa Barat', city: 'Bandung Barat', capacity: 120, weighing_interval_days: 30, status: 'AKTIF' },
  { id: 2, code: 'CAP-B01', name: 'Peternakan Bogor', province: 'Jawa Barat', city: 'Bogor', capacity: 90, weighing_interval_days: 30, status: 'AKTIF' },
  { id: 3, code: 'CAP-C01', name: 'Peternakan Semarang', province: 'Jawa Tengah', city: 'Ungaran', capacity: 80, weighing_interval_days: 21, status: 'AKTIF' },
];

export const barns = [
  { id: 1, farm_id: 1, name: 'Kandang A-01', barn_type: 'INDUKAN', capacity: 40, status: 'AKTIF' },
  { id: 2, farm_id: 1, name: 'Kandang A-02', barn_type: 'PEMBESARAN', capacity: 40, status: 'AKTIF' },
  { id: 3, farm_id: 1, name: 'Kandang A-03', barn_type: 'KARANTINA', capacity: 10, status: 'AKTIF' },
  { id: 4, farm_id: 2, name: 'Kandang B-01', barn_type: 'INDUKAN', capacity: 40, status: 'AKTIF' },
  { id: 5, farm_id: 2, name: 'Kandang B-02', barn_type: 'PEMBESARAN', capacity: 40, status: 'AKTIF' },
  { id: 6, farm_id: 3, name: 'Kandang C-01', barn_type: 'PEMBESARAN', capacity: 40, status: 'AKTIF' },
  { id: 7, farm_id: 3, name: 'Kandang C-02', barn_type: 'PEJANTAN', capacity: 20, status: 'AKTIF' },
];

export const breeds = ['Etawa', 'Boer', 'Jawarandu', 'Kacang', 'Lainnya'].map((name, i) => ({ id: i + 1, name, is_active: true }));

export const vaccine_types = [
  { id: 1, name: 'Vaksin PMK (contoh)', target_disease: 'Penyakit Mulut dan Kuku', default_dose: 2, dose_unit: 'ml', route: 'IM', repeat_interval_days: 180, is_active: true },
  { id: 2, name: 'Vaksin Antraks (contoh)', target_disease: 'Antraks', default_dose: 1, dose_unit: 'ml', route: 'SC', repeat_interval_days: 365, is_active: true },
  { id: 3, name: 'Obat cacing (contoh)', target_disease: 'Cacingan', default_dose: 5, dose_unit: 'ml', route: 'ORAL', repeat_interval_days: 90, is_active: true },
];

export const feed_types = [
  { id: 1, name: 'Hijauan segar', category: 'HIJAUAN', default_unit: 'KG', is_active: true },
  { id: 2, name: 'Konsentrat', category: 'KONSENTRAT', default_unit: 'KG', is_active: true },
  { id: 3, name: 'Silase', category: 'SILASE', default_unit: 'KG', is_active: true },
  { id: 4, name: 'Mineral blok', category: 'MINERAL', default_unit: 'GRAM', is_active: true },
];

// 60 ekor dibangkitkan secara deterministik agar data selalu sama di setiap muat ulang.
const CATEGORIES = ['INDUKAN', 'BAKALAN', 'PEMBESARAN', 'PEJANTAN', 'SIAP_JUAL'];
const NAMES = ['Melati', 'Bima', 'Sekar', 'Jaka', 'Mawar', 'Arjuna', 'Sari', 'Raja', '', ''];
const pad = (n) => String(n).padStart(2, '0');
const isoDay = (y, m, d) => `${y}-${pad(m)}-${pad(d)}`;

export const animals = Array.from({ length: 60 }, (_, k) => {
  const i = k + 1;
  const farm_id = (k % 3) + 1;
  const farmBarns = barns.filter((b) => b.farm_id === farm_id && b.barn_type !== 'KARANTINA');
  const health = i % 17 === 0 ? 'PERAWATAN' : i % 11 === 0 ? 'MONITORING' : i % 23 === 0 ? 'KARANTINA' : 'SEHAT';
  const life = i === 58 ? 'TERJUAL' : i === 59 ? 'MATI' : 'AKTIF';
  return {
    id: i,
    tag_code: `CAP-${String(i).padStart(6, '0')}`,
    national_tag_no: null,
    name: NAMES[k % NAMES.length] || null,
    breed_id: (k % 4) + 1,
    sex: i % 2 ? 'BETINA' : 'JANTAN',
    birth_date: isoDay(2023 + (k % 3), (k % 12) + 1, (k % 27) + 1),
    birth_date_estimated: i % 5 === 0,
    category: CATEGORIES[k % CATEGORIES.length],
    farm_id,
    barn_id: health === 'KARANTINA' && farm_id === 1 ? 3 : farmBarns[k % farmBarns.length].id,
    life_status: life,
    life_status_date: life === 'AKTIF' ? null : '2026-11-12',
    health_status: health,
    origin: i % 4 ? 'INTERNAL' : 'BELI',
    last_weight_kg: (22 + ((i * 7) % 35) + (i % 10) / 10).toFixed(1),
    // Sebagian sengaja > 30 hari agar muncul di "perlu ditimbang".
    last_weighed_at: isoDay(2026, i % 4 ? 12 : 10, (i % 8) + 1),
    deleted_at: null,
  };
});
