// IndexedDB tanpa library. Store:
//  animals  : daftar ternak peternakan pengguna (untuk scan offline), indeks tag_code
//  master   : { kind, data } untuk farms, barns, breeds, vaccine-types, feed-types
//  queue    : antrian transaksi tulis (lihat sync.js), indeks status
//  meta     : { key, value } misalnya waktu unduh terakhir
const NAME = 'caprina';
const VERSION = 1;
let dbp;

function open() {
  dbp ??= new Promise((resolve, reject) => {
    const req = indexedDB.open(NAME, VERSION);
    req.onupgradeneeded = () => {
      const db = req.result;
      const animals = db.createObjectStore('animals', { keyPath: 'id' });
      animals.createIndex('tag_code', 'tag_code', { unique: true });
      db.createObjectStore('master', { keyPath: 'kind' });
      db.createObjectStore('queue', { keyPath: 'client_ref_id' }).createIndex('status', 'status');
      db.createObjectStore('meta', { keyPath: 'key' });
    };
    req.onsuccess = () => {
      // Tab lain meng-upgrade/menghapus database: lepas koneksi agar tidak saling menunggu.
      req.result.onversionchange = () => { req.result.close(); dbp = null; };
      resolve(req.result);
    };
    req.onerror = () => reject(req.error);
  });
  return dbp;
}

async function tx(store, mode, fn) {
  const t = (await open()).transaction(store, mode);
  const result = fn(t.objectStore(store));
  await new Promise((resolve, reject) => { t.oncomplete = resolve; t.onerror = t.onabort = () => reject(t.error); });
  return result instanceof IDBRequest ? result.result : result;
}

export const get = (store, key) => tx(store, 'readonly', (s) => s.get(key));
export const getAll = (store) => tx(store, 'readonly', (s) => s.getAll());
export const byIndex = (store, index, value) => tx(store, 'readonly', (s) => s.index(index).get(value));
export const allByIndex = (store, index, value) => tx(store, 'readonly', (s) => s.index(index).getAll(value));
export const put = (store, value) => tx(store, 'readwrite', (s) => { s.put(value); });
export const del = (store, key) => tx(store, 'readwrite', (s) => { s.delete(key); });

// Ganti seluruh isi store dalam satu transaksi (data yang dihapus di server ikut hilang).
export const replaceAll = (store, values) => tx(store, 'readwrite', (s) => { s.clear(); values.forEach((v) => s.put(v)); });

export const getMeta = async (key) => (await get('meta', key))?.value;
export const setMeta = (key, value) => put('meta', { key, value });

// Hapus data ternak dan master saat logout. Antrian tidak disentuh (logout diblokir jika masih ada isinya).
export async function clearUserData() {
  for (const s of ['animals', 'master', 'meta']) await tx(s, 'readwrite', (st) => { st.clear(); });
}
