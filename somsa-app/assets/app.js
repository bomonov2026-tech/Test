/* Somsa xona — frontend. Tabiiy JS, freymvorksiz. */
(() => {
  'use strict';

  const CAT = { juftli: 'Juftli somsa', katta: 'Katta somsa' };
  const ORD = ['1-chi', '2-chi', '3-chi', '4-chi', '5-chi', '6-chi', '7-chi', '8-chi', '9-chi', '10-chi'];
  const TABS = ['tandir', 'ombor', 'retsept', 'hisobot', 'sozlama'];

  const S = {
    role: null, tab: 'tandir', st: null, authMode: 'login', timers: false,
    rep: null, from: today(), to: today(),
  };

  /* ---------- yordamchilar ---------- */
  const $ = (s, r = document) => r.querySelector(s);
  const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const num = n => String(Math.round((Number(n) || 0) * 1000) / 1000);
  const ing = id => S.st.ings.find(i => i.id === id);
  const type = id => S.st.types.find(t => t.id === id);
  const tandirName = id => (ORD[id - 1] || id + '-chi') + ' tandir';
  const fmtTime = s => { s = Math.max(0, Math.ceil(s)); return String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0'); };
  const fmtDT = ts => new Date(ts * 1000).toLocaleString('uz-UZ', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
  function today() { const d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
  const isAdmin = () => S.role === 'admin';

  function toast(msg) {
    const t = $('#toast');
    t.textContent = msg; t.classList.add('show');
    clearTimeout(toast._t); toast._t = setTimeout(() => t.classList.remove('show'), 2200);
  }
  async function run(fn) { try { await fn(); } catch (e) { toast(e.message); } }

  function openSheet(html) {
    $('#sheet').innerHTML = '<button class="x" data-act="close" aria-label="Yopish">✕</button>' + html;
    $('#overlay').classList.remove('hidden');
  }
  function closeSheet() { $('#overlay').classList.add('hidden'); $('#sheet').innerHTML = ''; }
  const sheetOpen = () => !$('#overlay').classList.contains('hidden');

  /* ---------- API ---------- */
  async function api(name, { body = null, params = null } = {}) {
    const qs = new URLSearchParams({ api: name, ...(params || {}) });
    const opt = { method: body ? 'POST' : 'GET', headers: { 'X-Somsa': '1', 'Content-Type': 'application/json' }, credentials: 'same-origin' };
    if (body) opt.body = JSON.stringify(body);
    const r = await fetch('index.php?' + qs.toString(), opt);
    let j;
    try { j = await r.json(); }
    catch (e) { throw new Error('Server bilan aloqa xatosi (HTTP ' + r.status + ')'); }
    if (!j.ok) { const err = new Error(j.error || 'Xatolik'); err.status = r.status; throw err; }
    return j;
  }

  /* Parol maydonlari: faqat raqam qabul qilinadi */
  document.addEventListener('input', e => {
    if (e.target.matches && e.target.matches('[data-digits]')) {
      const clean = e.target.value.replace(/\D/g, '');
      if (clean !== e.target.value) e.target.value = clean;
    }
  });

  /* ---------- kirish / sozlash ---------- */
  function showAuth(mode) {
    S.authMode = mode;
    const setup = mode === 'setup';
    $('#authTitle').textContent = setup ? 'Birinchi sozlash' : 'Kirish';
    $('#authHint').textContent = setup
      ? 'Admin paroli o‘rnatilmagan. Admin paroli kamida 6 ta raqam bo‘lsin.'
      : 'Parolni kiriting. Admin — o‘zgartiradi, kuzatuvchi — faqat ko‘radi.';
    $('#pw2').classList.toggle('hidden', !setup);
    $('#pw1').autocomplete = setup ? 'new-password' : 'current-password';
    $('#authBtn').textContent = setup ? 'Saqlash va kirish' : 'Kirish';
    $('#pw1').value = ''; $('#pw2').value = ''; $('#authErr').textContent = '';
    $('#app').classList.add('hidden');
    $('#auth').classList.remove('hidden');
  }

  $('#authForm').addEventListener('submit', async e => {
    e.preventDefault();
    const pw = $('#pw1').value;
    const btn = $('#authBtn');
    btn.disabled = true;
    try {
      if (S.authMode === 'setup') {
        if (pw !== $('#pw2').value) throw new Error('Parollar bir xil emas');
        await api('setup', { body: { password: pw } });
      } else {
        await api('login', { body: { password: pw } });
      }
      await enter();
    } catch (err) {
      $('#authErr').textContent = err.message;
    } finally {
      btn.disabled = false;
    }
  });

  async function enter() {
    const st = await api('state');
    S.role = st.role;
    S.st = st;
    document.body.classList.toggle('viewer', S.role !== 'admin');
    $('#roleBadge').textContent = S.role === 'admin' ? 'Admin' : 'Kuzatuvchi';
    $('#auth').classList.add('hidden');
    $('#app').classList.remove('hidden');
    if (!S.timers) {
      S.timers = true;
      setInterval(tick, 1000);
      setInterval(() => { if (!sheetOpen()) refresh(); }, 15000);   // boshqa qurilmadagi o‘zgarishlar
    }
    if (S.tab === 'hisobot') loadReport(); else render();
  }

  async function refresh() {
    try { S.st = await api('state'); if (S.tab !== 'hisobot') render(); }
    catch (e) { if (e.status === 401) { S.role = null; boot(); } }
  }

  async function boot() {
    const s = await api('status');
    if (s.needs_setup) return showAuth('setup');
    if (!s.role) return showAuth('login');
    await enter();
  }

  $('[data-act="logout"]').addEventListener('click', () => run(async () => {
    await api('logout', { body: {} });
    S.role = null; S.st = null; document.body.classList.remove('viewer');
    location.reload();
  }));

  /* ---------- ko‘rinishlar ---------- */
  function render() {
    if (!S.st) return;
    if (!isAdmin() && S.tab === 'sozlama') S.tab = 'tandir';
    document.querySelectorAll('nav.tabs button').forEach(b => b.classList.toggle('on', b.dataset.tab === S.tab));
    const views = { tandir: tandirView, ombor: omborView, retsept: retseptView, hisobot: hisobotView, sozlama: sozlamaView };
    $('#view').innerHTML = views[S.tab]();
    if (S.tab === 'hisobot') bindReportFilters();
    tick();
  }

  document.querySelector('nav.tabs').addEventListener('click', e => {
    const b = e.target.closest('button[data-tab]');
    if (!b) return;
    S.tab = b.dataset.tab;
    if (S.tab === 'hisobot') return loadReport();
    render();
  });

  /* 1. Tandirlar */
  function tandirView() {
    return '<div class="grid5">' + S.st.tandirs.map(t => {
      if (!t.count) return `<div class="card tandir empty">
          <h3>${esc(tandirName(t.id))}</h3>
          <div class="muted">Bo‘sh</div>
          ${isAdmin() ? `<button class="btn primary sm" data-act="place" data-v="${t.id}">+ Somsa joylash</button>` : ''}
        </div>`;
      const end = t.started_at + t.bake_min * 60;
      return `<div class="card tandir busy" data-start="${t.started_at}" data-end="${end}">
          <h3>${esc(tandirName(t.id))}</h3>
          <div class="ttype">${esc(t.type_name)}</div>
          <div class="muted">${t.count} ta somsa</div>
          <div class="clock">--:--</div>
          <div class="bar"><i></i></div>
          ${isAdmin() ? `<button class="btn ghost sm" data-act="take" data-v="${t.id}">✅ Chiqardi</button>` : ''}
        </div>`;
    }).join('') + '</div>';
  }

  function tick() {
    if (!S.st) return;
    const now = Date.now() / 1000;
    document.querySelectorAll('.tandir.busy').forEach(c => {
      const s = +c.dataset.start, e = +c.dataset.end, rem = e - now;
      c.querySelector('.clock').textContent = rem > 0 ? fmtTime(rem) : 'TAYYOR!';
      c.querySelector('.bar i').style.width = Math.min(100, Math.max(0, (now - s) / (e - s) * 100)) + '%';
      c.classList.toggle('ready', rem <= 0);
    });
  }

  function needHTML(tid, cnt) {
    const t = type(tid);
    if (!t || !(cnt > 0)) return '';
    if (!t.recipe.length) return '<p class="err">Bu tur uchun retsept kiritilmagan</p>';
    return '<ul class="need">' + t.recipe.map(r => {
      const i = ing(r.ingredient_id);
      if (!i) return '';
      const need = r.qty * cnt, short = need > i.stock + 1e-9;
      return `<li class="${short ? 'short' : ''}"><span>${esc(i.name)} <small>(bor: ${num(i.stock)} ${esc(i.unit)})</small></span>
        <b>${num(need)} ${esc(i.unit)}</b></li>`;
    }).join('') + '</ul>';
  }

  function typeOptions(selected) {
    return Object.keys(CAT).map(c => `<optgroup label="${CAT[c]}">` +
      S.st.types.filter(t => t.category === c).map(t =>
        `<option value="${t.id}" ${t.id === selected ? 'selected' : ''}>${esc(t.name)}</option>`).join('') +
      '</optgroup>').join('');
  }

  function openPlace(tid) {
    openSheet(`<h2>${esc(tandirName(tid))}</h2>
      <label class="field"><span>Somsa turi</span><select id="pt">${typeOptions()}</select></label>
      <div class="grid2f">
        <label class="field"><span>Soni (dona)</span><input id="pc" type="number" min="1" inputmode="numeric" value="20"></label>
        <label class="field"><span>Pishish (daqiqa)</span><input id="pb" type="number" min="1" max="120" value="${S.st.settings.default_bake}"></label>
      </div>
      <h4>Ombordan ketadigan masalliqlar</h4>
      <div id="need"></div>
      <div class="row2"><span></span><button class="btn primary" id="go">Joylash</button></div>`);
    const upd = () => { $('#need').innerHTML = needHTML(+$('#pt').value, +$('#pc').value); };
    $('#pt').onchange = upd; $('#pc').oninput = upd; upd();
    $('#go').onclick = () => run(async () => {
      await api('tandir_place', { body: { tandir_id: tid, type_id: +$('#pt').value, count: +$('#pc').value, bake_min: +$('#pb').value } });
      closeSheet(); toast('Joylandi, masalliq ombordan ayirildi');
      await refresh();
    });
  }

  /* 2. Ombor */
  function omborView() {
    return `<div class="toolbar">
        <span class="grow muted">Masalliqlar qoldig‘i</span>
        <button class="btn primary sm admin-only" data-act="ing-new">+ Yangi masalliq</button>
      </div>
      <div class="list">` + S.st.ings.map(i => {
        const low = i.min_stock > 0 && i.stock <= i.min_stock;
        return `<div class="row ${low ? 'low' : ''}">
          <div class="rinfo"><b>${esc(i.name)}</b><small>minimal: ${num(i.min_stock)} ${esc(i.unit)}</small></div>
          <div class="rqty">${num(i.stock)} <small>${esc(i.unit)}</small>${low ? '<span class="badge-low">KAM</span>' : ''}</div>
          <div class="ract admin-only">
            <button class="in" data-act="ing-in" data-v="${i.id}" aria-label="Kirim">+</button>
            <button class="out" data-act="ing-out" data-v="${i.id}" aria-label="Chiqim">−</button>
            <button data-act="ing-edit" data-v="${i.id}" aria-label="Tahrirlash">✏️</button>
          </div></div>`;
      }).join('') + '</div>';
  }

  function openMove(id, sign) {
    const i = ing(id);
    openSheet(`<h2>${sign > 0 ? 'Kirim' : 'Chiqim'}: ${esc(i.name)}</h2>
      <p class="muted">Omborda: ${num(i.stock)} ${esc(i.unit)}</p>
      <label class="field"><span>Miqdor (${esc(i.unit)})</span><input id="mq" type="number" step="any" min="0" inputmode="decimal"></label>
      <label class="field"><span>Izoh</span><input id="mn" maxlength="100" placeholder="masalan: bozordan olindi"></label>
      <button class="btn primary block" id="go">Saqlash</button>`);
    $('#go').onclick = () => run(async () => {
      const q = Math.abs(+$('#mq').value);
      if (!(q > 0)) throw new Error('Miqdorni kiriting');
      await api('ing_move', { body: { id, delta: sign * q, note: $('#mn').value } });
      closeSheet(); await refresh();
    });
  }

  function openIng(id) {
    const i = id ? ing(id) : { name: '', unit: 'kg', min_stock: 0 };
    const units = [...new Set(['kg', 'g', 'dona', 'litr', i.unit])];
    openSheet(`<h2>${id ? 'Masalliqni tahrirlash' : 'Yangi masalliq'}</h2>
      <label class="field"><span>Nomi</span><input id="in" maxlength="100" value="${esc(i.name)}"></label>
      <div class="grid2f">
        <label class="field"><span>O‘lchov birligi</span><select id="iu">${units.map(u => `<option ${u === i.unit ? 'selected' : ''}>${esc(u)}</option>`).join('')}</select></label>
        <label class="field"><span>Minimal qoldiq</span><input id="im" type="number" step="any" min="0" value="${i.min_stock}"></label>
      </div>
      <div class="row2"><span></span><button class="btn primary" id="go">Saqlash</button></div>`);
    $('#go').onclick = () => run(async () => {
      await api('ing_save', { body: { id, name: $('#in').value, unit: $('#iu').value, min_stock: +$('#im').value || 0 } });
      closeSheet(); await refresh();
    });
  }

  /* 3. Retsept */
  function retseptView() {
    return `<div class="toolbar">
        <span class="grow muted">1 ta somsaga ketadigan masalliqlar</span>
        <button class="btn primary sm admin-only" data-act="type-new">+ Yangi tur</button>
      </div>` + Object.keys(CAT).map(c => `<h2 class="gh">${CAT[c]}</h2><div class="list">` +
        S.st.types.filter(t => t.category === c).map(t => `<div class="row">
          <div class="rinfo"><b>${esc(t.name)}</b><small>${t.recipe.length} ta masalliq</small></div>
          <div class="ract admin-only"><button data-act="type-edit" data-v="${t.id}" aria-label="Retsept">✏️</button></div>
        </div>`).join('') + '</div>').join('');
  }

  function openType(id) {
    const t = id ? type(id) : { name: '', category: 'juftli', recipe: [] };
    const q = {};
    t.recipe.forEach(r => { q[r.ingredient_id] = r.qty; });
    const rows = S.st.ings.map(i => `<label class="rrow">
        <span>${esc(i.name)}</span>
        <input type="number" step="any" min="0" inputmode="decimal" data-ing="${i.id}" value="${q[i.id] ?? ''}" placeholder="0">
        <em>${esc(i.unit)}</em></label>`).join('');
    openSheet(`<h2>${id ? 'Somsa turini tahrirlash' : 'Yangi somsa turi'}</h2>
      <label class="field"><span>Nomi</span><input id="tn" maxlength="100" value="${esc(t.name)}"></label>
      <label class="field"><span>Guruh</span><select id="tc">
        <option value="juftli" ${t.category === 'juftli' ? 'selected' : ''}>Juftli somsa</option>
        <option value="katta" ${t.category === 'katta' ? 'selected' : ''}>Katta somsa</option></select></label>
      <h4>Retsept — 1 ta somsa uchun miqdor</h4>
      <div>${rows}</div>
      <div class="row2">${id ? '<button class="btn danger" id="del">O‘chirish</button>' : '<span></span>'}
        <button class="btn primary" id="go">Saqlash</button></div>`);
    $('#go').onclick = () => run(async () => {
      const saved = await api('type_save', { body: { id, name: $('#tn').value, category: $('#tc').value } });
      const items = [...document.querySelectorAll('[data-ing]')].map(el => ({ ingredient_id: +el.dataset.ing, qty: +el.value || 0 }));
      await api('recipe_save', { body: { type_id: saved.id, items } });
      closeSheet(); toast('Saqlandi'); await refresh();
    });
    if (id) $('#del').onclick = () => run(async () => {
      if (!confirm('Bu somsa turini o‘chirasizmi?')) return;
      await api('type_delete', { body: { id } });
      closeSheet(); await refresh();
    });
  }

  /* 4. Hisobot */
  function hisobotView() {
    const r = S.rep;
    const stats = r ? `<div class="stats">
        <div class="stat"><small>Tanlangan davrda tayyorlangan</small><b>${r.total} ta</b></div>
        <div class="stat"><small>Juftli</small><b>${r.types.filter(t => t.category === 'juftli').reduce((s, t) => s + t.total, 0)} ta</b></div>
        <div class="stat"><small>Katta</small><b>${r.types.filter(t => t.category === 'katta').reduce((s, t) => s + t.total, 0)} ta</b></div>
      </div>
      <h2 class="gh">Somsa turlari bo‘yicha</h2>
      <div class="list">${r.types.map(t => `<div class="row">
          <div class="rinfo"><b>${esc(t.name)}</b><small>${CAT[t.category]}</small></div>
          <div class="rqty">${t.total} ta</div></div>`).join('')}</div>
      <h2 class="gh">Sarflangan masalliqlar</h2>
      <div class="list">${r.ingredients.length ? r.ingredients.map(i => `<div class="row">
          <div class="rinfo"><b>${esc(i.name)}</b></div>
          <div class="rqty">${num(i.used)} <small>${esc(i.unit)}</small></div></div>`).join('')
        : '<div class="muted">Bu davrda sarf yo‘q</div>'}</div>` : '<div class="muted">Yuklanmoqda…</div>';

    return `<div class="filters">
        <label>Boshlanish<input type="date" id="rf" value="${S.from}"></label>
        <label>Tugash<input type="date" id="rt" value="${S.to}"></label>
        <button class="btn ghost sm" id="rshow">Ko‘rsatish</button>
        <a class="btn primary sm" id="rcsv" href="index.php?api=export&from=${S.from}&to=${S.to}">⬇ CSV</a>
      </div>` + stats + '<h2 class="gh">Ombor harakatlari (so‘nggi 40)</h2><div class="list">' +
      (S.st.log.length ? S.st.log.map(l => `<div class="row">
          <div class="rinfo"><b>${esc(l.name)}</b><small>${esc(l.note)} · ${fmtDT(l.created_at)}</small></div>
          <div class="rqty ${l.delta < 0 ? 'neg' : 'pos'}">${l.delta > 0 ? '+' : ''}${num(l.delta)} ${esc(l.unit)}</div></div>`).join('')
        : '<div class="muted">Hozircha harakat yo‘q</div>') + '</div>';
  }

  function bindReportFilters() {
    const btn = $('#rshow');
    if (btn) btn.onclick = () => loadReport($('#rf').value, $('#rt').value);
  }

  async function loadReport(from = S.from, to = S.to) {
    S.from = from; S.to = to;
    S.tab = 'hisobot';
    document.querySelectorAll('nav.tabs button').forEach(b => b.classList.toggle('on', b.dataset.tab === 'hisobot'));
    if (!S.rep) $('#view').innerHTML = hisobotView();
    try {
      S.rep = await api('report', { params: { from, to } });
    } catch (e) { return toast(e.message); }
    $('#view').innerHTML = hisobotView();
    bindReportFilters();
    const c = $('#rcsv'); if (c) c.href = `index.php?api=export&from=${from}&to=${to}`;
    // Joriy filtrlar qiymatlarini saqlab qolish
    const rf = $('#rf'), rt = $('#rt');
    if (rf) rf.value = from; if (rt) rt.value = to;
  }

  /* 5. Sozlama (faqat admin) */
  function sozlamaView() {
    const s = S.st.settings;
    return `<h2 class="gh">Umumiy</h2>
      <div class="row" style="margin-bottom:12px">
        <div class="rinfo"><b>Standart pishish vaqti</b><small>daqiqa</small></div>
        <input id="sb" type="number" min="1" max="120" value="${s.default_bake}" style="width:90px;padding:9px;border:1.5px solid var(--line);border-radius:10px;font-size:15px">
        <button class="btn primary sm" id="sbSave">Saqlash</button>
      </div>
      <h2 class="gh">Kirish parollari</h2>
      <div class="card" style="gap:10px">
        <label class="field" style="margin:0"><span>Admin paroli (yangilash)</span>
          <input id="pa" class="pin" type="password" inputmode="numeric" pattern="[0-9]*" data-digits placeholder="Yangi admin paroli (kamida 6 raqam)" autocomplete="new-password"></label>
        <button class="btn primary sm" id="paSave" style="align-self:flex-start">Admin parolini yangilash</button>
        <div class="sec"></div>
        <label class="field" style="margin:0"><span>Kuzatuvchi paroli</span>
          <input id="pv" class="pin" type="password" inputmode="numeric" pattern="[0-9]*" data-digits placeholder="${s.viewer_enabled ? 'Yangi parol (yoki o‘chirish uchun bo‘sh qoldirib saqlang)' : 'Kuzatuvchi paroli (kamida 6 raqam)'}" autocomplete="new-password"></label>
        <div class="muted" style="font-size:13px">Holat: ${s.viewer_enabled ? '✅ yoqilgan (faqat ko‘rish)' : '⛔ o‘chirilgan'}</div>
        <button class="btn primary sm" id="pvSave" style="align-self:flex-start">Kuzatuvchi parolini saqlash</button>
      </div>`;
  }

  document.addEventListener('click', e => {
    const t = e.target.closest('[data-act],#sbSave,#paSave,#pvSave');
    if (!t) return;
    if (t.id === 'sbSave') return run(async () => {
      await api('settings_save', { body: { default_bake: +$('#sb').value } });
      toast('Saqlandi'); await refresh();
    });
    if (t.id === 'paSave') return run(async () => {
      const v = $('#pa').value;
      if (!v) throw new Error('Yangi parolni kiriting');
      await api('settings_save', { body: { admin_password: v } });
      toast('Admin paroli yangilandi'); $('#pa').value = '';
    });
    if (t.id === 'pvSave') return run(async () => {
      const v = $('#pv').value;
      const off = v === '' && S.st.settings.viewer_enabled;
      if (off && !confirm('Kuzatuvchi kirishi o‘chirilsinmi?')) return;
      await api('settings_save', { body: { viewer_password: v } });
      toast(off ? 'Kuzatuvchi o‘chirildi' : 'Kuzatuvchi paroli saqlandi');
      $('#pv').value = ''; await refresh();
    });
    switch (t.dataset.act) {
      case 'close': return closeSheet();
      case 'place': return openPlace(+t.dataset.v);
      case 'take': return run(async () => {
        if (!confirm('Somsalar chiqarildimi? Katak bo‘shaydi.')) return;
        await api('tandir_take', { body: { tandir_id: +t.dataset.v } });
        await refresh();
      });
      case 'ing-in': return openMove(+t.dataset.v, 1);
      case 'ing-out': return openMove(+t.dataset.v, -1);
      case 'ing-edit': return openIng(+t.dataset.v);
      case 'ing-new': return openIng(0);
      case 'type-edit': return openType(+t.dataset.v);
      case 'type-new': return openType(0);
    }
  });

  boot().catch(e => toast(e.message));
})();
