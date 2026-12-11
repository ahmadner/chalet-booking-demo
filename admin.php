<?php
require_once __DIR__ . '/db.php';
chalet_db();
demo_head('Admin dashboard | Chalet booking demo', 'Admin side of the chalet booking demo: bookings, statuses and occupancy.', '#0f766e');
$admin = chalet_is_admin();
?>
<meta name="csrf" content="<?= h(csrf_token()) ?>">
<?php demo_banner('chalet', 'Session auth · CSRF · rate-limited login · role-protected JSON API'); ?>
<header class="topnav">
  <div class="wrap">
    <a class="brand" href="./"><span class="brand-mark">⌂</span> Wadi Chalets <span class="badge gray">Admin</span></a>
    <nav><a href="./">Public site</a><a href="admin.php" class="active">Dashboard</a><?php if ($admin): ?><a href="#" id="logout">Sign out</a><?php endif; ?></nav>
  </div>
</header>
<main class="wrap section" style="padding-top:28px">
<?php if (!$admin): ?>
  <div class="card" style="max-width:400px;margin:30px auto">
    <h2>Admin sign in</h2>
    <p class="small muted">Demo credentials: <code>demo</code> / <code>demo1234</code></p>
    <form id="login">
      <div class="field"><label>Username</label><input name="user" value="demo" autocomplete="username"></div>
      <div class="field"><label>Password</label><input name="pass" type="password" value="demo1234" autocomplete="current-password"></div>
      <button class="btn" style="width:100%">Sign in</button>
    </form>
  </div>
<?php else: ?>
  <div class="grid grid-4" id="stats">
    <div class="card"><div class="stat" data-k="pending">–</div><div class="stat-label">Pending requests</div></div>
    <div class="card"><div class="stat" data-k="upcoming">–</div><div class="stat-label">Upcoming confirmed stays</div></div>
    <div class="card"><div class="stat" data-k="revenue_month">–</div><div class="stat-label">Confirmed revenue this month</div></div>
    <div class="card"><div class="stat" data-k="web_bookings">–</div><div class="stat-label">Bookings made by demo visitors</div></div>
  </div>
  <div class="grid" style="grid-template-columns:2.2fr 1fr;margin-top:18px" id="main-grid">
    <div class="card">
      <div class="row between" style="margin-bottom:10px">
        <h2 style="margin:0">Bookings</h2>
        <div class="row">
          <input id="f-q" placeholder="Guest or code" style="width:150px">
          <select id="f-status" style="width:auto"><option value="">All statuses</option><option>pending</option><option>confirmed</option><option>cancelled</option></select>
          <select id="f-chalet" style="width:auto"><option value="">All chalets</option></select>
          <select id="f-when" style="width:auto"><option value="upcoming">Upcoming</option><option value="">All dates</option></select>
        </div>
      </div>
      <div class="table-wrap"><table><thead><tr><th>Code</th><th>Guest</th><th>Chalet</th><th>Dates</th><th>Total</th><th>Status</th><th></th></tr></thead><tbody id="rows"></tbody></table></div>
    </div>
    <div class="card">
      <h2>Occupancy, next 30 days</h2>
      <div id="occ"></div>
    </div>
  </div>
<?php endif; ?>
</main>
<style>
  .occ-row { margin: 10px 0; } .occ-row .bar { height: 8px; background: var(--line); border-radius: 99px; overflow: hidden; margin-top: 4px; }
  .occ-row .bar i { display: block; height: 100%; background: var(--accent); }
  @media (max-width: 900px) { #main-grid { grid-template-columns: 1fr !important; } }
</style>
<script src="app.js"></script>
<script>
const $ = s => document.querySelector(s);
$('#login')?.addEventListener('submit', async e => {
  e.preventDefault(); const f = new FormData(e.target);
  try { await api('api.php?action=admin_login', { method: 'POST', body: { user: f.get('user'), pass: f.get('pass') } }); location.reload(); }
  catch (err) { toast(err.message); }
});
$('#logout')?.addEventListener('click', async e => { e.preventDefault(); await api('api.php?action=admin_logout', { method: 'POST', body: {} }); location.reload(); });

const badge = s => `<span class="badge ${s === 'confirmed' ? 'ok' : s === 'pending' ? 'warn' : 'bad'}">${s}</span>`;
async function loadStats() {
  const d = await api('api.php?action=admin_stats');
  for (const [k, v] of Object.entries(d.stats)) { const el = document.querySelector(`[data-k="${k}"]`); if (el) el.textContent = (k === 'revenue_month' ? '$' : '') + Number(v || 0).toLocaleString(); }
  $('#occ').innerHTML = d.occupancy.map(o => `<div class="occ-row"><div class="row between small"><span>${esc(o.name)}</span><strong>${Math.min(100, o.pct)}%</strong></div><div class="bar"><i style="width:${Math.min(100, o.pct)}%"></i></div></div>`).join('');
}
let chaletsLoaded = false;
async function loadRows() {
  const p = new URLSearchParams({ action: 'admin_bookings', q: $('#f-q').value, status: $('#f-status').value, chalet: $('#f-chalet').value, when: $('#f-when').value });
  const d = await api('api.php?' + p);
  if (!chaletsLoaded) { $('#f-chalet').insertAdjacentHTML('beforeend', d.chalets.map(c => `<option value="${c.id}">${esc(c.name)}</option>`).join('')); chaletsLoaded = true; }
  $('#rows').innerHTML = d.bookings.map(b => `<tr>
    <td><code>${esc(b.code)}</code>${b.source === 'web' ? ' <span class="badge">new</span>' : ''}</td>
    <td>${esc(b.guest_name)}<div class="small muted">${b.guests} guests</div></td>
    <td class="small">${esc(b.chalet)}</td>
    <td class="small">${b.check_in}<br>${b.check_out}</td>
    <td>$${b.total}</td><td>${badge(b.status)}</td>
    <td class="row" style="flex-wrap:nowrap">
      ${b.status !== 'confirmed' ? `<button class="btn sm ok" data-id="${b.id}" data-s="confirmed">Confirm</button>` : ''}
      ${b.status !== 'cancelled' ? `<button class="btn sm ghost" data-id="${b.id}" data-s="cancelled">Cancel</button>` : ''}
    </td></tr>`).join('') || '<tr><td colspan="7" class="empty">No bookings match.</td></tr>';
}
if ($('#rows')) {
  loadStats(); loadRows();
  ['f-status', 'f-chalet', 'f-when'].forEach(id => $('#' + id).addEventListener('change', loadRows));
  $('#f-q').addEventListener('input', debounce(loadRows));
  document.addEventListener('click', async e => {
    const b = e.target.closest('[data-s]'); if (!b) return;
    await api('api.php?action=admin_status', { method: 'POST', body: { id: +b.dataset.id, status: b.dataset.s } });
    toast(`Booking ${b.dataset.s}.`); loadRows(); loadStats();
  });
}
</script>
<?php demo_foot(); ?>
