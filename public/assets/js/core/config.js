// Satu-satunya saklar API: true = mock-api.js (dev, tanpa backend), false = backend /api/v1.
// Bisa juga diganti tanpa edit file: localStorage.caprinaMock = '0' lalu muat ulang.
export const config = {
  apiBase: '/api/v1',
  useMock: (globalThis.localStorage?.getItem('caprinaMock') ?? '1') === '1',
};
