'use strict';

let csrf = '';
const $ = (s, r = document) => r.querySelector(s);
const money = n => '$ ' + Number(n).toLocaleString('es-AR', { maximumFractionDigits: 0 });
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const fmtDate = d => d ? d.split('-').reverse().join('/') : '';
const MONTHS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
const todayISO = () => new Date().toISOString().slice(0, 10);
const addDays = (iso, n) => { const d = new Date(iso + 'T12:00:00'); d.setDate(d.getDate() + n); return d.toISOString().slice(0, 10); };

async function api(path, method = 'GET', data) {
  const opts = { method, headers: {} };
  if (data !== undefined) { opts.body = JSON.stringify(data); opts.headers['Content-Type'] = 'application/json'; }
  if (method !== 'GET') opts.headers['X-CSRF-Token'] = csrf;
  const res = await fetch('/api' + path, opts);
  const json = await res.json().catch(() => ({}));
  if (res.status === 401 && path !== '/login' && path !== '/me') { showLogin(); throw new Error(json.error || 'Sesión vencida'); }
  if (!res.ok) throw new Error(json.error || 'Error inesperado');
  return json;
}

function toast(msg, err = false) {
  const t = $('#toast');
  t.textContent = msg;
  t.className = 'toast' + (err ? ' err' : '');
  clearTimeout(toast.t);
  toast.t = setTimeout(() => t.classList.add('hidden'), 3200);
}
const guard = fn => async (...a) => { try { await fn(...a); } catch (e) { toast(e.message, true); } };

// ---------- Sesión ----------
function showLogin() { $('#app-view').classList.add('hidden'); $('#login-view').classList.remove('hidden'); }
function showApp(user) {
  $('#login-view').classList.add('hidden');
  $('#app-view').classList.remove('hidden');
  $('#user-name').textContent = user.name;
  switchTab('panel');
}

$('#login-form').addEventListener('submit', async e => {
  e.preventDefault();
  const f = new FormData(e.target);
  try {
    const r = await api('/login', 'POST', { email: f.get('email'), password: f.get('password') });
    csrf = r.csrf; $('#login-error').textContent = ''; showApp(r.user);
  } catch (err) { $('#login-error').textContent = err.message; }
});
$('#logout').addEventListener('click', guard(async () => { await api('/logout', 'POST', {}); csrf = ''; showLogin(); }));

// ---------- Tabs ----------
function switchTab(name) {
  document.querySelectorAll('#tabs button').forEach(b => b.classList.toggle('active', b.dataset.tab === name));
  ['panel', 'clientes', 'presupuestos'].forEach(t => $('#tab-' + t).classList.toggle('hidden', t !== name));
  ({ panel: loadDashboard, clientes: loadClients, presupuestos: loadQuotes })[name]().catch(e => toast(e.message, true));
}
$('#tabs').addEventListener('click', e => { if (e.target.dataset.tab) switchTab(e.target.dataset.tab); });

// ---------- Panel ----------
async function loadDashboard() {
  const d = await api('/dashboard');
  const s = d.by_status;
  $('#kpis').innerHTML = [
    ['Clientes', d.clients, ''],
    ['Aceptado', money(s.aceptado.total), s.aceptado.count + ' presupuestos'],
    ['En negociación', money(d.pipeline_total), s.enviado.count + ' enviados' + (d.expired_sent ? ' · ' + d.expired_sent + ' vencido(s)' : '')],
    ['Conversión', d.conversion_pct === null ? '-' : d.conversion_pct + '%', 'aceptados sobre decididos'],
  ].map(([l, v, sub]) => `<div class="kpi"><div class="label">${l}</div><div class="value">${esc(v)}</div><div class="sub">${esc(sub)}</div></div>`).join('');

  const max = Math.max(...d.monthly.map(m => m.total), 1);
  $('#chart-monthly').innerHTML = d.monthly.map(m => {
    const mi = Number(m.month.slice(5, 7)) - 1;
    return `<div class="bar"><div class="amount">${m.total ? money(m.total) : ''}</div><div class="fill" style="height:${Math.round(m.total / max * 82)}%"></div><div class="m">${MONTHS[mi]}</div></div>`;
  }).join('');

  const topMax = Math.max(...d.top_clients.map(c => c.total), 1);
  $('#top-clients').innerHTML = d.top_clients.length
    ? d.top_clients.map(c => `<div class="toprow"><span>${esc(c.client)}</span><strong>${money(c.total)}</strong><div class="track"><i style="width:${Math.round(c.total / topMax * 100)}%"></i></div></div>`).join('')
    : '<p class="muted">Todavía no hay presupuestos aceptados.</p>';
}

// ---------- Clientes ----------
async function loadClients() {
  const q = $('#client-search').value.trim();
  const { clients } = await api('/clients' + (q ? '?q=' + encodeURIComponent(q) : ''));
  const t = $('#clients-table');
  if (!clients.length) { t.innerHTML = '<tr><td class="empty">No hay clientes que coincidan.</td></tr>'; return; }
  t.innerHTML = '<thead><tr><th>Cliente</th><th>Contacto</th><th class="num">Presup.</th><th class="num">Aceptado</th><th></th></tr></thead><tbody>' +
    clients.map(c => `<tr>
      <td><strong>${esc(c.name)}</strong><div class="sub">${esc(c.company)}</div></td>
      <td>${esc(c.email)}<div class="sub">${esc(c.phone)}</div></td>
      <td class="num">${c.quotes_count}</td><td class="num">${money(c.accepted_total)}</td>
      <td class="actions"><button class="btn small" data-edit="${c.id}">Editar</button><button class="btn small danger" data-del="${c.id}" data-name="${esc(c.name)}">Borrar</button></td></tr>`).join('') + '</tbody>';
  t._clients = clients;
}
let searchT;
$('#client-search').addEventListener('input', () => { clearTimeout(searchT); searchT = setTimeout(() => loadClients().catch(e => toast(e.message, true)), 250); });
$('#new-client').addEventListener('click', () => clientDialog());
$('#clients-table').addEventListener('click', guard(async e => {
  const t = e.currentTarget;
  if (e.target.dataset.edit) clientDialog(t._clients.find(c => c.id === Number(e.target.dataset.edit)));
  if (e.target.dataset.del && confirm(`¿Borrar a ${e.target.dataset.name}? Se borran también sus presupuestos.`)) {
    await api('/clients/' + e.target.dataset.del, 'DELETE'); toast('Cliente borrado'); await loadClients();
  }
}));

function openDialog(html) { const f = $('#dlg-form'); f.innerHTML = html; $('#dlg').showModal(); return f; }
const closeDialog = () => $('#dlg').close();

function clientDialog(c = {}) {
  const f = openDialog(`<h2>${c.id ? 'Editar cliente' : 'Nuevo cliente'}</h2>
    <label>Nombre <input name="name" required maxlength="120" value="${esc(c.name)}"></label>
    <div class="row2"><label>Empresa <input name="company" maxlength="120" value="${esc(c.company)}"></label>
    <label>Teléfono <input name="phone" maxlength="60" value="${esc(c.phone)}"></label></div>
    <label>Email <input name="email" type="email" maxlength="190" value="${esc(c.email)}"></label>
    <label>Notas <textarea name="notes" maxlength="2000">${esc(c.notes)}</textarea></label>
    <div class="dlg-actions"><button type="button" class="btn" data-close>Cancelar</button><button class="btn primary" type="submit">Guardar</button></div>`);
  f.onsubmit = guard(async e => {
    e.preventDefault();
    const data = Object.fromEntries(new FormData(f));
    await api(c.id ? '/clients/' + c.id : '/clients', c.id ? 'PUT' : 'POST', data);
    closeDialog(); toast('Cliente guardado'); await loadClients();
  });
  f.querySelector('[data-close]').onclick = closeDialog;
}

// ---------- Presupuestos ----------
const STATUS_LABEL = { borrador: 'Borrador', enviado: 'Enviado', aceptado: 'Aceptado', rechazado: 'Rechazado' };
const NEXT = { borrador: [['enviado', 'Marcar enviado']], enviado: [['aceptado', 'Aceptado'], ['rechazado', 'Rechazado']], aceptado: [], rechazado: [['borrador', 'Reabrir']] };

async function loadQuotes() {
  const st = $('#quote-filter').value;
  const { quotes } = await api('/quotes' + (st ? '?status=' + st : ''));
  const t = $('#quotes-table');
  if (!quotes.length) { t.innerHTML = '<tr><td class="empty">No hay presupuestos con ese filtro.</td></tr>'; return; }
  t.innerHTML = '<thead><tr><th>Nº</th><th>Presupuesto</th><th>Estado</th><th>Válido hasta</th><th class="num">Total</th><th></th></tr></thead><tbody>' +
    quotes.map(q => `<tr>
      <td>${esc(q.number)}</td>
      <td><strong>${esc(q.title)}</strong><div class="sub">${esc(q.client_name)}${q.client_company ? ' · ' + esc(q.client_company) : ''}</div></td>
      <td><span class="badge ${q.status}">${STATUS_LABEL[q.status]}</span>${q.expired ? '<span class="badge vencido">Vencido</span>' : ''}</td>
      <td>${fmtDate(q.valid_until)}</td><td class="num">${money(q.total)}</td>
      <td class="actions">${NEXT[q.status].map(([s, l]) => `<button class="btn small" data-status="${s}" data-id="${q.id}">${l}</button>`).join('')}
        ${q.status === 'borrador' ? `<button class="btn small" data-qedit="${q.id}">Editar</button>` : ''}
        <button class="btn small danger" data-qdel="${q.id}" data-num="${esc(q.number)}">Borrar</button></td></tr>`).join('') + '</tbody>';
}
$('#quote-filter').addEventListener('change', guard(loadQuotes));
$('#new-quote').addEventListener('click', guard(() => quoteDialog()));
$('#quotes-table').addEventListener('click', guard(async e => {
  const d = e.target.dataset;
  if (d.status) { await api(`/quotes/${d.id}/status`, 'POST', { status: d.status }); toast('Estado actualizado'); await loadQuotes(); }
  if (d.qedit) { const { quote } = await api('/quotes/' + d.qedit); await quoteDialog(quote); }
  if (d.qdel && confirm(`¿Borrar el presupuesto ${d.num}?`)) { await api('/quotes/' + d.qdel, 'DELETE'); toast('Presupuesto borrado'); await loadQuotes(); }
}));

async function quoteDialog(q = null) {
  const { clients } = await api('/clients');
  if (!clients.length) { toast('Primero cargá un cliente.', true); return; }
  const items = q ? q.items : [{ description: '', qty: 1, unit_price: 0 }];
  const issued = q ? q.issued_on : todayISO();
  const f = openDialog(`<h2>${q ? 'Editar ' + esc(q.number) : 'Nuevo presupuesto'}</h2>
    <label>Cliente <select name="client_id">${clients.map(c => `<option value="${c.id}" ${q && q.client_id === c.id ? 'selected' : ''}>${esc(c.name)}${c.company ? ' · ' + esc(c.company) : ''}</option>`).join('')}</select></label>
    <label>Título <input name="title" required maxlength="190" value="${q ? esc(q.title) : ''}"></label>
    <div class="row2"><label>Emisión <input name="issued_on" type="date" required value="${issued}"></label>
    <label>Válido hasta <input name="valid_until" type="date" required value="${q ? q.valid_until : addDays(issued, 30)}"></label></div>
    <div><strong>Ítems</strong><div class="items" id="items"></div><button type="button" class="btn small" id="add-item" style="margin-top:8px">Agregar ítem</button></div>
    <div class="total-line" id="total"></div>
    <p class="error" id="qerr"></p>
    <div class="dlg-actions"><button type="button" class="btn" data-close>Cancelar</button><button class="btn primary" type="submit">Guardar</button></div>`);
  const box = f.querySelector('#items');
  const recalc = () => {
    const tot = [...box.children].reduce((a, r) => a + (Number(r.querySelector('[name=qty]').value) || 0) * (Number(r.querySelector('[name=unit_price]').value) || 0), 0);
    f.querySelector('#total').textContent = 'Total: ' + money(tot);
  };
  const addRow = it => {
    const r = document.createElement('div');
    r.className = 'item-row';
    r.innerHTML = `<input name="description" placeholder="Descripción" maxlength="255" required value="${esc(it.description)}">
      <input name="qty" type="number" min="0.01" step="any" required value="${it.qty}">
      <input name="unit_price" type="number" min="0" step="any" required value="${it.unit_price}">
      <button type="button" class="btn small danger" title="Quitar">×</button>`;
    r.querySelector('button').onclick = () => { if (box.children.length > 1) { r.remove(); recalc(); } };
    r.addEventListener('input', recalc);
    box.appendChild(r);
  };
  items.forEach(addRow); recalc();
  f.querySelector('#add-item').onclick = () => { addRow({ description: '', qty: 1, unit_price: 0 }); recalc(); };
  f.querySelector('[data-close]').onclick = closeDialog;
  f.onsubmit = async e => {
    e.preventDefault();
    const fd = new FormData(f);
    const data = {
      client_id: Number(fd.get('client_id')), title: fd.get('title'), issued_on: fd.get('issued_on'), valid_until: fd.get('valid_until'),
      items: [...box.children].map(r => ({ description: r.querySelector('[name=description]').value, qty: Number(r.querySelector('[name=qty]').value), unit_price: Number(r.querySelector('[name=unit_price]').value) })),
    };
    try {
      await api(q ? '/quotes/' + q.id : '/quotes', q ? 'PUT' : 'POST', data);
      closeDialog(); toast('Presupuesto guardado'); await loadQuotes();
    } catch (err) { f.querySelector('#qerr').textContent = err.message; }
  };
}

// ---------- Inicio ----------
(async () => {
  try { const r = await api('/me'); csrf = r.csrf; showApp(r.user); } catch { showLogin(); }
})();
