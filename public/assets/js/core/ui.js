// Helper tampilan, diambil dari mockup. Semua data dari server/pengguna wajib lewat esc() sebelum masuk innerHTML.
export const $ = (s, root = document) => root.querySelector(s);
export const $$ = (s, root = document) => [...root.querySelectorAll(s)];

export const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

// Ikon dari sprite assets/images/icons.svg (dipakai bersama helper PHP icon()).
export const base = globalThis.CAPRINA_BASE ?? '';
export const icon = (name) =>
  `<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><use href="${base}/assets/images/icons.svg#${name}"/></svg>`;

export const pageIntro = (eyebrow, title, desc, actions = '') =>
  `<div class="page-intro"><div><div class="eyebrow">${eyebrow}</div><h2 class="heading">${title}</h2><div class="subheading">${desc}</div></div><div class="page-actions">${actions}</div></div>`;

export const btn = (label, kind = 'primary', action = 'add', ico = 'plus') =>
  `<button class="btn ${kind === 'primary' ? 'btn-primary' : kind === 'soft' ? 'btn-soft' : ''}" data-action="${action}">${icon(ico)}${label}</button>`;

export const status = (label, kind = 'success') => `<span class="status ${kind}">${esc(label)}</span>`;

export const emptyState = (title, text, ico = 'chart') =>
  `<section class="card card-pad"><div class="empty-state">${icon(ico)}<h3>${title}</h3><p>${text}</p></div></section>`;

// Modal bersama (_partials/modal.php). Tombol submit di foot memakai atribut form="<id form di body>".
export function openModal(title, body, foot = '') {
  $('#modalTitle').textContent = title;
  $('#modalBody').innerHTML = `<div class="modal-body">${body}</div>${foot ? `<div class="modal-foot">${foot}</div>` : ''}`;
  $('#modalBackdrop').classList.add('open');
  return $('#modalBody');
}
export const closeModal = () => $('#modalBackdrop').classList.remove('open');

let toastTimer;
export function toast(msg) {
  const t = $('#toast');
  t.textContent = msg;
  t.classList.add('show');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => t.classList.remove('show'), 2800);
}
