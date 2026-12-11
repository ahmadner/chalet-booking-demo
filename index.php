<?php
require_once __DIR__ . '/db.php';
chalet_db();
demo_head('Chalet booking platform (demo) | Live availability and secure booking', 'Live demo of a chalet booking site: availability calendar, weekend pricing, extras, double-booking protection and an admin dashboard. Built by Ahmad Nueirat.', '#0f766e');
?>
<meta name="csrf" content="<?= h(csrf_token()) ?>">
<?php demo_banner('chalet', 'PHP 8 · SQLite · JS calendar · CSRF + rate limiting · Admin panel'); ?>
<header class="topnav">
  <div class="wrap">
    <a class="brand" href="./"><span class="brand-mark">⌂</span> Wadi Chalets</a>
    <nav><a href="./" class="active">Chalets</a><a href="admin.php">Admin dashboard</a></nav>
  </div>
</header>

<section class="chalet-hero">
  <div class="wrap">
    <h1>Book a private chalet in under a minute</h1>
    <p>Real-time availability, weekend pricing and instant confirmation codes. Try booking one: the dates you pick are locked against double booking.</p>
    <form class="card search" id="search">
      <div><label for="s-in">Check-in</label><input type="date" id="s-in"></div>
      <div><label for="s-out">Check-out</label><input type="date" id="s-out"></div>
      <div><label for="s-guests">Guests</label><select id="s-guests"><?php for ($i = 1; $i <= 20; $i++) echo "<option>$i</option>"; ?></select></div>
      <div style="align-self:end"><button class="btn" style="width:100%">Check availability</button></div>
    </form>
  </div>
</section>

<main class="wrap section">
  <div class="row between" style="margin-bottom:12px"><h2 style="margin:0">Chalets</h2><span class="small muted" id="count"></span></div>
  <div class="grid grid-3" id="list"><div class="skeleton"></div><div class="skeleton"></div><div class="skeleton"></div></div>
</main>

<dialog id="dlg" style="max-width:860px"><div id="dlg-body"></div></dialog>

<style>
  .chalet-hero { background: linear-gradient(135deg, #0f766e, #134e4a 60%, #0f172a); color: #fff; padding: 46px 0 70px; }
  .chalet-hero p { color: #ccfbf1; max-width: 640px; }
  .search { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-top: 18px; color: var(--ink); }
  main.section { margin-top: -40px; }
  .ch-card { cursor: pointer; transition: transform .12s ease; }
  .ch-card:hover { transform: translateY(-3px); }
  .ch-card svg { width: 100%; height: 170px; display: block; }
  .dlg-scene svg { width: 100%; height: 100%; display: block; }
  .ch-body { padding: 14px 16px 16px; }
  .amen { display: flex; flex-wrap: wrap; gap: 6px; margin: 8px 0; }
  .cal-wrap { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
  .cal h4 { margin: 0 0 8px; text-align: center; }
  .cal-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 3px; text-align: center; font-size: 13px; }
  .cal-grid .dow { color: var(--muted); font-size: 11px; padding: 4px 0; }
  .day { padding: 7px 0; border-radius: 8px; cursor: pointer; border: 1px solid transparent; }
  .day:hover { border-color: var(--accent); }
  .day.past, .day.booked { color: var(--muted); cursor: not-allowed; text-decoration: line-through; opacity: .55; }
  .day.booked { background: color-mix(in srgb, var(--bad) 12%, transparent); }
  .day.wknd { font-weight: 700; }
  .day.sel { background: var(--accent); color: #fff; }
  .day.range { background: color-mix(in srgb, var(--accent) 22%, transparent); }
  .split { display: grid; grid-template-columns: 1.35fr 1fr; gap: 22px; }
  .quote-line { display: flex; justify-content: space-between; font-size: 14px; padding: 4px 0; }
  .err { color: var(--bad); font-size: 12px; margin-top: 3px; }
  .confirm { text-align: center; padding: 30px 10px; }
  .confirm .code { font: 700 28px ui-monospace, monospace; letter-spacing: .1em; padding: 10px 18px; border: 2px dashed var(--accent); border-radius: 12px; display: inline-block; margin: 10px 0; }
  @media (max-width: 760px) { .search, .split, .cal-wrap { grid-template-columns: 1fr; } }
</style>
<script src="app.js"></script>
<script>
const $ = s => document.querySelector(s);
const iso = d => d.toISOString().slice(0, 10);
const today = new Date(); today.setHours(12, 0, 0, 0);
$('#s-in').min = $('#s-out').min = iso(today);

function scene(hue, seed) {
  const h2 = (hue + 40) % 360;
  return `<svg viewBox="0 0 400 170" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
    <defs><linearGradient id="g${seed}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="hsl(${hue},70%,72%)"/><stop offset="1" stop-color="hsl(${h2},80%,88%)"/></linearGradient></defs>
    <rect width="400" height="170" fill="url(#g${seed})"/>
    <circle cx="${320 - seed * 23 % 120}" cy="45" r="22" fill="hsl(45,100%,75%)" opacity=".9"/>
    <path d="M0 120 Q80 ${70 + seed * 7 % 30} 170 112 T400 100 V170 H0Z" fill="hsl(${hue},35%,45%)" opacity=".75"/>
    <path d="M0 140 Q120 112 240 136 T400 128 V170 H0Z" fill="hsl(${hue},40%,32%)"/>
    <g transform="translate(${130 + seed * 17 % 90},86)"><path d="M0 34 L42 4 L84 34Z" fill="hsl(15,55%,42%)"/><rect x="8" y="34" width="68" height="40" fill="#f8fafc"/><rect x="34" y="50" width="16" height="24" fill="hsl(${hue},40%,30%)"/><rect x="14" y="44" width="14" height="12" fill="hsl(200,70%,70%)"/><rect x="56" y="44" width="14" height="12" fill="hsl(200,70%,70%)"/></g>
    <rect x="${40 + seed * 31 % 60}" y="148" width="90" height="12" rx="6" fill="hsl(195,85%,60%)"/>
  </svg>`;
}

async function loadList() {
  const p = new URLSearchParams({ action: 'list', guests: $('#s-guests').value, in: $('#s-in').value, out: $('#s-out').value });
  const d = await api('api.php?' + p);
  $('#count').textContent = `${d.chalets.length} chalet${d.chalets.length === 1 ? '' : 's'} fit ${$('#s-guests').value} guest(s)`;
  $('#list').innerHTML = d.chalets.map(c => `
    <article class="card pad-0 ch-card" data-slug="${esc(c.slug)}" tabindex="0">
      ${scene(c.hue, c.id)}
      <div class="ch-body">
        <div class="row between"><h3 style="margin:0">${esc(c.name)}</h3><span class="small">★ ${c.rating}</span></div>
        <div class="small muted">${esc(c.location)} · up to ${c.capacity} guests · ${c.bedrooms} bedrooms</div>
        <div class="amen">${c.amenities.slice(0, 3).map(a => `<span class="badge gray">${esc(a)}</span>`).join('')}</div>
        <div class="row between"><span><strong>$${c.price_weekday}</strong> <span class="small muted">/ night · $${c.price_weekend} Thu–Fri</span></span>
        ${c.available === null ? '' : c.available ? '<span class="badge ok">Available</span>' : '<span class="badge bad">Booked</span>'}</div>
      </div></article>`).join('') || '<div class="card empty">No chalet fits that many guests.</div>';
}

let cur = null, sel = { a: null, b: null }, extras = new Set();

async function openChalet(slug) {
  cur = await api('api.php?action=chalet&slug=' + encodeURIComponent(slug));
  cur.bookedSet = new Set(cur.booked);
  sel = { a: $('#s-in').value || null, b: $('#s-out').value || null };
  if (sel.a && sel.b && rangeBlocked(sel.a, sel.b)) sel = { a: null, b: null };
  extras = new Set();
  renderDialog();
  $('#dlg').showModal();
  quote();
}

function rangeBlocked(a, b) {
  for (let d = new Date(a + 'T12:00'); iso(d) < b; d.setDate(d.getDate() + 1)) if (cur.bookedSet.has(iso(d))) return true;
  return false;
}

function month(offset) {
  const first = new Date(today.getFullYear(), today.getMonth() + offset, 1, 12);
  const days = new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate();
  let html = `<div class="cal"><h4>${first.toLocaleString('en', { month: 'long', year: 'numeric' })}</h4><div class="cal-grid">`;
  html += ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'].map(d => `<div class="dow">${d}</div>`).join('');
  html += '<div></div>'.repeat(first.getDay());
  for (let i = 1; i <= days; i++) {
    const d = new Date(first.getFullYear(), first.getMonth(), i, 12), k = iso(d);
    const cls = ['day'];
    if (k < iso(today)) cls.push('past'); else if (cur.bookedSet.has(k)) cls.push('booked');
    if ([4, 5].includes(d.getDay())) cls.push('wknd');
    if (k === sel.a || k === sel.b) cls.push('sel'); else if (sel.a && sel.b && k > sel.a && k < sel.b) cls.push('range');
    html += `<div class="${cls.join(' ')}" data-day="${k}" title="${cls.includes('booked') ? 'Booked' : ''}">${i}</div>`;
  }
  return html + '</div></div>';
}

function renderDialog() {
  const c = cur;
  $('#dlg-body').innerHTML = `
    <div class="dlg-scene" style="height:180px;overflow:hidden">${scene(c.hue, c.id)}</div>
    <div class="dialog-body">
      <div class="row between"><h2 style="margin:0">${esc(c.name)}</h2><button class="btn ghost sm" onclick="document.getElementById('dlg').close()">✕</button></div>
      <p class="muted" style="margin:6px 0 10px">${esc(c.location)} · ${esc(c.description)}</p>
      <div class="amen">${c.amenities.map(a => `<span class="badge gray">${esc(a)}</span>`).join('')}</div>
      <div class="split" style="margin-top:14px">
        <div>
          <h3>1. Pick your dates</h3>
          <div class="cal-wrap" id="cal">${month(0)}${month(1)}</div>
          <p class="small muted" style="margin-top:8px">Bold days are Thu–Fri (weekend rate). Struck-through days are already booked.</p>
          <h3 style="margin-top:14px">2. Add extras</h3>
          ${c.extras.map(e => `<label class="row" style="font-weight:500;margin:6px 0"><input type="checkbox" style="width:auto" data-extra="${e.id}"> ${esc(e.name)} <span class="muted small">+$${e.price} / ${e.per}</span></label>`).join('')}
        </div>
        <div>
          <h3>3. Your booking</h3>
          <div class="card" style="box-shadow:none" id="quote"><p class="muted small" style="margin:0">Select a check-in and a check-out day.</p></div>
          <form id="book" style="margin-top:12px" novalidate>
            <div class="field"><label>Full name</label><input name="name" placeholder="e.g. Sami Odeh" maxlength="60"></div>
            <div class="field"><label>Phone</label><input name="phone" placeholder="+970 59 000 0000"></div>
            <div class="field"><label>Email</label><input name="email" type="email" placeholder="you@example.com"></div>
            <div class="field"><label>Guests (max ${c.capacity})</label><input name="guests" type="number" min="1" max="${c.capacity}" value="${Math.min(+$('#s-guests').value, c.capacity)}"></div>
            <button class="btn" style="width:100%" id="book-btn" disabled>Request booking</button>
            <p class="small muted" style="margin-top:8px">Demo only. Use fake details; no payment is taken and data resets daily.</p>
          </form>
        </div>
      </div>
    </div>`;
}

async function quote() {
  const box = $('#quote'), btn = $('#book-btn');
  if (!sel.a || !sel.b) { btn.disabled = true; box.innerHTML = '<p class="muted small" style="margin:0">Select a check-in and a check-out day.</p>'; return; }
  try {
    const q = await api('api.php?action=quote', { method: 'POST', body: { chalet_id: cur.id, check_in: sel.a, check_out: sel.b, extras: [...extras] } });
    const wk = q.nights.filter(n => n.weekend).length, wd = q.nights.length - wk;
    box.innerHTML = `
      <div class="quote-line"><span>${sel.a} → ${sel.b}</span><strong>${q.nights.length} night${q.nights.length > 1 ? 's' : ''}</strong></div>
      ${wd ? `<div class="quote-line"><span>${wd} × weekday $${cur.price_weekday}</span><span>$${wd * cur.price_weekday}</span></div>` : ''}
      ${wk ? `<div class="quote-line"><span>${wk} × weekend $${cur.price_weekend}</span><span>$${wk * cur.price_weekend}</span></div>` : ''}
      ${q.extras.map(e => `<div class="quote-line"><span>${esc(e.name)}</span><span>$${e.amount}</span></div>`).join('')}
      <hr style="border:0;border-top:1px solid var(--line)">
      <div class="quote-line" style="font-size:17px"><strong>Total</strong><strong>$${q.total}</strong></div>
      ${q.available ? '' : '<p class="err">These dates were just taken. Pick others.</p>'}`;
    btn.disabled = !q.available;
  } catch (e) { box.innerHTML = `<p class="err">${esc(e.message)}</p>`; btn.disabled = true; }
}

document.addEventListener('click', e => {
  const card = e.target.closest('.ch-card'); if (card) return openChalet(card.dataset.slug);
  const day = e.target.closest('.day');
  if (day && !day.classList.contains('past') && !day.classList.contains('booked')) {
    const k = day.dataset.day;
    if (!sel.a || sel.b || k <= sel.a) sel = { a: k, b: null };
    else if (rangeBlocked(sel.a, k)) { toast('That range crosses a booked night.'); sel = { a: k, b: null }; }
    else sel.b = k;
    $('#cal').innerHTML = month(0) + month(1);
    quote();
  }
});
document.addEventListener('change', e => {
  if (e.target.dataset.extra) { e.target.checked ? extras.add(+e.target.dataset.extra) : extras.delete(+e.target.dataset.extra); quote(); }
});
document.addEventListener('submit', async e => {
  if (e.target.id === 'search') { e.preventDefault(); return loadList(); }
  if (e.target.id !== 'book') return;
  e.preventDefault();
  const f = new FormData(e.target), btn = $('#book-btn');
  e.target.querySelectorAll('.err').forEach(x => x.remove());
  btn.disabled = true; btn.textContent = 'Booking…';
  try {
    const r = await api('api.php?action=book', { method: 'POST', body: { chalet_id: cur.id, check_in: sel.a, check_out: sel.b, extras: [...extras], name: f.get('name'), phone: f.get('phone'), email: f.get('email'), guests: +f.get('guests') } });
    $('#dlg-body').innerHTML = `<div class="dialog-body confirm"><div style="font-size:46px">✓</div><h2>Booking requested</h2>
      <p class="muted">${esc(r.chalet)} · ${r.check_in} → ${r.check_out} · $${r.total}</p>
      <div class="code">${esc(r.code)}</div>
      <p class="small muted">Status: pending. Open the <a href="admin.php">admin dashboard</a> (demo / demo1234) to confirm it.</p>
      <button class="btn" onclick="document.getElementById('dlg').close()">Done</button></div>`;
    loadList();
  } catch (err) {
    toast(err.message);
    for (const [k, v] of Object.entries(err.data?.fields || {})) e.target.elements[k]?.insertAdjacentHTML('afterend', `<div class="err">${esc(v)}</div>`);
    btn.disabled = false; btn.textContent = 'Request booking';
    if (err.status === 409) openChalet(cur.slug);
  }
});
document.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.classList.contains('ch-card')) openChalet(e.target.dataset.slug); });
$('#s-in').addEventListener('change', () => { $('#s-out').min = $('#s-in').value; });
loadList();
</script>
<?php demo_foot(); ?>
