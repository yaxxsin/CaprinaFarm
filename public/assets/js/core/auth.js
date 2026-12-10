// Sesi pengguna di perangkat: token, profil, peran, dan peternakan aktif.
const KEY = 'caprinaSession';

let session = (() => {
  try { return JSON.parse(localStorage.getItem(KEY)) || null; } catch { return null; }
})();

const save = () => (session ? localStorage.setItem(KEY, JSON.stringify(session)) : localStorage.removeItem(KEY));

export const getSession = () => session;
export const token = () => session?.token || null;
export const user = () => session?.user || null;
export const isLoggedIn = () => !!session?.token;

// data = respon /auth/login: { token, user: { ..., role, farms: [] } }
export function setSession(data) {
  const farms = data.user.farms || [];
  // Owner mulai dari "Semua Peternakan" (''), peran lain dari farm pertamanya.
  session = { token: data.token, user: data.user, farmId: data.user.role === 'OWNER' ? '' : String(farms[0]?.id ?? '') };
  save();
}

// Profil terbaru dari /auth/me (mis. daftar peternakan berubah); token dan peternakan aktif tetap.
export function setUser(u) {
  if (!session) return;
  session.user = u;
  // peternakan aktif dihapus/dinonaktifkan → kembali ke pilihan awal seperti saat login
  if (session.farmId && !u.farms.some((f) => String(f.id) === session.farmId)) session.farmId = u.role === 'OWNER' ? '' : String(u.farms[0]?.id ?? '');
  save();
}

export function clearSession() { session = null; save(); }

export const hasRole = (...roles) => !!session && roles.includes(session.user.role);

export const activeFarmId = () => session?.farmId ?? '';
export function setActiveFarm(id) { session.farmId = String(id); save(); }
