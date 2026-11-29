/* KABOB HISOB — Telegram Mini App (vanilla ES6, framework yo'q) */
(() => {
  'use strict';

  // ------------------------------------------------------------------ helpers
  const $ = (sel, root = document) => root.querySelector(sel);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const num = (v) => { const n = Number(String(v ?? '').replace(',', '.')); return Number.isFinite(n) ? n : 0; };
  const fmtInt = (v) => Math.round(num(v)).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
  const money = (v) => `${fmtInt(v)} UZS`;
  const qty = (v) => num(v).toFixed(3).replace(/\.?0+$/, '') || '0';
  const kg = (v) => `${qty(v)} kg`;
  const dt = (s) => (s ? `${s.slice(8, 10)}.${s.slice(5, 7)} ${s.slice(11, 16)}` : '');
  const dmy = (s) => (s ? `${s.slice(8, 10)}.${s.slice(5, 7)}.${s.slice(0, 4)}` : '');
  const today = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Tashkent' }).format(new Date());
  const monthStart = () => today().slice(0, 8) + '01';
  const can = (p) => !!state.user && state.user.permissions.includes(p);
  const view = (html) => { $('#view').innerHTML = html; };
  const kpi = (label, value, cls = '', sub = '') =>
    `<div class="card"><div class="kpi-label">${esc(label)}</div><div class="kpi-value ${cls}">${value}</div>${sub ? `<div class="kpi-sub">${sub}</div>` : ''}</div>`;
  // Minimal chiziqli ikonalar (Wallet uslubi)
  const ICONS = {
    home: '<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
    box: '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="m3 8 9 5 9-5M12 13v8"/>',
    flame: '<path d="M12 22c3.9 0 7-2.9 7-6.8 0-3.7-2.6-5.9-4-9.2-1 2-2.1 3-3.6 3.2.3-2.4-.6-4.6-2.1-6.2-.8 4.4-5.3 7.2-5.3 12.2C4 19.1 8.1 22 12 22z"/>',
    receipt: '<path d="M6 2.5h12V21l-3-2-3 2-3-2-3 2z"/><path d="M9 7.5h6M9 11.5h6M9 15.5h3.5"/>',
    chart: '<path d="M4 20V11M10 20V5M16 20v-6M21 20H3"/>',
    plus: '<path d="M12 5v14M5 12h14"/>',
    down: '<path d="M12 4v11m-5-5 5 5 5-5M5 20h14"/>',
    coins: '<circle cx="12" cy="12" r="9"/><path d="M14.8 9.4c-.5-.9-1.5-1.4-2.8-1.4-1.6 0-2.8.8-2.8 1.9s1.2 1.7 2.8 2 2.8.9 2.8 2-1.2 2-2.8 2c-1.3 0-2.4-.5-2.9-1.5M12 6.2V8m0 8v1.8"/>',
    up: '<path d="m3 16 6-6 4 4 8-8M15 6h6v6"/>',
    trend: '<path d="M3 20h18M7 16V9m5 7V5m5 11v-4"/>',
    scale: '<path d="M6 20h12M12 4v16M5 8h14M5 8l-2.5 6a3 3 0 0 0 5 0zM19 8l-2.5 6a3 3 0 0 0 5 0z"/>',
    alert: '<path d="M12 3 2 20h20zM12 10v4M12 17.5v.01"/>',
    chevron: '<path d="m9 6 6 6-6 6"/>',
    moon: '<path d="M20.5 13.5A8.5 8.5 0 1 1 10.5 3.5a6.6 6.6 0 0 0 10 10z"/>',
    logout: '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
    gear: '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
  };
  const ic = (name) => `<svg class="ic" viewBox="0 0 24 24" aria-hidden="true">${ICONS[name] || ''}</svg>`;
  const tg = () => (window.Telegram && window.Telegram.WebApp) || null;
  const haptic = (kind) => { try { const t = tg(); if (t && t.HapticFeedback) t.HapticFeedback.notificationOccurred(kind); } catch (_) { /* yo'q */ } };
  /** Wallet ro'yxat qatori: rangli dumaloq ikona, nom, izoh, o'ng tomonda qiymat. */
  const assetRow = ({ icon, tint, title, sub = '', value = '', valueCls = '', href = '', cls = '', labelCls = 'name' }) => {
    const tag = href ? 'a' : 'div';
    return `<${tag} class="item has-avatar ${cls}"${href ? ` href="${href}"` : ''}>
      <span class="avatar" style="--tint:${tint}">${icon}</span>
      <div class="main"><div class="${labelCls}">${esc(title)}</div>${sub ? `<div class="meta">${sub}</div>` : ''}</div>
      <div class="amount ${valueCls}">${value}</div>${href ? `<span class="chev">${ic('chevron')}</span>` : ''}
    </${tag}>`;
  };
  const unitLabel = { kg: 'kg', litr: 'litr', dona: 'dona' };
  const CATS = { meat: 'Go\'sht', flour: 'Un', fat: 'Yog\'', vegetable: 'Sabzavot', spice: 'Ziravor', fuel: 'Yoqilg\'i', packaging: 'Qadoq/sixi', other: 'Boshqa' };
  const TYPES = { kabob: 'Kabob', somsa: 'Somsa', other: 'Boshqa' };

  const API = 'api'; // nisbiy yo'l: index.html bilan bir papkada, /api/* -> index.php
  const state = { user: null, csrf: '', products: [], ingredients: [], period: 'day', invTab: 'stock', salesDate: today(), prodMonth: monthStart() };

  // ------------------------------------------------------------------ api & ui
  async function api(method, path, body) {
    const opts = { method, credentials: 'same-origin', headers: { Accept: 'application/json' } };
    if (body !== undefined) {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(body);
    }
    if (method !== 'GET') opts.headers['X-CSRF-Token'] = state.csrf;
    let res;
    try {
      res = await fetch(`${API}${path}`, opts);
    } catch (e) {
      throw Object.assign(new Error('Tarmoq xatosi. Internetni tekshirib, qayta urinib ko\'ring.'), { status: 0 });
    }
    let json;
    try {
      json = await res.json();
    } catch (e) {
      throw Object.assign(new Error(`Server javobi noto'g'ri (HTTP ${res.status})`), { status: res.status });
    }
    if (!res.ok || !json.ok) {
      const err = new Error(json.message || 'Noma\'lum xatolik');
      err.status = res.status;
      err.errors = json.errors || null;
      throw err;
    }
    return json.data;
  }

  function toast(message, kind = 'info') {
    const el = document.createElement('div');
    el.className = `toast ${kind}`;
    el.textContent = message;
    $('#toasts').appendChild(el);
    if (kind === 'success' || kind === 'error') haptic(kind);
    setTimeout(() => el.remove(), kind === 'error' ? 5200 : 2800);
  }

  function errorToast(e) {
    let msg = e.message;
    if (e.errors) {
      const details = Object.values(e.errors).filter(Boolean);
      if (details.length) msg += ': ' + details.join('; ');
    }
    toast(msg, 'error');
    if (e.status === 401 || e.status === 419) {
      // Sessiya tugagan — qayta kirish
      setTimeout(() => bootstrap(), 600);
    }
  }

  function confirmBox(message) {
    const tg = window.Telegram && window.Telegram.WebApp;
    if (tg && typeof tg.showConfirm === 'function') {
      return new Promise((resolve) => tg.showConfirm(message, (ok) => resolve(!!ok)));
    }
    return Promise.resolve(window.confirm(message));
  }

  function openModal(title, html, onMount) {
    $('#modalTitle').textContent = title;
    // Har ochilishda yangi body elementi: oldingi modalning listenerlari qolib ketmasligi uchun
    const old = $('#modalBody');
    const body = old.cloneNode(false);
    old.replaceWith(body);
    body.innerHTML = html;
    $('#modal').hidden = false;
    const close = () => { $('#modal').hidden = true; body.innerHTML = ''; };
    if (onMount) onMount(body, close);
    return close;
  }
  $('#modalClose').addEventListener('click', () => { $('#modal').hidden = true; });
  $('#modal').addEventListener('click', (e) => { if (e.target.id === 'modal') $('#modal').hidden = true; });

  /** Forma maydonlaridan yig'ish: [data-f] atributli elementlar. */
  function readForm(root) {
    const out = {};
    root.querySelectorAll('[data-f]').forEach((el) => {
      const key = el.dataset.f;
      if (el.type === 'checkbox') out[key] = el.checked;
      else out[key] = el.value.trim();
    });
    return out;
  }

  /** Qatorli ro'yxat (masalliq, mahsulot). Qator ma'lumotlari state'da saqlanadi, qayta chizish faqat qo'shish/o'chirishda. */
  function rowEditor(host, rows, makeRow, onChange) {
    const draw = () => {
      host.innerHTML = rows.map((r, i) => `
        <div class="repeat-row" data-idx="${i}">
          ${makeRow(r, i)}
          <button type="button" class="rm" data-rm="${i}" aria-label="Qatorni o'chirish">×</button>
        </div>`).join('') || '<div class="hint">Qator yo\'q</div>';
    };
    const sync = (e) => {
      const el = e.target;
      const row = el.closest('[data-idx]');
      if (!row || !el.dataset.k) return;
      rows[Number(row.dataset.idx)][el.dataset.k] = el.value;
      if (onChange) onChange();
    };
    host.addEventListener('input', sync);
    host.addEventListener('change', sync);
    host.addEventListener('click', (e) => {
      const b = e.target.closest('[data-rm]');
      if (!b) return;
      rows.splice(Number(b.dataset.rm), 1);
      draw();
      if (onChange) onChange();
    });
    draw();
    return { add(r) { rows.push(r); draw(); if (onChange) onChange(); }, draw };
  }

  function setBusy(btn, busy, label) {
    btn.disabled = busy;
    if (busy) { btn.dataset.label = btn.textContent; btn.textContent = '…'; } else if (btn.dataset.label) { btn.textContent = label || btn.dataset.label; }
  }

  // ------------------------------------------------------------------ auth & shell
  async function bootstrap() {
    const tg = window.Telegram && window.Telegram.WebApp;
    if (tg) { try { tg.ready(); tg.expand(); } catch (_) { /* ignore */ } }
    try {
      const me = await api('GET', '/auth/me');
      if (me.user) return enterApp(me);
    } catch (_) { /* tarmoq — pastda ko'rsatiladi */ }
    if (tg && tg.initData) {
      try {
        const r = await api('POST', '/auth/telegram', { initData: tg.initData });
        return enterApp(r);
      } catch (e) {
        return showLogin(e.message);
      }
    }
    showLogin();
  }

  function enterApp(data) {
    state.user = data.user;
    state.csrf = data.csrf;
    $('#userLine').textContent = `${data.user.full_name} · ${data.user.role_name}`;
    buildNav();
    loadRefs().then(navigate).catch(errorToast);
  }

  async function loadRefs() {
    const [products, ingredients] = await Promise.all([api('GET', '/products'), api('GET', '/ingredients')]);
    state.products = products;
    state.ingredients = ingredients;
  }

  function showLogin(message = '') {
    state.user = null;
    $('#userLine').textContent = 'Kirish';
    $('#bottomnav').innerHTML = '';
    const tg = window.Telegram && window.Telegram.WebApp;
    view(`
      <div class="login stack">
        <div class="card stack" style="padding:22px">
          <div class="logo-big">🍢</div>
          <div class="h-title" style="text-align:center;margin:0">KABOB HISOB</div>
          <p class="muted" style="text-align:center;margin:0">Oshxonaning ichki hisob-kitobi va boshqaruvi</p>
          ${tg && tg.initData
            ? '<button class="btn block" id="tgLogin">Telegram orqali kirish</button>'
            : '<p class="hint" style="text-align:center">Ilovani Telegram ichidan oching.</p>'}
          ${message ? `<div class="err" style="text-align:center">${esc(message)}</div>` : ''}
          <details>
            <summary class="hint">Test rejimi (lokal)</summary>
            <div class="field" style="margin-top:10px"><label for="devId">Telegram ID</label>
              <input class="input" id="devId" inputmode="numeric" placeholder="masalan 111111"></div>
            <button class="btn secondary block" id="devLogin">Test kirish</button>
          </details>
        </div>
      </div>`);
    const tgBtn = $('#tgLogin');
    if (tgBtn) tgBtn.addEventListener('click', () => bootstrap());
    $('#devLogin').addEventListener('click', async (e) => {
      const btn = e.currentTarget;
      setBusy(btn, true);
      try {
        const r = await api('POST', '/auth/dev-login', { telegram_id: Number($('#devId').value) });
        enterApp(r);
      } catch (err) {
        errorToast(err);
        setBusy(btn, false);
      }
    });
  }

  const NAV = [
    { href: '#/home', label: 'Bosh sahifa', ico: 'home', perm: 'dashboard.view' },
    { href: '#/inventory', label: 'Ombor', ico: 'box', perm: 'inventory.view' },
    { href: '#/production', label: 'Ishlab chiqarish', ico: 'flame', perm: 'production.view' },
    { href: '#/sales', label: 'Savdo', ico: 'receipt', perm: 'sales.view' },
    { href: '#/reports', label: 'Hisobot', ico: 'chart', perm: 'reports.view' },
  ];

  function buildNav() {
    $('#bottomnav').innerHTML = NAV.filter((n) => can(n.perm))
      .map((n) => `<a href="${n.href}" data-href="${n.href}"><span class="ico">${ic(n.ico)}</span>${esc(n.label)}</a>`).join('');
  }

  function markNav(hash) {
    document.querySelectorAll('#bottomnav a').forEach((a) => a.classList.toggle('active', a.dataset.href === hash));
  }

  // ------------------------------------------------------------------ router
  const ROUTES = [
    [/^#\/home$/, pageHome, 'dashboard.view'],
    [/^#\/inventory$/, pageInventory, 'inventory.view'],
    [/^#\/production$/, pageProduction, 'production.view'],
    [/^#\/sales$/, pageSales, 'sales.view'],
    [/^#\/reports$/, pageReports, 'reports.view'],
    [/^#\/expenses$/, pageExpenses, 'expenses.view'],
    [/^#\/product\/(\d+)$/, pageProduct, 'recipes.view'],
    [/^#\/admin$/, pageAdmin, 'users.manage'],
  ];

  async function navigate() {
    if (!state.user) return;
    let hash = location.hash || '#/home';
    if (!ROUTES.some(([re]) => re.test(hash))) hash = '#/home';
    if (location.hash !== hash) history.replaceState(null, '', hash);
    $('#modal').hidden = true; // sahifa almashganda ochiq oyna yopiladi
    markNav(hash.startsWith('#/product') ? '' : hash);
    syncBackButton(hash);
    const [re, fn, perm] = ROUTES.find(([r]) => r.test(hash));
    if (!can(perm)) {
      view('<div class="center muted">Bu bo\'lim sizga ochiq emas.</div>');
      return;
    }
    view('<div class="center muted">Yuklanmoqda…</div>');
    const m = hash.match(re);
    try {
      await fn(m[1]);
    } catch (e) {
      view(`<div class="center"><div class="err">${esc(e.message)}</div><button class="btn secondary small" style="margin-top:12px" onclick="location.reload()">Qayta yuklash</button></div>`);
      errorToast(e);
    }
  }
  window.addEventListener('hashchange', navigate);

  /** Pastki menyuda yo'q sahifalarda Telegram'ning "Orqaga" tugmasini ko'rsatish. */
  function syncBackButton(hash) {
    const t = tg();
    if (!t || !t.BackButton) return;
    const inner = !NAV.some((n) => n.href === hash);
    try { if (inner) t.BackButton.show(); else t.BackButton.hide(); } catch (_) { /* eski versiya */ }
  }

  function rerender() { return navigate(); }

  // ------------------------------------------------------------------ BOSH SAHIFA
  async function pageHome() {
    const period = state.period;
    const [d] = await Promise.all([api('GET', `/dashboard?period=${period}`), loadRefsSilent()]);
    const t = d.totals;
    const fin = can('dashboard.finance');
    const pLabel = { day: 'Kun', week: 'Hafta', month: 'Oy' };
    const max = Math.max(1, ...d.daily.map((x) => x.revenue));
    const bars = d.daily.map((x, i) => {
      const w = 300 / Math.max(d.daily.length, 1);
      const h = Math.max(2, (x.revenue / max) * 96);
      return `<rect class="bar" x="${(i * w + w * 0.18).toFixed(1)}" y="${(110 - h).toFixed(1)}" width="${(w * 0.64).toFixed(1)}" height="${h.toFixed(1)}" rx="3"><title>${esc(x.day)}: ${money(x.revenue)}</title></rect>`
        + (d.daily.length <= 10 ? `<text class="lbl" x="${(i * w + w / 2).toFixed(1)}" y="124" text-anchor="middle">${esc(x.day.slice(8, 10))}</text>` : '');
    }).join('');
    const emoji = (type) => (type === 'kabob' ? '🍢' : type === 'somsa' ? '🥟' : '🍽️');
    const tint = (type) => (type === 'kabob' ? '#ff9500' : type === 'somsa' ? '#ffcc00' : '#8e8e93');
    const tiles = state.products.filter((p) => p.is_active).map((p) => assetRow({
      icon: emoji(p.product_type), tint: tint(p.product_type), title: p.name, href: `#/product/${p.id}`, cls: 'tile',
      sub: `Tayyor: ${p.finished_stock} dona${p.has_recipe ? '' : ' · <span class="badge warn">Retsept yo\'q</span>'}`,
      value: money(p.sale_price),
    })).join('');
    const sign = (v) => (v >= 0 ? 'pos' : 'neg');
    const metrics = [
      fin && { icon: ic('up'), tint: '#34c759', title: 'Yalpi foyda', sub: 'Savdo − sotilgan tannarx', value: money(t.gross_profit), valueCls: sign(t.gross_profit) },
      fin && { icon: ic('trend'), tint: '#007aff', title: 'Sof foyda', sub: 'Yalpi foyda − xarajat', value: money(t.net_profit), valueCls: sign(t.net_profit) },
      fin && { icon: ic('receipt'), tint: '#5856d6', title: 'Sotilgan tannarx', sub: `Ishlab chiqarish: ${money(t.input_cost)}`, value: money(t.cogs) },
      { icon: ic('coins'), tint: '#ff3b30', title: 'Xarajatlar', value: money(t.expenses), href: can('expenses.view') ? '#/expenses' : '' },
      { icon: ic('flame'), tint: '#ff9500', title: 'Ishlab chiqarildi', sub: `Sotildi: ${t.sold} dona`, value: `${t.produced} dona` },
      { icon: ic('scale'), tint: '#af52de', title: 'Go\'sht sarfi', sub: `Tozalashda yo'qotish: ${kg(d.meat.trim_loss_kg)}`, value: kg(d.meat.used_kg) },
    ].filter(Boolean).map((m) => assetRow({ ...m, labelCls: 'name kpi-label' })).join('');
    const stockRows = d.stock.finished.map((f) => assetRow({
      icon: emoji(f.product_type), tint: tint(f.product_type), title: f.name,
      sub: fin ? `Qiymati: ${money(f.value)}` : 'Tayyor mahsulot', value: `${fmtInt(f.qty)} dona`,
    })).join('');
    const low = d.stock.ingredients_low.map((i) => assetRow({
      icon: ic('alert'), tint: '#ff3b30', title: i.name, sub: `Minimal: ${kg(i.min_stock)}`, value: kg(i.stock), valueCls: 'neg',
    })).join('');
    const action = (id, icon, label, href = '') => (href
      ? `<a class="action" href="${href}"><span class="circle">${ic(icon)}</span>${label}</a>`
      : `<button class="action" id="${id}"><span class="circle">${ic(icon)}</span>${label}</button>`);
    const actions = [
      can('sales.manage') && action('qSale', 'receipt', 'Savdo'),
      can('production.manage') && action('qProd', 'flame', 'Ishlab'),
      can('inventory.manage') && action('qBuy', 'down', 'Kirim'),
      can('expenses.view') && action('', 'coins', 'Xarajat', '#/expenses'),
    ].filter(Boolean).join('');
    const [whole, cur] = [fmtInt(t.revenue), 'UZS'];

    view(`
      <div class="seg" role="tablist">${['day', 'week', 'month'].map((p) =>
        `<button data-period="${p}" class="${p === period ? 'active' : ''}">${pLabel[p]}</button>`).join('')}</div>

      <div class="card hero">
        <div class="kpi-label">Sof savdo</div>
        <div class="balance">${whole} <span class="cur">${cur}</span></div>
        <div class="kpi-sub">${t.sales_count} ta chek · o'rtacha ${money(t.average_check)}</div>
        <div class="kpi-sub">${esc(dmy(d.period.from))}${d.period.from !== d.period.to ? ' — ' + esc(dmy(d.period.to)) : ''}</div>
      </div>
      ${actions ? `<div class="actions">${actions}</div>` : ''}

      <h2 class="section">Ko'rsatkichlar</h2>
      <div class="list">${metrics}</div>

      <h2 class="section">Kabob va somsa</h2>
      <div class="list">${tiles || '<div class="muted">Mahsulotlar yo\'q</div>'}</div>

      <h2 class="section">Kunlik savdo</h2>
      <div class="card">
        ${d.daily.length
          ? `<svg class="chart" viewBox="0 0 300 130" preserveAspectRatio="none" role="img" aria-label="Kunlik savdo grafigi">${bars}</svg>`
          : '<div class="muted small">Bu davrda savdo yo\'q</div>'}
      </div>

      <h2 class="section">Tayyor mahsulot qoldig'i</h2>
      <div class="list">${stockRows || '<div class="muted">Qoldiq yo\'q</div>'}</div>
      ${low ? `<h2 class="section">Minimal qoldiq ogohlantirishi</h2><div class="list">${low}</div>` : ''}
      ${can('users.manage') ? `<h2 class="section">Boshqaruv</h2><div class="list">${assetRow({
        icon: ic('gear'), tint: '#8e8e93', title: 'Admin panel', sub: 'Xodimlar, rollar, sozlamalar, audit', href: '#/admin',
      })}</div>` : ''}
    `);

    document.querySelectorAll('[data-period]').forEach((b) => b.addEventListener('click', () => { state.period = b.dataset.period; rerender(); }));
    const qs = $('#qSale'); if (qs) qs.addEventListener('click', () => openSaleModal());
    const qp = $('#qProd'); if (qp) qp.addEventListener('click', () => openProductionModal());
    const qb = $('#qBuy'); if (qb) qb.addEventListener('click', () => { state.invTab = 'purchases'; location.hash = '#/inventory'; openPurchaseModal(); });
  }

  async function loadRefsSilent() {
    try { await loadRefs(); } catch (_) { /* ignore */ }
  }

  // ------------------------------------------------------------------ OMBOR
  async function pageInventory() {
    const tabs = [['stock', 'Qoldiq'], ['purchases', 'Kirim'], ['meat', 'Go\'sht'], ['count', 'Inventar']];
    const tabBar = `<div class="seg">${tabs.filter(([k]) => k !== 'count' || can('inventory.manage')).map(([k, l]) =>
      `<button data-tab="${k}" class="${state.invTab === k ? 'active' : ''}">${l}</button>`).join('')}</div>`;
    let body = '';
    let fab = '';
    if (state.invTab === 'stock') {
      const inv = await api('GET', '/inventory');
      const groups = {};
      inv.items.forEach((i) => { (groups[i.category] = groups[i.category] || []).push(i); });
      body = `${inv.low_count ? `<div class="badge warn" style="margin-bottom:10px">${inv.low_count} ta masalliq minimal darajada</div>` : ''}`
        + Object.entries(groups).map(([cat, items]) => `
          <h2 class="section">${esc(CATS[cat] || cat)}</h2>
          <div class="list">${items.map((i) => `
            <button class="item" data-ing="${i.id}" ${can('inventory.manage') ? '' : 'disabled'}>
              <div class="main"><div class="name">${esc(i.name)}</div>
                <div class="meta">${i.is_low ? '<span class="badge danger">Minimal</span> ' : ''}${i.is_active ? '' : '<span class="badge">Nofaol</span> '}Birlik: ${esc(i.unit)}${can('reports.finance') || can('inventory.manage') ? ` · ${money(i.stock_value)}` : ''}</div></div>
              <div class="amount">${qty(i.stock)} ${esc(i.unit)}</div>
            </button>`).join('')}</div>`).join('') || '<div class="muted">Masalliqlar yo\'q</div>';
      if (can('inventory.manage')) fab = '<button class="fab" id="fabAdd" aria-label="Masalliq qo\'shish">+</button>';
    } else if (state.invTab === 'purchases') {
      const from = monthStart();
      const to = today();
      const rows = await api('GET', `/purchases?from=${from}&to=${to}`);
      body = `<div class="muted small" style="margin-bottom:8px">Bu oy: ${esc(from)} — ${esc(to)}</div>
        <div class="list">${rows.map((p) => `
          <div class="item"><div class="main"><div class="name">${esc(p.supplier_name || 'Ta\'minotchi ko\'rsatilmagan')}</div>
          <div class="meta">${esc(p.purchase_date)} · ${p.lines} qator${p.note ? ' · ' + esc(p.note) : ''}</div></div>
          <div class="amount">${money(p.total_amount)}</div></div>`).join('') || '<div class="muted">Kirimlar yo\'q</div>'}</div>`;
      if (can('inventory.manage')) fab = '<button class="fab" id="fabAdd" aria-label="Kirim qo\'shish">+</button>';
    } else if (state.invTab === 'meat') {
      const batches = await api('GET', '/inventory/batches?meat=1&open=1');
      body = `<div class="hint" style="margin-bottom:8px">Yangi kelgan go'shtni tozalang: suyak, yog' va chiqindi ajratilib, sof go'sht tannarxi avtomatik hisoblanadi.</div>
        <div class="list">${batches.map((b) => `
          <div class="item"><div class="main"><div class="name">${esc(b.ingredient_name)}</div>
            <div class="meta">${dt(b.received_at)} · ${b.trimming_id ? `tozalangan · sof ${kg(b.net_qty)}` : 'tozalanmagan'} · birlik ${money(b.unit_cost)}/kg</div></div>
            <div class="row" style="gap:6px">
              <div class="amount">${kg(b.remaining_qty)}</div>
              ${b.can_trim && can('inventory.manage') ? `<button class="btn small" data-trim="${b.id}">Tozalash</button>` : ''}
            </div></div>`).join('') || '<div class="muted">Ochiq go\'sht partiyalari yo\'q</div>'}</div>`;
    } else if (state.invTab === 'count') {
      body = `<div class="card stack">
        <div class="field" style="margin:0"><label for="cDate">Inventarizatsiya sanasi</label><input class="input" type="date" id="cDate" value="${today()}"></div>
        <div class="hint">Har bir masalliqning haqiqiy sanalgan qoldig'ini kiriting. Farq avtomatik tuzatiladi va tarixga yoziladi.</div>
        <div id="countRows" class="stack"></div>
        <button class="btn block" id="countSave">Inventarizatsiyani saqlash</button>
      </div>`;
    }

    view(`<div class="h-title">Ombor</div>${tabBar}${body}${fab}`);
    document.querySelectorAll('[data-tab]').forEach((b) => b.addEventListener('click', () => { state.invTab = b.dataset.tab; rerender(); }));
    document.querySelectorAll('[data-ing]').forEach((b) => b.addEventListener('click', () => {
      const ing = state.ingredients.find((x) => String(x.id) === b.dataset.ing);
      if (ing) openIngredientModal(ing);
    }));
    document.querySelectorAll('[data-trim]').forEach((b) => b.addEventListener('click', () => openTrimModal(b.dataset.trim)));
    const fabBtn = $('#fabAdd');
    if (fabBtn) fabBtn.addEventListener('click', () => {
      if (state.invTab === 'purchases') openPurchaseModal(); else openIngredientModal(null);
    });
    if (state.invTab === 'count') setupCount();
  }

  function openIngredientModal(ing) {
    const isNew = !ing;
    const cat = ing ? ing.category : 'other';
    const units = ['kg', 'litr', 'dona'];
    openModal(isNew ? 'Yangi masalliq' : 'Masalliqni tahrirlash', `
      <div class="field"><label for="iName">Nomi</label><input class="input" id="iName" data-f="name" value="${esc(ing?.name || '')}" maxlength="150"></div>
      <div class="field"><label for="iCat">Kategoriya</label><select class="input" id="iCat" data-f="category">
        ${Object.entries(CATS).map(([k, v]) => `<option value="${k}" ${k === cat ? 'selected' : ''}>${esc(v)}</option>`).join('')}</select></div>
      <div class="field"><label for="iUnit">Birlik</label><select class="input" id="iUnit" data-f="unit">
        ${units.map((u) => `<option value="${u}" ${u === (ing?.unit || 'kg') ? 'selected' : ''}>${u}</option>`).join('')}</select>
        <span class="hint">Qoldig'i bor masalliqning birligi o'zgartirilmaydi.</span></div>
      <div class="field"><label for="iMin">Minimal qoldiq (ogohlantirish chegarasi)</label><input class="input" id="iMin" data-f="min_stock" inputmode="decimal" value="${esc(ing?.min_stock ?? 0)}"></div>
      ${isNew ? '' : `<label class="check" style="margin-bottom:14px"><input type="checkbox" data-f="is_active" ${ing.is_active ? 'checked' : ''}> Faol</label>`}
      <button class="btn block" id="iSave">Saqlash</button>`, (root, close) => {
      $('#iSave', root).addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const f = readForm(root);
        const body = { name: f.name, category: f.category, unit: f.unit, min_stock: num(f.min_stock), is_active: isNew ? 1 : (f.is_active ? 1 : 0) };
        setBusy(btn, true);
        try {
          if (isNew) await api('POST', '/ingredients', body);
          else await api('PUT', `/ingredients/${ing.id}`, body);
          toast('Saqlandi', 'success');
          close();
          await loadRefs();
          rerender();
        } catch (err) { errorToast(err); setBusy(btn, false); }
      });
    });
  }

  function ingredientOptions(selected = '', filter = () => true) {
    return `<option value="">— tanlang —</option>` + state.ingredients.filter((i) => i.is_active && filter(i)).map((i) =>
      `<option value="${i.id}" ${String(i.id) === String(selected) ? 'selected' : ''}>${esc(i.name)} (${esc(i.unit)})</option>`).join('');
  }

  async function openPurchaseModal() {
    const suppliers = await api('GET', '/suppliers');
    const rows = [{ ingredient_id: '', quantity: '', unit_price: '' }];
    openModal('Yangi kirim', `
      <div class="field"><label for="pSup">Ta'minotchi</label><select class="input" id="pSup" data-f="supplier_id">
        <option value="">— ko'rsatilmagan —</option>${suppliers.filter((s) => s.is_active).map((s) => `<option value="${s.id}">${esc(s.name)}</option>`).join('')}</select></div>
      <div class="grid2">
        <div class="field"><label for="pDate">Sana</label><input class="input" type="date" id="pDate" data-f="purchase_date" value="${today()}"></div>
        <div class="field"><label for="pNote">Izoh</label><input class="input" id="pNote" data-f="note" maxlength="255"></div>
      </div>
      <div class="field"><label>Qatorlar</label><div id="pRows" class="stack"></div>
        <button class="btn secondary small" id="pAddRow" type="button" style="align-self:flex-start">+ Qator</button></div>
      <div class="total-box"><span>Jami</span><span id="pTotal">0 UZS</span></div>
      <button class="btn block" id="pSave">Kirimni saqlash</button>
      <div class="hint" style="margin-top:8px">Har bir qator alohida partiya bo'lib ombor qoldig'iga qo'shiladi.</div>`, (root, close) => {
      const host = $('#pRows', root);
      const recalc = () => {
        const total = rows.reduce((s, r) => s + num(r.quantity) * num(r.unit_price), 0);
        $('#pTotal', root).textContent = money(total);
      };
      const editor = rowEditor(host, rows, (r) => `
        <select class="input" data-k="ingredient_id">${ingredientOptions(r.ingredient_id)}</select>
        <input class="input" data-k="quantity" inputmode="decimal" placeholder="Miqdor" value="${esc(r.quantity)}">
        <input class="input price" data-k="unit_price" inputmode="decimal" placeholder="Narx/birlik" value="${esc(r.unit_price)}">`, recalc);
      $('#pAddRow', root).addEventListener('click', () => editor.add({ ingredient_id: '', quantity: '', unit_price: '' }));
      $('#pSave', root).addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const f = readForm(root);
        const items = rows.filter((r) => r.ingredient_id).map((r) => ({
          ingredient_id: Number(r.ingredient_id), quantity: num(r.quantity), unit_price: num(r.unit_price),
        }));
        if (!items.length) return toast('Kamida bitta qator kiriting', 'error');
        setBusy(btn, true);
        try {
          await api('POST', '/purchases', {
            supplier_id: f.supplier_id ? Number(f.supplier_id) : null,
            purchase_date: f.purchase_date, note: f.note || null, items,
          });
          toast('Kirim saqlandi', 'success');
          close();
          rerender();
        } catch (err) { errorToast(err); setBusy(btn, false); }
      });
      recalc();
    });
  }

  async function openTrimModal(batchId) {
    const batches = await api('GET', '/inventory/batches?meat=1&open=1');
    const b = batches.find((x) => String(x.id) === String(batchId));
    if (!b) return toast('Partiya topilmadi', 'error');
    openModal(`Tozalash: ${b.ingredient_name}`, `
      <div class="card" style="margin-bottom:12px"><div class="kpi-label">Yalpi (kirim) miqdori</div>
        <div class="kpi-value">${kg(b.initial_qty)}</div><div class="kpi-sub">Partiya tannarxi: ${money(b.remaining_cost)}</div></div>
      <div class="grid3">
        <div class="field"><label for="tBone">Suyak (kg)</label><input class="input" id="tBone" data-f="bone_qty" inputmode="decimal" value="0"></div>
        <div class="field"><label for="tFat">Yog' (kg)</label><input class="input" id="tFat" data-f="fat_qty" inputmode="decimal" value="0"></div>
        <div class="field"><label for="tWaste">Chiqindi (kg)</label><input class="input" id="tWaste" data-f="waste_qty" inputmode="decimal" value="0"></div>
      </div>
      <div class="total-box"><span>Sof go'sht</span><span id="tNet">${kg(b.initial_qty)}</span></div>
      <div class="field"><label for="tNote">Izoh</label><input class="input" id="tNote" data-f="note" maxlength="255"></div>
      <button class="btn block" id="tSave">Tozalashni saqlash</button>
      <div class="hint" style="margin-top:8px">Tozalashdan keyin tannarx faqat sof go'shtga o'tadi. Bu amalni qaytarib bo'lmaydi.</div>`, (root, close) => {
      const recalc = () => {
        const net = num(b.initial_qty) - ['tBone', 'tFat', 'tWaste'].reduce((s, id) => s + num($('#' + id, root).value), 0);
        $('#tNet', root).textContent = kg(net);
        $('#tNet', root).style.color = net <= 0 ? 'var(--danger)' : '';
      };
      root.addEventListener('input', recalc);
      $('#tSave', root).addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const f = readForm(root);
        setBusy(btn, true);
        try {
          const r = await api('POST', `/batches/${b.id}/trim`, {
            bone_qty: num(f.bone_qty), fat_qty: num(f.fat_qty), waste_qty: num(f.waste_qty), note: f.note || null,
          });
          toast(`Sof go'sht: ${kg(r.net_qty)} · ${money(r.net_unit_cost)}/kg`, 'success');
          close();
          rerender();
        } catch (err) { errorToast(err); setBusy(btn, false); }
      });
    });
  }

  async function setupCount() {
    const inv = await api('GET', '/inventory');
    const rows = inv.items.filter((i) => i.is_active).map((i) => ({ id: i.id, name: i.name, unit: i.unit, system: i.stock, counted: String(qty(i.stock)) }));
    const host = $('#countRows');
    rowEditor(host, rows, (r) => `
      <div class="main" style="min-width:0"><div class="name" style="font-weight:700">${esc(r.name)}</div>
        <div class="meta small muted">Hisobda: ${qty(r.system)} ${esc(r.unit)}</div></div>
      <input class="input" data-k="counted" inputmode="decimal" value="${esc(r.counted)}" aria-label="Sanalgan qoldiq">
      <span></span>`, null);
    // Inventarizatsiyada qatorni o'chirib bo'lmaydi — barcha masalliq sanaladi
    host.querySelectorAll('.rm').forEach((b) => { b.style.display = 'none'; });
    $('#countSave').addEventListener('click', async (e) => {
      const btn = e.currentTarget;
      const items = rows.map((r) => ({ ingredient_id: r.id, counted_qty: num(r.counted) }));
      setBusy(btn, true);
      try {
        const r = await api('POST', '/stocktakes', { stocktake_date: $('#cDate').value, items });
        const changed = r.items.filter((x) => Math.abs(num(x.diff_qty)) > 0.0005);
        toast(changed.length ? `Saqlandi: ${changed.length} ta masalliq tuzatildi` : 'Saqlandi: farq yo\'q', 'success');
        rerender();
      } catch (err) { errorToast(err); setBusy(btn, false); }
    });
  }

  // ------------------------------------------------------------------ ISHLAB CHIQARISH
  async function pageProduction() {
    const from = state.prodMonth;
    const to = today();
    const rows = await api('GET', `/production?from=${from}&to=${to}`);
    const fin = can('reports.finance');
    view(`
      <div class="h-title">Ishlab chiqarish</div>
      <div class="hint" style="margin-bottom:8px">${esc(from)} — ${esc(to)} · ${rows.length} ta partiya</div>
      <div class="list">${rows.map((p) => `
        <div class="item"><div class="main">
          <div class="name">${esc(p.product_name)} <span class="small muted">· v${p.version_no}</span></div>
          <div class="meta">${esc(p.production_date)} · ${qty(p.portions)} porsiya · reja ${p.planned_qty} / amalda ${p.produced_qty}
            ${p.defect_qty ? ` · brak ${p.defect_qty}` : ''}${p.waste_qty ? ` · chiqindi ${p.waste_qty}` : ''}</div>
          ${fin ? `<div class="meta">Tannarx: ${money(p.input_cost)} · dona ${money(p.unit_cost)}</div>` : ''}
        </div>
        <div class="amount"><span class="badge ${p.plan_diff >= 0 ? 'ok' : 'warn'}">${p.plan_diff >= 0 ? '+' : ''}${p.plan_diff}</span>
          <div style="margin-top:4px">${p.finished_qty} tayyor</div></div></div>`).join('') || '<div class="muted">Bu oyda ishlab chiqarish yo\'q</div>'}</div>
      ${can('production.manage') ? '<button class="fab" id="fabProd" aria-label="Ishlab chiqarish">+</button>' : ''}`);
    const fabP = $('#fabProd');
    if (fabP) fabP.addEventListener('click', () => openProductionModal());
  }

  function openProductionModal(productId = null) {
    const active = state.products.filter((p) => p.is_active && p.has_recipe);
    if (!active.length) return toast('Faol retseptli mahsulot yo\'q', 'error');
    const pid = productId || active[0].id;
    openModal('Ishlab chiqarish', `
      <div class="field"><label for="prProd">Mahsulot</label><select class="input" id="prProd" data-f="product_id">
        ${active.map((p) => `<option value="${p.id}" ${String(p.id) === String(pid) ? 'selected' : ''}>${esc(p.name)}</option>`).join('')}</select></div>
      <div class="grid2">
        <div class="field"><label for="prDate">Sana</label><input class="input" type="date" id="prDate" data-f="production_date" value="${today()}"></div>
        <div class="field"><label for="prPort">Porsiya soni</label><input class="input" id="prPort" data-f="portions" inputmode="decimal" value="1"></div>
      </div>
      <div class="card" id="prPlan" style="margin-bottom:12px"><div class="muted small">Reja hisoblanmoqda…</div></div>
      <div class="grid3">
        <div class="field"><label for="prProduced">Ishlab chiqarildi</label><input class="input" id="prProduced" data-f="produced_qty" inputmode="numeric" value=""></div>
        <div class="field"><label for="prDefect">Brak</label><input class="input" id="prDefect" data-f="defect_qty" inputmode="numeric" value="0"></div>
        <div class="field"><label for="prWaste">Chiqindi</label><input class="input" id="prWaste" data-f="waste_qty" inputmode="numeric" value="0"></div>
      </div>
      <div class="field"><label for="prNote">Izoh</label><input class="input" id="prNote" data-f="note" maxlength="255"></div>
      <button class="btn block" id="prSave">Ishlab chiqarishni saqlash</button>
      <div class="hint" style="margin-top:8px">Masalliqlar FIFO bo'yicha ombordan chiqariladi. Tayyor mahsulot = ishlab chiqarildi − brak − chiqindi.</div>`, (root, close) => {
      let timer = null;
      const loadPlan = async () => {
        const f = readForm(root);
        if (!f.product_id || !num(f.portions)) return;
        try {
          const p = await api('GET', `/production/plan?product_id=${f.product_id}&portions=${encodeURIComponent(f.portions)}`);
          $('#prPlan', root).innerHTML = `
            <div class="row between"><b>Reja: ${p.planned_qty} dona</b><span class="badge ${p.can_produce ? 'ok' : 'danger'}">${p.can_produce ? 'Ombor yetarli' : 'Ombor yetmaydi'}</span></div>
            <div class="stack" style="margin-top:8px">${p.needs.map((n) => `
              <div class="row between small"><span>${esc(n.ingredient_name)}</span>
              <span class="${n.enough ? '' : 'err'}">${qty(n.need_qty)} / ${qty(n.stock_qty)} ${esc(n.unit)}</span></div>`).join('')}</div>`;
          $('#prProduced', root).placeholder = String(p.planned_qty);
        } catch (e) {
          $('#prPlan', root).innerHTML = `<div class="err">${esc(e.message)}</div>`;
        }
      };
      root.addEventListener('change', () => { clearTimeout(timer); timer = setTimeout(loadPlan, 150); });
      root.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(loadPlan, 350); });
      $('#prSave', root).addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const f = readForm(root);
        setBusy(btn, true);
        try {
          const r = await api('POST', '/production', {
            product_id: Number(f.product_id), production_date: f.production_date,
            portions: num(f.portions), produced_qty: parseInt(f.produced_qty, 10) || 0,
            defect_qty: parseInt(f.defect_qty, 10) || 0, waste_qty: parseInt(f.waste_qty, 10) || 0,
            note: f.note || null,
          });
          toast(`Saqlandi: ${r.finished_qty} ta tayyor mahsulot`, 'success');
          close();
          rerender();
        } catch (err) { errorToast(err); setBusy(btn, false); }
      });
      loadPlan();
    });
  }

  // ------------------------------------------------------------------ SAVDO
  async function pageSales() {
    const date = state.salesDate;
    const [rows, stock] = await Promise.all([
      api('GET', `/sales?from=${date}&to=${date}`),
      api('GET', '/sales/stock'),
    ]);
    const fin = can('reports.finance');
    const net = rows.filter((r) => r.status === 'completed').reduce((s, r) => s + r.net_amount, 0);
    view(`
      <div class="h-title">Savdo</div>
      <div class="field"><label for="sDate">Sana</label><input class="input" type="date" id="sDate" value="${esc(date)}"></div>
      <div class="card hero" style="margin-bottom:10px">
        <div class="kpi-label">Sof savdo (shu kun)</div>
        <div class="kpi-value big">${money(net)}</div>
        <div class="kpi-sub">${rows.filter((r) => r.status === 'completed').length} ta chek</div>
      </div>
      <h2 class="section">Tayyor qoldiq</h2>
      <div class="grid2">${stock.map((s) => kpi(s.name, `${s.qty} dona`, '', `Narx: ${money(s.sale_price)}`)).join('')}</div>
      <h2 class="section">Cheklar</h2>
      <div class="list">${rows.map((r) => `
        <button class="item" data-sale="${r.id}">
          <div class="main"><div class="name">${esc(dt(r.sold_at))} · ${r.qty} dona</div>
          <div class="meta">${r.status === 'cancelled' ? '<span class="badge danger">Bekor qilingan</span> ' : ''}${esc(r.created_by_name || '')}${r.note ? ' · ' + esc(r.note) : ''}</div></div>
          <div class="amount">${money(r.net_amount)}${fin ? `<div class="meta">tannarx ${money(r.cost_amount)}</div>` : ''}</div>
        </button>`).join('') || '<div class="muted">Bu kunda savdo yo\'q</div>'}</div>
      ${can('sales.manage') ? '<button class="fab" id="fabSale" aria-label="Savdo qo\'shish">+</button>' : ''}`);
    $('#sDate').addEventListener('change', (e) => { state.salesDate = e.target.value || today(); rerender(); });
    document.querySelectorAll('[data-sale]').forEach((b) => b.addEventListener('click', () => openSaleDetail(b.dataset.sale)));
    const fabS = $('#fabSale');
    if (fabS) fabS.addEventListener('click', () => openSaleModal());
  }

  function openSaleModal(productId = null) {
    const active = state.products.filter((p) => p.is_active);
    if (!active.length) return toast('Mahsulot yo\'q', 'error');
    const first = productId || active[0].id;
    const rows = [{ product_id: String(first), quantity: '1', unit_price: '', discount_amount: '0' }];
    const priceOf = (pid) => { const p = active.find((x) => String(x.id) === String(pid)); return p ? p.sale_price : 0; };
    rows[0].unit_price = String(priceOf(first));
    openModal('Yangi savdo', `
      <div class="field"><label>Mahsulotlar</label><div id="sRows" class="stack"></div>
        <button class="btn secondary small" id="sAdd" type="button" style="align-self:flex-start">+ Mahsulot</button></div>
      <div class="field"><label for="sNote">Izoh</label><input class="input" id="sNote" data-f="note" maxlength="255"></div>
      <div class="total-box"><span>Jami (chegirmadan keyin)</span><span id="sTotal">0 UZS</span></div>
      <button class="btn block" id="sSave">Savdoni saqlash</button>
      <div class="hint" style="margin-top:8px">To'lov qabul qilinmaydi — faqat ichki sotuv qiymati saqlanadi. Tayyor qoldiqdan avtomatik chiqariladi.</div>`, (root, close) => {
      const recalc = () => {
        const total = rows.reduce((s, r) => {
          const gross = num(r.quantity) * num(r.unit_price);
          return s + Math.max(0, gross - num(r.discount_amount));
        }, 0);
        $('#sTotal', root).textContent = money(total);
      };
      const editor = rowEditor($('#sRows', root), rows, (r) => `
        <select class="input" data-k="product_id">${active.map((p) => `<option value="${p.id}" ${String(p.id) === String(r.product_id) ? 'selected' : ''}>${esc(p.name)} (${p.finished_stock} dona)</option>`).join('')}</select>
        <input class="input" data-k="quantity" inputmode="numeric" value="${esc(r.quantity)}" placeholder="Soni" aria-label="Soni">
        <input class="input price" data-k="unit_price" inputmode="decimal" value="${esc(r.unit_price)}" placeholder="Narx" aria-label="Narx">
        <input class="input" data-k="discount_amount" inputmode="decimal" value="${esc(r.discount_amount)}" placeholder="Chegirma" aria-label="Chegirma">`, recalc);
      $('#sAdd', root).addEventListener('click', () => editor.add({ product_id: String(active[0].id), quantity: '1', unit_price: String(active[0].sale_price), discount_amount: '0' }));
      root.addEventListener('change', (e) => {
        // Mahsulot almashsa, narxni avtomatik to'ldirish
        if (e.target.dataset.k === 'product_id') {
          const row = rows[Number(e.target.closest('[data-idx]').dataset.idx)];
          row.unit_price = String(priceOf(row.product_id));
          editor.draw();
        }
        recalc();
      });
      recalc();
      $('#sSave', root).addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const f = readForm(root);
        const items = rows.map((r) => ({
          product_id: Number(r.product_id), quantity: parseInt(r.quantity, 10) || 0,
          unit_price: num(r.unit_price), discount_amount: num(r.discount_amount),
        }));
        if (!items.length) return toast('Kamida bitta mahsulot', 'error');
        setBusy(btn, true);
        try {
          await api('POST', '/sales', { note: f.note || null, items });
          toast('Savdo saqlandi', 'success');
          close();
          state.salesDate = today();
          rerender();
        } catch (err) { errorToast(err); setBusy(btn, false); }
      });
    });
  }

  async function openSaleDetail(id) {
    const s = await api('GET', `/sales/${id}`);
    const fin = can('reports.finance');
    const canRefund = can('sales.refund');
    const itemsHtml = s.items.map((it) => `
      <div class="item" style="display:block">
        <div class="row between"><div class="name">${esc(it.product_name)}</div><div class="amount">${money(it.line_total - it.refunded_amount)}</div></div>
        <div class="meta">${it.quantity} dona · narx ${money(it.unit_price)}${it.discount_amount > 0 ? ` · chegirma ${money(it.discount_amount)}` : ''}${it.returned_qty ? ` · qaytarilgan ${it.returned_qty}` : ''}${fin ? ` · tannarx ${money(it.cost_amount - it.returned_cost)}` : ''}</div>
        ${canRefund && s.status === 'completed' && it.remaining_qty > 0 ? `<div style="margin-top:8px"><button class="btn secondary small" data-ret="${it.id}" data-max="${it.remaining_qty}">Qaytarish (${it.remaining_qty} dona)</button></div>` : ''}
      </div>`).join('');
    const returns = s.returns.map((r) => `<div class="small muted">${esc(dt(r.created_at))} · ${r.quantity} dona · −${money(r.refund_amount)} · ${esc(r.reason || '')} · ${esc(r.by_name || '')}</div>`).join('');
    openModal(`Savdo #${s.id}`, `
      <div class="row between" style="margin-bottom:10px"><span class="muted small">${esc(dt(s.sold_at))}</span>
        ${s.status === 'cancelled' ? '<span class="badge danger">Bekor qilingan</span>' : '<span class="badge ok">Yakunlangan</span>'}</div>
      ${s.cancel_reason ? `<div class="hint" style="margin-bottom:10px">Bekor sababi: ${esc(s.cancel_reason)}</div>` : ''}
      <div class="stack">${itemsHtml}</div>
      <div class="total-box"><span>Sof summa</span><span>${money(s.items.reduce((a, i) => a + i.line_total - i.refunded_amount, 0))}</span></div>
      ${returns ? `<h2 class="section" style="margin-top:14px">Qaytarishlar</h2><div class="stack">${returns}</div>` : ''}
      ${canRefund && s.status === 'completed' ? '<button class="btn danger block" id="cancelSale" style="margin-top:14px">Savdoni bekor qilish</button>' : ''}`, (root, close) => {
      root.querySelectorAll('[data-ret]').forEach((b) => b.addEventListener('click', () => openReturnModal(s.id, b.dataset.ret, Number(b.dataset.max), () => { close(); rerender(); })));
      const cb = $('#cancelSale', root);
      if (cb) cb.addEventListener('click', () => openCancelModal(s.id, () => { close(); rerender(); }));
    });
  }

  function openReturnModal(saleId, itemId, max, done) {
    openModal('Qaytarish', `
      <div class="field"><label for="rQty">Soni (1–${max})</label><input class="input" id="rQty" data-f="quantity" inputmode="numeric" value="1"></div>
      <div class="field"><label for="rReason">Sabab</label><input class="input" id="rReason" data-f="reason" maxlength="255" placeholder="Masalan: sifat past"></div>
      <div class="hint" style="margin-bottom:12px">Tovar tayyor qoldiqqa tannarxi bilan qaytariladi.</div>
      <button class="btn block" id="rSave">Qaytarish</button>`, (root, close) => {
      $('#rSave', root).addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const f = readForm(root);
        setBusy(btn, true);
        try {
          await api('POST', `/sales/${saleId}/returns`, { sale_item_id: Number(itemId), quantity: parseInt(f.quantity, 10) || 0, reason: f.reason });
          toast('Qaytarildi', 'success');
          close();
          done();
        } catch (err) { errorToast(err); setBusy(btn, false); }
      });
    });
  }

  function openCancelModal(saleId, done) {
    openModal('Savdoni bekor qilish', `
      <div class="field"><label for="cReason">Sabab (majburiy)</label><input class="input" id="cReason" data-f="reason" maxlength="255"></div>
      <div class="hint" style="margin-bottom:12px">Barcha qatorlar omborga qaytariladi va savdo hisobdan chiqariladi. Audit jurnaliga yoziladi.</div>
      <button class="btn danger block" id="cSave">Bekor qilish</button>`, (root, close) => {
      $('#cSave', root).addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const f = readForm(root);
        setBusy(btn, true);
        try {
          await api('POST', `/sales/${saleId}/cancel`, { reason: f.reason });
          toast('Savdo bekor qilindi', 'success');
          close();
          done();
        } catch (err) { errorToast(err); setBusy(btn, false); }
      });
    });
  }

  // ------------------------------------------------------------------ HISOBOT
  async function pageReports() {
    const from = state.repFrom || monthStart();
    const to = state.repTo || today();
    const s = await api('GET', `/reports?from=${from}&to=${to}`);
    const fin = can('reports.finance');
    const t = s.totals;
    const max = Math.max(1, ...s.daily.map((x) => x.revenue));
    const w = 300 / Math.max(s.daily.length, 1);
    const bars = s.daily.map((x, i) => {
      const h = Math.max(2, (x.revenue / max) * 96);
      return `<rect class="bar" x="${(i * w + w * 0.18).toFixed(1)}" y="${(110 - h).toFixed(1)}" width="${(w * 0.64).toFixed(1)}" height="${h.toFixed(1)}" rx="3"><title>${esc(x.day)}: ${money(x.revenue)}</title></rect>`;
    }).join('');
    view(`
      <div class="h-title">Hisobot</div>
      <div class="grid2">
        <div class="field"><label for="rFrom">Boshlanish</label><input class="input" type="date" id="rFrom" value="${esc(from)}"></div>
        <div class="field"><label for="rTo">Tugash</label><input class="input" type="date" id="rTo" value="${esc(to)}"></div>
      </div>
      <div class="grid3" style="margin-bottom:12px">
        <button class="btn secondary small" id="rRefresh">Yangilash</button>
        <button class="btn secondary small" id="rCsv">Excel (CSV)</button>
        <button class="btn secondary small" id="rPdf">PDF / chop</button>
      </div>
      <div class="grid2">
        ${kpi('Jami savdo', money(t.revenue), '', `${t.sales_count} ta chek`)}
        ${kpi('Xarajatlar', money(t.expenses))}
        ${kpi('Sotilgan dona', String(t.sold), '', `Ishlab chiqarildi: ${t.produced}`)}
        ${fin ? kpi('Sof foyda', money(t.net_profit), t.net_profit >= 0 ? 'pos' : 'neg', `Yalpi: ${money(t.gross_profit)}`) : kpi('O\'rtacha chek', money(t.average_check))}
      </div>
      <h2 class="section">Mahsulotlar</h2>
      <div class="table-wrap"><table class="tbl">
        <thead><tr><th>Mahsulot</th><th class="n">Ishl.</th><th class="n">Brak</th><th class="n">Chiq.</th><th class="n">Sotildi</th><th class="n">Savdo</th>${fin ? '<th class="n">Tannarx</th><th class="n">Foyda</th>' : ''}<th class="n">Qoldiq</th></tr></thead>
        <tbody>${s.products.map((p) => `<tr><td>${esc(p.name)}</td><td class="n">${p.produced}</td><td class="n">${p.defect}</td><td class="n">${p.waste}</td><td class="n">${p.sold}</td><td class="n">${fmtInt(p.revenue)}</td>${fin ? `<td class="n">${fmtInt(p.cogs)}</td><td class="n">${fmtInt(p.gross_profit)}</td>` : ''}<td class="n">${p.stock_qty}</td></tr>`).join('')}</tbody>
      </table></div>
      <h2 class="section">Xarajatlar</h2>
      <div class="list">${s.expenses.map((e) => `<div class="item"><div class="name">${esc(e.name)}</div><div class="amount">${money(e.amount)}</div></div>`).join('') || '<div class="muted">Xarajat yo\'q</div>'}</div>
      <h2 class="section">Go'sht</h2>
      <div class="grid2">
        ${kpi('Sotib olingan', kg(s.meat.purchased_kg))}
        ${kpi('Tozalashda yo\'qolgan', kg(s.meat.trim_loss_kg))}
        ${kpi('Sof sarflangan', kg(s.meat.used_kg))}
        ${kpi('Omborda qoldiq', kg(s.meat.stock_kg))}
      </div>
      <h2 class="section">Kunlik savdo</h2>
      <div class="card">${s.daily.length ? `<svg class="chart" viewBox="0 0 300 130" preserveAspectRatio="none">${bars}</svg>` : '<div class="muted small">Ma\'lumot yo\'q</div>'}</div>
      <p class="hint" style="margin-top:12px">Qaytarilgan savdolar sotuv sanasi bo'yicha hisobga olinadi. Bekor qilingan savdolar hisobga kirmaydi.</p>`);

    $('#rRefresh').addEventListener('click', () => { state.repFrom = $('#rFrom').value; state.repTo = $('#rTo').value; rerender(); });
    $('#rCsv').addEventListener('click', () => {
      window.open(`api/reports/export?from=${encodeURIComponent($('#rFrom').value)}&to=${encodeURIComponent($('#rTo').value)}`, '_blank');
    });
    $('#rPdf').addEventListener('click', () => {
      window.open(`api/reports/print?from=${encodeURIComponent($('#rFrom').value)}&to=${encodeURIComponent($('#rTo').value)}`, '_blank');
    });
  }

  // ------------------------------------------------------------------ XARAJATLAR
  async function pageExpenses() {
    const from = state.expFrom || monthStart();
    const to = state.expTo || today();
    const [ex, cats] = await Promise.all([
      api('GET', `/expenses?from=${from}&to=${to}`),
      api('GET', '/expense-categories'),
    ]);
    const manage = can('expenses.manage');
    view(`
      <div class="h-title">Xarajatlar</div>
      <div class="grid2">
        <div class="field"><label for="xFrom">Boshlanish</label><input class="input" type="date" id="xFrom" value="${esc(from)}"></div>
        <div class="field"><label for="xTo">Tugash</label><input class="input" type="date" id="xTo" value="${esc(to)}"></div>
      </div>
      <button class="btn secondary small block" id="xFilter" style="margin-bottom:12px">Filtrlash</button>
      <div class="card hero" style="margin-bottom:12px"><div class="kpi-label">Jami xarajat</div><div class="kpi-value big">${money(ex.total)}</div></div>
      ${manage ? '<button class="btn secondary small block" id="xCats" style="margin-bottom:12px">Kategoriyalar</button>' : ''}
      <div class="list">${ex.items.map((x) => `
        <button class="item" data-exp="${x.id}" ${manage ? '' : 'disabled'}>
          <div class="main"><div class="name">${esc(x.category_name)}</div>
          <div class="meta">${esc(x.expense_date)}${x.description ? ' · ' + esc(x.description) : ''}${x.created_by_name ? ' · ' + esc(x.created_by_name) : ''}</div></div>
          <div class="amount">${money(x.amount)}</div></button>`).join('') || '<div class="muted">Xarajat yo\'q</div>'}</div>
      ${manage ? '<button class="fab" id="fabExp" aria-label="Xarajat qo\'shish">+</button>' : ''}`);
    $('#xFilter').addEventListener('click', () => { state.expFrom = $('#xFrom').value; state.expTo = $('#xTo').value; rerender(); });
    const cb = $('#xCats'); if (cb) cb.addEventListener('click', () => openCategoriesModal(cats));
    const fab = $('#fabExp'); if (fab) fab.addEventListener('click', () => openExpenseModal(cats.filter((c) => c.is_active)));
    document.querySelectorAll('[data-exp]').forEach((b) => b.addEventListener('click', async () => {
      const item = ex.items.find((x) => String(x.id) === b.dataset.exp);
      if (!item) return;
      if (!(await confirmBox(`${money(item.amount)} — ${item.category_name} xarajatini o'chirasizmi?`))) return;
      try { await api('DELETE', `/expenses/${item.id}`); toast('O\'chirildi', 'success'); rerender(); } catch (e) { errorToast(e); }
    }));
  }

  function openExpenseModal(cats) {
    openModal('Yangi xarajat', `
      <div class="field"><label for="xCat">Kategoriya</label><select class="input" id="xCat" data-f="category_id">
        ${cats.map((c) => `<option value="${c.id}">${esc(c.name)}</option>`).join('')}</select></div>
      <div class="grid2">
        <div class="field"><label for="xDate">Sana</label><input class="input" type="date" id="xDate" data-f="expense_date" value="${today()}"></div>
        <div class="field"><label for="xAmt">Summa (UZS)</label><input class="input" id="xAmt" data-f="amount" inputmode="decimal"></div>
      </div>
      <div class="field"><label for="xDesc">Izoh</label><input class="input" id="xDesc" data-f="description" maxlength="255"></div>
      <button class="btn block" id="xSave">Saqlash</button>`, (root, close) => {
      $('#xSave', root).addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const f = readForm(root);
        setBusy(btn, true);
        try {
          await api('POST', '/expenses', { category_id: Number(f.category_id), expense_date: f.expense_date, amount: num(f.amount), description: f.description || null });
          toast('Saqlandi', 'success');
          close();
          rerender();
        } catch (err) { errorToast(err); setBusy(btn, false); }
      });
    });
  }

  function openCategoriesModal(cats) {
    openModal('Xarajat kategoriyalari', `
      <div class="stack">${cats.map((c) => `
        <div class="item" style="display:block"><div class="row between">
          <div class="name">${esc(c.name)} <span class="small muted">· ${c.expense_count} ta</span></div></div>
          <div class="row" style="margin-top:8px"><input class="input" data-cat-input="${c.id}" value="${esc(c.name)}" maxlength="120">
          <button class="btn secondary small" data-cat-save="${c.id}">Saqlash</button></div></div>`).join('')}</div>
      <div class="field" style="margin-top:14px"><label for="catNew">Yangi kategoriya</label>
        <div class="row"><input class="input" id="catNew" maxlength="120"><button class="btn small" id="catAdd">Qo'shish</button></div></div>`, (root) => {
      root.addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const save = e.target.closest('[data-cat-save]');
        if (save) {
          const id = save.dataset.catSave;
          const name = root.querySelector(`[data-cat-input="${id}"]`).value.trim();
          if (!name) return toast('Nom bo\'sh bo\'lmasin', 'error');
          try { await api('PUT', `/expense-categories/${id}`, { name }); toast('Saqlandi', 'success'); rerender(); } catch (err) { errorToast(err); }
        }
      });
      $('#catAdd', root).addEventListener('click', async () => {
        const name = $('#catNew', root).value.trim();
        if (!name) return;
        try { await api('POST', '/expense-categories', { name }); toast('Qo\'shildi', 'success'); rerender(); } catch (err) { errorToast(err); }
      });
    });
  }

  // ------------------------------------------------------------------ MAHSULOT / RETSEPT
  async function pageProduct(id) {
    const [data, prods] = await Promise.all([api('GET', `/products/${id}/recipe`), api('GET', '/products')]);
    state.products = prods;
    const p = data.product;
    const v = data.version;
    const est = data.estimate;
    const stockP = prods.find((x) => x.id === p.id);
    const fin = can('reports.finance');
    const versions = can('recipes.view') ? await api('GET', `/products/${id}/versions`) : [];
    view(`
      <div class="row" style="margin-bottom:6px"><a href="#/home" class="btn ghost small">← Orqaga</a></div>
      <div class="h-title">${p.product_type === 'kabob' ? '🍢' : p.product_type === 'somsa' ? '🥟' : '🍽️'} ${esc(p.name)}</div>
      <div class="grid2">
        ${kpi('Tayyor qoldiq', `${stockP ? stockP.finished_stock : 0} dona`)}
        ${kpi('Sotuv narxi', money(p.sale_price))}
      </div>
      <div class="row" style="margin:12px 0;flex-wrap:wrap">
        ${can('production.manage') ? `<button class="btn small" id="pProd">🔥 Ishlab chiqarish</button>` : ''}
        ${can('sales.manage') ? `<button class="btn secondary small" id="pSale">🧾 Sotish</button>` : ''}
        ${can('recipes.manage') ? `<button class="btn secondary small" id="pEdit">✏️ Tahrirlash</button>` : ''}
        ${can('recipes.manage') ? `<button class="btn secondary small" id="pNewV">+ Yangi retsept versiyasi</button>` : ''}
      </div>
      <h2 class="section">Faol retsept ${v ? `· v${v.version_no}` : ''}</h2>
      ${v ? `
        <div class="card stack">
          <div class="row between"><span class="muted small">Porsiya: ${qty(v.yield_qty)} dona chiqadi</span>${fin && est ? `<span class="badge accent">Taxminiy tannarx: ${money(est.unit_cost)}/dona</span>` : ''}</div>
          ${v.note ? `<div class="hint">${esc(v.note)}</div>` : ''}
          <div class="table-wrap"><table class="tbl"><thead><tr><th>Masalliq</th><th class="n">1 porsiyaga</th>${fin ? '<th class="n">Narx</th><th class="n">Summa</th>' : ''}</tr></thead>
          <tbody>${v.items.map((it, i) => {
            const e = est ? est.items[i] : null;
            return `<tr><td>${esc(it.ingredient_name)}</td><td class="n">${it.unit === 'kg' ? `${fmtInt(num(it.quantity) * 1000)} g` : `${qty(it.quantity)} ${esc(it.unit)}`}</td>${fin && e ? `<td class="n">${money(e.unit_price)}</td><td class="n">${money(e.line_cost)}</td>` : ''}</tr>`;
          }).join('')}</tbody></table></div>
          ${fin && est ? `<div class="hint">Taxminiy: oxirgi kirim narxlari bo'yicha. Haqiqiy tannarx FIFO bilan ishlab chiqarishda hisoblanadi.</div>` : ''}
        </div>` : '<div class="card muted">Faol retsept yo\'q. Yangi versiya yarating.</div>'}
      <h2 class="section">Versiyalar tarixi</h2>
      <div class="list">${versions.map((x) => `
        <div class="item"><div class="main"><div class="name">v${x.version_no} ${x.is_active ? '<span class="badge ok">Faol</span>' : ''}</div>
        <div class="meta">${esc(dt(x.created_at))} · ${x.items.length} masalliq · ${qty(x.yield_qty)} dona/porsiya${x.note ? ' · ' + esc(x.note) : ''}</div></div></div>`).join('') || '<div class="muted">Versiya yo\'q</div>'}</div>
    `);
    const bind = (sel, fn) => { const el = $(sel); if (el) el.addEventListener('click', fn); };
    bind('#pProd', () => openProductionModal(p.id));
    bind('#pSale', () => openSaleModal(p.id));
    bind('#pEdit', () => openProductModal(p));
    bind('#pNewV', () => openVersionModal(p, v));
  }

  function openProductModal(p) {
    openModal('Mahsulotni tahrirlash', `
      <div class="field"><label for="prCode">Kod</label><input class="input" id="prCode" data-f="code" value="${esc(p.code)}" maxlength="30"></div>
      <div class="field"><label for="prName">Nomi</label><input class="input" id="prName" data-f="name" value="${esc(p.name)}" maxlength="150"></div>
      <div class="grid2">
        <div class="field"><label for="prType">Turi</label><select class="input" id="prType" data-f="product_type">
          ${Object.entries(TYPES).map(([k, v]) => `<option value="${k}" ${k === p.product_type ? 'selected' : ''}>${v}</option>`).join('')}</select></div>
        <div class="field"><label for="prPrice">Sotuv narxi (UZS)</label><input class="input" id="prPrice" data-f="sale_price" inputmode="decimal" value="${esc(p.sale_price)}"></div>
      </div>
      <label class="check" style="margin-bottom:14px"><input type="checkbox" data-f="is_active" ${p.is_active ? 'checked' : ''}> Faol</label>
      <button class="btn block" id="prSaveP">Saqlash</button>`, (root, close) => {
      $('#prSaveP', root).addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const f = readForm(root);
        setBusy(btn, true);
        try {
          await api('PUT', `/products/${p.id}`, { code: f.code, name: f.name, product_type: f.product_type, sale_price: num(f.sale_price), is_active: f.is_active ? 1 : 0 });
          toast('Saqlandi', 'success');
          close();
          rerender();
        } catch (err) { errorToast(err); setBusy(btn, false); }
      });
    });
  }

  function openVersionModal(p, current) {
    const rows = (current ? current.items : []).map((it) => ({ ingredient_id: String(it.ingredient_id), quantity: String(it.quantity) }));
    if (!rows.length) rows.push({ ingredient_id: '', quantity: '' });
    openModal(`Yangi retsept: ${p.name}`, `
      <div class="field"><label for="vYield">Bir porsiyadan necha dona chiqadi</label><input class="input" id="vYield" data-f="yield_qty" inputmode="decimal" value="${esc(current ? current.yield_qty : '')}"></div>
      <div class="field"><label>Masalliqlar (1 porsiya uchun, kg/litr/dona)</label><div id="vRows" class="stack"></div>
        <button class="btn secondary small" id="vAdd" type="button" style="align-self:flex-start">+ Masalliq</button>
        <span class="hint">Go'sht uchun kg (masalan 0,1 = 100 g). Eski versiya saqlanib qoladi.</span></div>
      <div class="field"><label for="vNote">Izoh</label><input class="input" id="vNote" data-f="note" maxlength="255" placeholder="Masalan: go'sht miqdori oshirildi"></div>
      <button class="btn block" id="vSave">Versiyani saqlash</button>`, (root, close) => {
      const editor = rowEditor($('#vRows', root), rows, (r) => `
        <select class="input" data-k="ingredient_id">${ingredientOptions(r.ingredient_id)}</select>
        <input class="input" data-k="quantity" inputmode="decimal" placeholder="Miqdor" value="${esc(r.quantity)}">
        <span></span>`);
      $('#vAdd', root).addEventListener('click', () => editor.add({ ingredient_id: '', quantity: '' }));
      $('#vSave', root).addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const f = readForm(root);
        const items = rows.filter((r) => r.ingredient_id).map((r) => ({ ingredient_id: Number(r.ingredient_id), quantity: num(r.quantity) }));
        setBusy(btn, true);
        try {
          await api('POST', `/products/${p.id}/recipe`, { yield_qty: num(f.yield_qty), note: f.note || null, items });
          toast('Yangi versiya saqlandi', 'success');
          close();
          rerender();
        } catch (err) { errorToast(err); setBusy(btn, false); }
      });
    });
  }

  // ------------------------------------------------------------------ ADMIN
  async function pageAdmin() {
    const tab = state.adminTab || 'users';
    const tabs = [['users', 'Xodimlar'], ['roles', 'Rollar'], ['settings', 'Sozlamalar'], ['audit', 'Audit']];
    const bar = `<div class="seg">${tabs.map(([k, l]) => `<button data-atab="${k}" class="${tab === k ? 'active' : ''}">${l}</button>`).join('')}</div>`;
    let body = '';
    let fab = '';
    if (tab === 'users') {
      const users = await api('GET', '/admin/users');
      body = `<div class="list">${users.map((u) => `
        <button class="item" data-user="${u.id}"><div class="main"><div class="name">${esc(u.full_name)} ${u.is_active ? '' : '<span class="badge">nofaol</span>'}</div>
        <div class="meta">${esc(u.role_name)} · TG: ${u.telegram_id}${u.last_login_at ? ' · kirgan: ' + esc(dt(u.last_login_at)) : ''}</div></div><span class="badge accent">${esc(u.role_code)}</span></button>`).join('')}</div>`;
      fab = '<button class="fab" id="fabUser" aria-label="Xodim qo\'shish">+</button>';
      state.adminUsers = users;
    } else if (tab === 'roles') {
      const r = await api('GET', '/admin/roles');
      body = r.roles.map((role) => `
        <div class="card" style="margin-bottom:10px"><div class="name" style="font-weight:800">${esc(role.name)} <span class="small muted">(${esc(role.code)})</span></div>
        <div class="row" style="flex-wrap:wrap;margin-top:8px;gap:6px">${role.permissions.map((pc) => {
          const label = (r.permissions.find((x) => x.code === pc) || {}).label || pc;
          return `<span class="badge" title="${esc(label)}">${esc(pc)}</span>`;
        }).join('')}</div></div>`).join('');
    } else if (tab === 'settings') {
      const st = await api('GET', '/admin/settings');
      body = `<div class="card">
        <div class="field"><label for="sCo">Korxona nomi</label><input class="input" id="sCo" value="${esc(st.company_name)}" maxlength="150"></div>
        <div class="field"><label for="sAddr">Manzil</label><input class="input" id="sAddr" value="${esc(st.address)}" maxlength="255"></div>
        <div class="field"><label for="sPhone">Telefon</label><input class="input" id="sPhone" value="${esc(st.phone)}" maxlength="40"></div>
        <button class="btn block" id="sSaveSet">Saqlash</button></div>`;
    } else if (tab === 'audit') {
      const rows = await api('GET', '/admin/audit?limit=100');
      body = `<div class="list">${rows.map((a) => `
        <div class="item"><div class="main"><div class="name" style="font-size:14px">${esc(a.action)}</div>
        <div class="meta">${esc(a.user_name || 'tizim')} · ${esc(dt(a.created_at))} · ${esc(a.entity)}${a.entity_id ? ' #' + a.entity_id : ''}${a.ip ? ' · ' + esc(a.ip) : ''}</div>
        ${a.details ? `<div class="meta">${esc(JSON.stringify(a.details)).slice(0, 180)}</div>` : ''}</div></div>`).join('') || '<div class="muted">Yozuv yo\'q</div>'}</div>`;
    }

    view(`<div class="h-title">Admin panel</div>${bar}${body}${fab}`);
    document.querySelectorAll('[data-atab]').forEach((b) => b.addEventListener('click', () => { state.adminTab = b.dataset.atab; rerender(); }));
    document.querySelectorAll('[data-user]').forEach((b) => b.addEventListener('click', () => {
      const u = state.adminUsers.find((x) => String(x.id) === b.dataset.user);
      if (u) openUserModal(u);
    }));
    const fu = $('#fabUser'); if (fu) fu.addEventListener('click', () => openUserModal(null));
    const sv = $('#sSaveSet');
    if (sv) sv.addEventListener('click', async (e) => {
      const btn = e.currentTarget;
      setBusy(btn, true);
      try {
        await api('PUT', '/admin/settings', { company_name: $('#sCo').value, address: $('#sAddr').value, phone: $('#sPhone').value });
        toast('Sozlamalar saqlandi', 'success');
        setBusy(btn, false);
      } catch (err) { errorToast(err); setBusy(btn, false); }
    });
  }

  function openUserModal(u) {
    const roles = { owner: 'Owner (egasi)', manager: 'Menejer', cook: 'Oshpaz', accountant: 'Buxgalter' };
    openModal(u ? 'Xodimni tahrirlash' : 'Yangi xodim', `
      ${u ? '' : `<div class="field"><label for="uTg">Telegram ID</label><input class="input" id="uTg" data-f="telegram_id" inputmode="numeric"></div>`}
      <div class="field"><label for="uName">Ism</label><input class="input" id="uName" data-f="full_name" value="${esc(u?.full_name || '')}" maxlength="120"></div>
      <div class="field"><label for="uUser">Username (ixtiyoriy)</label><input class="input" id="uUser" data-f="username" value="${esc(u?.username || '')}" maxlength="64"></div>
      <div class="field"><label for="uRole">Rol</label><select class="input" id="uRole" data-f="role_code">
        ${Object.entries(roles).map(([k, v]) => `<option value="${k}" ${k === (u?.role_code || 'cook') ? 'selected' : ''}>${esc(v)}</option>`).join('')}</select></div>
      <label class="check" style="margin-bottom:14px"><input type="checkbox" data-f="is_active" ${!u || u.is_active ? 'checked' : ''}> Faol</label>
      <button class="btn block" id="uSave">Saqlash</button>
      <div class="hint" style="margin-top:8px">Oshpaz faqat ishlab chiqarish va retsept bo'limlarini ko'radi. Foyda va umumiy moliyaviy hisobot faqat owner'da.</div>`, (root, close) => {
      $('#uSave', root).addEventListener('click', async (e) => {
      const btn = e.currentTarget;
        const f = readForm(root);
        const body = { full_name: f.full_name, username: f.username || null, role_code: f.role_code, is_active: f.is_active };
        setBusy(btn, true);
        try {
          if (u) await api('PUT', `/admin/users/${u.id}`, body);
          else await api('POST', '/admin/users', { ...body, telegram_id: Number(f.telegram_id) });
          toast('Saqlandi', 'success');
          close();
          rerender();
        } catch (err) { errorToast(err); setBusy(btn, false); }
      });
    });
  }

  // ------------------------------------------------------------------ theme & start
  const THEMES = ['auto', 'light', 'dark'];
  function applyTheme(t) {
    document.documentElement.dataset.theme = t === 'auto' ? '' : t;
    if (t === 'auto') document.documentElement.removeAttribute('data-theme');
  }
  let theme = 'auto';
  try { theme = localStorage.getItem('kh-theme') || 'auto'; } catch (_) { /* yozib bo'lmasa — default */ }
  applyTheme(theme);
  $('#themeBtn').addEventListener('click', () => {
    theme = THEMES[(THEMES.indexOf(theme) + 1) % THEMES.length];
    applyTheme(theme);
    try { localStorage.setItem('kh-theme', theme); } catch (_) { /* ignore */ }
    toast(`Mavzu: ${{ auto: 'avto', light: 'yorug\'', dark: 'qorong\'i' }[theme]}`);
  });

  $('#logoutBtn').addEventListener('click', async () => {
    if (!(await confirmBox('Tizimdan chiqasizmi?'))) return;
    try { await api('POST', '/auth/logout'); } catch (_) { /* sessiya baribir tugatiladi */ }
    state.csrf = '';
    showLogin();
  });

  // Topbar: SVG ikonalar
  $('#themeBtn').innerHTML = ic('moon');
  $('#logoutBtn').innerHTML = ic('logout');

  // Telegram integratsiyasi: tema ranglari, header rangi, "Orqaga" tugmasi
  (function initTelegram() {
    const t = tg();
    if (!t || !t.initData) return;
    document.documentElement.classList.add('tg');
    const applyScheme = () => document.documentElement.classList.toggle('tg-dark', t.colorScheme === 'dark');
    applyScheme();
    try {
      t.setHeaderColor('secondary_bg_color');
      t.setBackgroundColor('secondary_bg_color');
      t.onEvent('themeChanged', applyScheme);
      t.BackButton.onClick(() => { if (history.length > 1) history.back(); else location.hash = '#/home'; });
    } catch (_) { /* eski Telegram versiyasi */ }
  })();

  bootstrap();
})();
