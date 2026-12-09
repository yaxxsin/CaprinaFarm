<script type="module" <?= csp_script_nonce() ?>>
// S03 Beranda (UF-14): semua angka dari GET /dashboard/summary. Petugas dan Dokter hewan melihat versi ringkas.
import { session, farmId } from '<?= asset('js/core/shell.js') ?>';
import { $, esc, base, icon, toast } from '<?= asset('js/core/ui.js') ?>';
import { api, qs } from '<?= asset('js/core/api.js') ?>';
import { formatNum, formatDate } from '<?= asset('js/core/format.js') ?>';

const FULL = ['OWNER', 'FARM_MANAGER'].includes(session.user.role);
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des'];
const HEALTH = [['SEHAT', 'Sehat', '#2c9d68'], ['MONITORING', 'Monitoring', '#e3a43b'], ['PERAWATAN', 'Perawatan', '#c95b4c'], ['KARANTINA', 'Karantina', '#aebbb2']];
const CATS = [['INDUKAN', 'Indukan', '#245d43'], ['BAKALAN', 'Bakalan', '#397b5b'], ['PEMBESARAN', 'Pembesaran', '#72a887'], ['PEJANTAN', 'Pejantan', '#a8c8b2'], ['SIAP_JUAL', 'Siap jual', '#d0dfd4']];
const EVENT_ICON = { TIMBANG: 'scale', PERIKSA: 'heart', TUTUP_KASUS: 'heart', VAKSIN: 'heart', REGISTRASI: 'goat', PAKAN: 'leaf', PINDAH_KANDANG: 'barn' };
let period = '6';
const mon = (m) => MONTHS[Number(m.slice(5, 7)) - 1];
const list = (filter) => `${base}/livestock?${new URLSearchParams(filter)}`;
const card = (inner, cls = 'card card-pad viz-card') => `<section class="${cls}">${inner}</section>`;
const head = (title, sub, meta = '') => `<div class="viz-head"><div><h3 class="viz-title">${title}</h3><div class="viz-subtitle">${sub}</div></div>${meta ? `<span class="viz-meta">${meta}</span>` : ''}</div>`;
const kpiCard = (label, ico, value, unit, note, kind = '') => `<div class="kpi-card"><div class="kpi-top"><div class="kpi-label">${label}</div><div class="kpi-icon">${icon(ico)}</div></div>
  <div class="kpi-value">${value} <span class="kpi-unit">${unit}</span></div><div class="kpi-note ${kind}">${note}</div></div>`;

function trendSvg(trend) {
  const vals = trend.map((t) => t.population);
  const yMin = Math.floor(Math.min(...vals) * 0.88 / 5) * 5;
  const yMax = Math.max(yMin + 5, Math.ceil(Math.max(...vals) * 1.08 / 5) * 5);
  const [x0, x1, y0, y1] = [64, 704, 18, 214];
  const xAt = (i) => x0 + (x1 - x0) * (i / Math.max(1, vals.length - 1));
  const yAt = (v) => y1 - ((v - yMin) / (yMax - yMin)) * (y1 - y0);
  const pts = vals.map((v, i) => [xAt(i), yAt(v)]);
  const line = pts.map((p, i) => `${i ? 'L' : 'M'}${p[0].toFixed(1)} ${p[1].toFixed(1)}`).join(' ');
  const grid = [0, 1, 2, 3, 4].map((i) => yMin + (yMax - yMin) * i / 4).map((v) => `<line class="viz-gridline" x1="${x0}" y1="${yAt(v)}" x2="${x1}" y2="${yAt(v)}"/><text class="viz-axis" x="${x0 - 10}" y="${yAt(v) + 4}" text-anchor="end">${formatNum(Math.round(v))}</text>`).join('');
  return `<svg viewBox="0 0 730 258" role="img" aria-label="Grafik tren populasi ternak"><defs><linearGradient id="popGrad" x1="0" x2="0" y1="0" y2="1"><stop offset="0%" stop-color="#6fa984" stop-opacity=".27"/><stop offset="100%" stop-color="#6fa984" stop-opacity=".015"/></linearGradient></defs>
    ${grid}<path class="viz-area" d="${line} L ${x1} ${y1} L ${x0} ${y1} Z"/><path class="viz-line" d="${line}"/>
    ${pts.map((p, i) => `<circle class="viz-point" cx="${p[0]}" cy="${p[1]}" r="5" tabindex="0"><title>${mon(trend[i].month)} ${trend[i].month.slice(0, 4)} · ${formatNum(vals[i])} ekor</title></circle><text class="viz-axis" x="${p[0]}" y="242" text-anchor="middle">${mon(trend[i].month)}</text>`).join('')}</svg>`;
}

function render(s) {
  const k = s.kpi;
  const total = HEALTH.reduce((t, [key]) => t + s.health[key], 0);
  let acc = 0;
  const stops = HEALTH.map(([key, , c]) => { const a = acc; acc += s.health[key]; return `${c} ${(a / (total || 1) * 100).toFixed(2)}% ${(acc / (total || 1) * 100).toFixed(2)}%`; }).join(',');
  const alerts = card(`<div class="card-head"><div><h3 class="card-title">Peringatan dini</h3><div class="card-meta" style="margin-top:4px">Hal yang perlu ditindaklanjuti</div></div><span class="card-meta">${s.alerts.length} aktif</span></div>
    <div class="alert-list">${s.alerts.length ? s.alerts.map((a) => `<div class="alert ${a.severity === 'danger' ? '' : 'warning'}"><div class="alert-title">${esc(a.title)}</div><div class="alert-text">${esc(a.text)}</div>
      <div class="alert-foot"><span></span><a class="alert-link" href="${list({ alert: a.kind })}">Lihat ternak →</a></div></div>`).join('')
      : '<p class="muted-cell" style="font-size:12px">Tidak ada peringatan. Semua terkendali.</p>'}</div>`, 'card card-pad');
  const health = card(`${head('Status kesehatan ternak', 'Ketuk untuk melihat daftar ternaknya', `${formatNum(total)} ekor`)}
    <div class="donut-layout"><div class="donut-chart" style="background:conic-gradient(${stops})"><div class="donut-center"><strong>${total ? formatNum(s.health.SEHAT / total * 100, 1) : 0}%</strong><span>Sehat</span></div></div>
    <div class="donut-legend">${HEALTH.map(([key, label, c]) => `<a class="donut-legend-row" href="${list({ health_status: key })}"><span class="donut-swatch" style="background:${c}"></span><span>${label}</span><strong>${formatNum(s.health[key])}</strong></a>`).join('')}</div></div>`);
  const activity = card(`<div class="card-head"><div><h3 class="card-title">Aktivitas terbaru</h3><div class="card-meta" style="margin-top:4px">10 kejadian terakhir</div></div></div>
    <div class="activity-list">${s.activities.map((e) => {
      const inner = `<div class="activity-icon">${icon(EVENT_ICON[e.type] || 'clock')}</div><div class="activity-main"><div class="activity-title">${esc(e.title)}${e.tag_code ? ` · ${esc(e.tag_code)}` : ''}</div><div class="activity-desc">${esc(e.desc || '')}${e.by ? ` · ${esc(e.by)}` : ''}</div></div><div class="activity-time">${formatDate(e.at)}</div>`;
      return e.animal_id ? `<a class="activity" href="${base}/livestock/detail?id=${e.animal_id}">${inner}</a>` : `<div class="activity">${inner}</div>`;
    }).join('') || '<p class="muted-cell" style="font-size:12px">Belum ada aktivitas.</p>'}</div>`, 'card card-pad');
  if (!FULL) {
    $('#dash').innerHTML = `<div class="grid dashboard-grid">${alerts}${health}</div><div class="viz-grid">${activity}</div>`;
    return;
  }
  const catMax = Math.max(1, ...CATS.map(([key]) => s.categories[key]));
  const feedMax = Math.max(1, ...s.feed.map((f) => f.kg_per_day)) * 1.12;
  const feedDays = s.feed.filter((f) => f.kg_per_day > 0);
  const wDiff = k.avg_weight_prev == null ? null : k.avg_weight - k.avg_weight_prev;
  $('#dash').innerHTML = `<div class="grid kpi-grid">
    ${kpiCard('Total Populasi', 'goat', formatNum(k.population), 'ekor', `${s.capacity.length} peternakan · ternak aktif`, 'good')}
    ${kpiCard('Survival Rate', 'heart', k.survival_rate == null ? '—' : formatNum(k.survival_rate, 1), '%', 'Target minimum ≥ 90%', k.survival_rate == null || k.survival_rate >= 90 ? 'good' : 'bad')}
    ${kpiCard('Rata-rata Bobot', 'scale', formatNum(k.avg_weight, 1), 'kg', wDiff == null ? 'Belum ada pembanding' : `${wDiff >= 0 ? '+' : '−'}${formatNum(Math.abs(wDiff), 1)} kg dibanding awal periode`)}
    ${kpiCard('Siap Jual', 'check', formatNum(k.ready_to_sell), 'ekor', k.ready_unverified ? `${k.ready_unverified} ekor perlu verifikasi bobot` : 'Bobot terverifikasi ≤ 7 hari', k.ready_unverified ? 'warn' : 'good')}</div>
    <section class="card card-pad"><div class="viz-head"><div><div class="viz-kicker">Visual analytics</div><h3 class="viz-title" style="margin-top:6px">Tren populasi ternak</h3><div class="viz-subtitle">Ternak aktif di akhir tiap bulan · ${period} bulan terakhir</div></div>
      <div class="head-actions"><select class="field" id="period" aria-label="Periode" style="height:36px;min-width:112px;font-size:11px"><option value="6">6 bulan</option><option value="12">12 bulan</option></select></div></div>
      <div class="trend-plot">${trendSvg(s.trend)}</div>
      <div class="viz-legend"><span class="viz-legend-item"><span class="viz-swatch"></span>Populasi aktual</span><span class="viz-meta" style="margin-left:auto">Terakhir: <strong style="color:var(--green-900)">${formatNum(s.trend.at(-1).population)} ekor</strong></span></div></section>
    <div class="grid dashboard-grid" style="margin-top:22px">${alerts}${health}</div>
    <div class="viz-grid">
      ${card(`${head('Komposisi populasi', 'Ketuk kategori untuk melihat ternaknya', `${formatNum(k.population)} ekor`)}<div class="bar-list">${CATS.map(([key, label, c]) => `<a class="bar-row" href="${list({ category: key })}"><span class="bar-name">${label}</span><div class="bar-track"><div class="bar-fill" style="width:${s.categories[key] / catMax * 100}%;background:${c}"></div></div><span class="bar-value">${formatNum(s.categories[key])}</span></a>`).join('')}</div>`)}
      ${card(`${head('Kapasitas peternakan', 'Populasi dibanding kapasitas farm', `${s.capacity.length} farm`)}<div class="farm-performance">${s.capacity.map((f) => `<div><div class="farm-performance-row"><span class="farm-performance-name" title="${esc(f.name)}">${esc(f.name.replace('Peternakan ', ''))}</span><div class="farm-capacity-track"><div class="farm-capacity-fill" style="width:${Math.min(100, f.population / f.capacity * 100)}%"></div></div><span class="farm-capacity-value">${formatNum(f.population)} ekor</span></div><div class="farm-capacity-note">Kapasitas terpakai ${Math.round(f.population / f.capacity * 100)}% · ${formatNum(Math.max(0, f.capacity - f.population))} slot tersedia</div></div>`).join('')}</div>`)}
    </div>
    <div class="viz-grid">
      ${card(`${head('Konsumsi pakan harian', 'Rata-rata per bulan (kg/hari)')}<div class="feed-bars">${s.feed.map((f) => `<div class="feed-bar-col"><span class="feed-bar-value">${formatNum(Math.round(f.kg_per_day))}</span><div class="feed-bar" style="height:${f.kg_per_day / feedMax * 145}px" title="${mon(f.month)}: ${formatNum(f.kg_per_day, 1)} kg/hari"></div><span class="feed-bar-label">${mon(f.month)}</span></div>`).join('')}</div>
        <div class="feed-chart-footer"><span>Rata-rata: <strong style="color:var(--green-900)">${formatNum(Math.round(feedDays.reduce((t, f) => t + f.kg_per_day, 0) / (feedDays.length || 1)))} kg/hari</strong></span><a href="${base}/feeding">Lihat pakan →</a></div>`)}
      ${activity}
    </div>`;
  $('#period').value = period;
  $('#period').addEventListener('change', (e) => { period = e.target.value; load(); });
}

let seq = 0;
async function load() {
  const mine = ++seq;
  try {
    const s = (await api('GET', '/dashboard/summary' + qs({ farm_id: farmId(), period }))).data;
    if (mine === seq) render(s);
  } catch (e) {
    if (mine !== seq) return;
    if (e.code !== 0) return toast(e.message);
    $('#dash').innerHTML = `<section class="card card-pad"><div class="empty-state">${icon('chart')}<h3>Beranda butuh sinyal</h3><p>Angka Beranda dihitung di server. Pencatatan ternak dan pakan tetap bisa dilakukan tanpa sinyal.</p></div></section>`;
  }
}

$('#btnRegister').classList.toggle('hidden', session.user.role === 'VET');
$('#dashSub').textContent = FULL ? 'KPI, tren populasi, peringatan dini, dan aktivitas terbaru.' : 'Peringatan dini, status kesehatan, dan aktivitas terbaru.';
addEventListener('caprina:farmchange', load);
addEventListener('online', load);
load();
</script>
