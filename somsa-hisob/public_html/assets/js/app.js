/* SOMSA HISOB — frontend yadrosi: Telegram boot, sessiya, API, marshrut, modal, xabarlar. */
(function () {
  'use strict';

  var BASE = (document.body.getAttribute('data-base') || '');
  var API = BASE + '/api';
  var STORE_KEY = 'somsa.session.v1';
  var APP_NAME = document.body.getAttribute('data-name') || 'SOMSA HISOB';

  var state = { session: null, user: null, settings: {}, initData: '', booted: false };
  var app = document.getElementById('app');
  var topbar = document.getElementById('topbar');
  var sheetWrap = document.getElementById('sheetWrap');

  var TABS = [
    { id: 'dashboard', label: 'Bosh', icon: 'home' },
    { id: 'ingredients', label: 'Ombor', icon: 'box' },
    { id: 'recipes', label: 'Retsept', icon: 'book' },
    { id: 'production', label: 'Ishlab', icon: 'factory' },
    { id: 'sales', label: 'Sotuv', icon: 'cart' },
    { id: 'expenses', label: 'Xarajat', icon: 'wallet' },
    { id: 'reports', label: 'Hisobot', icon: 'chart' }
  ];

  var ICONS = {
    home: '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/>',
    box: '<path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/>',
    book: '<path d="M4 4h10a4 4 0 0 1 4 4v12H8a4 4 0 0 1-4-4z"/><path d="M4 16a4 4 0 0 1 4-4h10"/>',
    factory: '<path d="M3 21V9l6 4V9l6 4V5h6v16z"/><path d="M7 21v-3M11 21v-3M15 21v-3M19 21v-3"/>',
    cart: '<circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.5 12h11L21 7H6"/>',
    wallet: '<rect x="3" y="6" width="18" height="14" rx="3"/><path d="M16 13h2"/><path d="M3 10h18"/>',
    chart: '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 5-6"/>',
    plus: '<path d="M12 5v14M5 12h14"/>',
    check: '<path d="M20 6L9 17l-5-5"/>',
    x: '<path d="M18 6L6 18M6 6l12 12"/>',
    edit: '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
    trash: '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M6 6l1 15h10l1-15"/>',
    send: '<path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4z"/>',
    download: '<path d="M12 3v12"/><path d="M7 10l5 5 5-5"/><path d="M5 21h14"/>',
    user: '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
    lock: '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
    list: '<path d="M8 6h13M8 12h13M8 18h13"/><path d="M3 6h.01M3 12h.01M3 18h.01"/>',
    refresh: '<path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/>',
    empty: '<rect x="3" y="4" width="18" height="16" rx="3"/><path d="M3 10h18"/>'
  };

  function icon(name) {
    return '<svg viewBox="0 0 24 24" aria-hidden="true">' + (ICONS[name] || '') + '</svg>';
  }

  /* ---------- Yordamchi funksiyalar ---------- */
  function esc(v) {
    return String(v === null || v === undefined ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function fmt(n, digits) {
    var x = Number(n) || 0;
    var d = digits || 0;
    var neg = x < 0;
    var parts = Math.abs(x).toFixed(d).split('.');
    var grouped = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
    return (neg ? '−' : '') + grouped + (parts[1] ? ',' + parts[1] : '');
  }

  function money(n) {
    return fmt(n, 0) + ' ' + currency();
  }

  function currency() {
    return state.settings.currency || 'so‘m';
  }

  function num(v) {
    if (typeof v === 'number') return v;
    return parseFloat(String(v || '').replace(/\s/g, '').replace(',', '.')) || 0;
  }

  function uuid() {
    if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
    var b = new Uint8Array(16);
    crypto.getRandomValues(b);
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    var h = Array.prototype.map.call(b, function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
    return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
  }

  function todayStr() {
    var d = new Date();
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  }

  function isAdmin() {
    return !!state.user && state.user.role === 'admin';
  }

  /* ---------- Xato turi ---------- */
  function ApiError(message, code, status, details) {
    this.name = 'ApiError';
    this.message = message;
    this.code = code;
    this.status = status;
    this.details = details || {};
  }
  ApiError.prototype = Object.create(Error.prototype);

  /* ---------- API ---------- */
  function headers(method) {
    var h = { 'Accept': 'application/json', 'X-Init-Data': state.initData };
    if (state.session) {
      h['Authorization'] = 'Bearer ' + state.session.token;
      if (method !== 'GET') h['X-CSRF-Token'] = state.session.csrf;
    }
    return h;
  }

  function parseError(res, text) {
    var data = null;
    try { data = JSON.parse(text); } catch (_) { data = null; }
    var err = (data && data.error) || {};
    return new ApiError(err.message || ('Serverda xatolik (' + res.status + ')'), err.code || ('http_' + res.status), res.status, err.details || {});
  }

  function api(method, path, body, opts) {
    opts = opts || {};
    var h = headers(method);
    var payload;
    if (body !== undefined && method !== 'GET') {
      h['Content-Type'] = 'application/json';
      payload = JSON.stringify(body);
    }
    return fetch(API + path, { method: method, headers: h, body: payload, cache: 'no-store', credentials: 'omit' })
      .then(function (res) {
        return res.text().then(function (text) {
          if (!res.ok) throw parseError(res, text);
          return text ? JSON.parse(text) : {};
        });
      })
      .catch(function (e) {
        if (e instanceof ApiError) {
          if (!opts.noRetry && (e.code === 'session_expired' || e.code === 'no_session')) {
            return silentRelogin().then(function () { return api(method, path, body, { noRetry: true }); });
          }
          throw e;
        }
        throw new ApiError('Internet aloqasi yo‘q yoki server javob bermadi.', 'network', 0, {});
      });
  }

  function silentRelogin() {
    state.session = null;
    return api('POST', '/auth/login', { init_data: state.initData }, { noRetry: true }).then(function (res) {
      saveSession(res);
    });
  }

  function download(path, fallbackName) {
    var h = headers('GET');
    return fetch(API + path, { headers: h, cache: 'no-store', credentials: 'omit' }).then(function (res) {
      if (!res.ok) {
        return res.text().then(function (t) { throw parseError(res, t); });
      }
      var cd = res.headers.get('Content-Disposition') || '';
      var m = /filename="([^"]+)"/.exec(cd);
      var name = m ? m[1] : fallbackName;
      return res.blob().then(function (blob) {
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url;
        a.download = name;
        document.body.appendChild(a);
        a.click();
        setTimeout(function () { URL.revokeObjectURL(url); a.remove(); }, 4000);
        toast('Fayl yuklab olindi: ' + name, 'ok');
      });
    });
  }

  /* ---------- Sessiya ---------- */
  function saveSession(res) {
    state.session = { token: res.token, csrf: res.csrf_token, expires: Date.now() + (res.expires_in || 0) * 1000 };
    state.user = res.user;
    try { sessionStorage.setItem(STORE_KEY, JSON.stringify({ session: state.session, user: state.user })); } catch (_) { /* ixtiyoriy */ }
  }

  function loadSession() {
    try {
      var raw = sessionStorage.getItem(STORE_KEY);
      if (!raw) return null;
      var data = JSON.parse(raw);
      if (!data.session || data.session.expires < Date.now()) return null;
      return data;
    } catch (_) { return null; }
  }

  function clearSession() {
    state.session = null;
    state.user = null;
    try { sessionStorage.removeItem(STORE_KEY); } catch (_) { /* ixtiyoriy */ }
  }

  function applyMe(me) {
    state.user = me.user;
    state.settings = me.settings || {};
    document.body.classList.toggle('viewer', me.user.role !== 'admin');
    document.getElementById('brandSub').textContent = me.user.full_name + ' · ' + (me.user.role === 'admin' ? 'Hisobchi' : 'Kuzatuvchi');
    topbar.hidden = false;
  }

  function tryLogin(code) {
    return api('POST', '/auth/login', { init_data: state.initData, access_code: code || undefined }, { noRetry: true })
      .then(function (res) {
        saveSession(res);
        return api('GET', '/me', undefined, { noRetry: true });
      })
      .then(function (me) {
        applyMe(me);
        go();
      })
      .catch(function (e) {
        if (e.code === 'code_required' || e.code === 'invalid_code') {
          showLogin(e.code === 'invalid_code' ? e.message : '');
          return;
        }
        showMessage('Kirish mumkin emas', e.message, true);
      });
  }

  /* ---------- Ekranlar ---------- */
  function showMessage(title, text, isError) {
    topbar.hidden = true;
    app.innerHTML =
      '<div class="login"><div class="login-card">' +
      '<div class="logo">S</div><h1>' + esc(title) + '</h1>' +
      '<p class="muted" style="margin-top:8px">' + esc(text) + '</p>' +
      (isError ? '<div class="btn-row" style="margin-top:18px"><button class="btn secondary" id="retryBtn" type="button">Qayta urinish</button></div>' : '') +
      '</div></div>';
    var r = document.getElementById('retryBtn');
    if (r) r.addEventListener('click', boot);
  }

  function showLogin(errorText) {
    topbar.hidden = true;
    app.innerHTML =
      '<section class="login"><div class="login-card">' +
      '<div class="logo">S</div><h1>' + esc(APP_NAME) + '</h1>' +
      '<p class="muted" style="margin-bottom:18px">Birinchi kirishda hisobchi bergan kirish kodini kiriting. Keyingi kirishlar kodsiz.</p>' +
      '<form class="card" id="loginForm" novalidate>' +
      '<div class="field"><label for="accessCode">Kirish kodi</label>' +
      '<input id="accessCode" class="code-input" inputmode="text" autocomplete="off" maxlength="16" placeholder="XXXX-XXXX-XXXX" required></div>' +
      (errorText ? '<div class="banner error">' + esc(errorText) + '</div>' : '') +
      '<button class="btn" type="submit" id="loginBtn">Kirish</button>' +
      '</form></div></section>';
    var form = document.getElementById('loginForm');
    var input = document.getElementById('accessCode');
    input.focus();
    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var code = input.value.trim();
      if (code.replace(/[^A-Za-z0-9]/g, '').length < 12) {
        toast('Kirish kodini to‘liq kiriting (12 belgi).', 'error');
        return;
      }
      var btn = document.getElementById('loginBtn');
      btn.disabled = true;
      tryLogin(code).finally(function () { btn.disabled = false; });
    });
  }

  function notInTelegram() {
    showMessage('Telegram ichida oching', 'Bu ilova faqat Telegram Web App ichida ishlaydi. Botdagi «Panel» tugmasini bosing.', false);
  }

  /* ---------- Menyu va marshrut ---------- */
  function openMenu() {
    var current = currentRoute();
    var items = TABS.slice();
    if (state.user && state.user.role === 'admin') items.push({ id: 'admin', label: 'Boshqaruv', icon: 'check' });
    var body = openSheet('Menyu', '<div class="menu-list">' + items.map(function (t) {
      return '<button class="menu-item' + (t.id === current ? ' active' : '') + '" data-route="' + t.id + '" type="button">' +
        icon(t.icon) + '<span>' + esc(t.label) + '</span></button>';
    }).join('') + '</div>');
    body.addEventListener('click', function (ev) {
      var btn = ev.target.closest('[data-route]');
      if (!btn) return;
      closeSheet();
      go(btn.getAttribute('data-route'));
    });
  }

  function currentRoute() {
    var h = (location.hash || '#/dashboard').replace(/^#\//, '');
    return h.split('/')[0] || 'dashboard';
  }

  function go(route) {
    if (!route) {
      route_();
      return;
    }
    var h = '#/' + route;
    if (location.hash === h) {
      route_();
    } else {
      location.hash = h;
    }
  }

  function route_() {
    if (!state.user) return;
    var parts = (location.hash || '#/dashboard').replace(/^#\//, '').split('/');
    var name = parts[0] || 'dashboard';
    var arg = parts[1];
    var pages = window.SomsaPages || {};
    var page = pages[name] || pages.dashboard;
    closeSheet();
    app.innerHTML = '<div class="boot"><div class="spinner"></div><p>Yuklanmoqda…</p></div>';
    window.scrollTo(0, 0);
    Promise.resolve()
      .then(function () { return page(app, arg, helpers); })
      .catch(function (e) {
        app.innerHTML = '<div class="banner error">' + esc(e.message || 'Noma’lum xatolik') + '</div>' +
          '<button class="btn secondary" type="button" data-reload="1">Qayta yuklash</button>';
        var rb = app.querySelector('[data-reload]');
        if (rb) rb.addEventListener('click', function () { location.reload(); });
      });
  }

  /* ---------- Modal (sheet) ---------- */
  function openSheet(title, bodyHtml) {
    sheetWrap.innerHTML = '<div class="sheet" role="dialog" aria-modal="true" aria-label="' + esc(title) + '">' +
      '<div class="grip"></div>' +
      '<div class="sheet-head"><h2>' + esc(title) + '</h2>' +
      '<button class="icon-btn" type="button" data-close aria-label="Yopish">' + icon('x') + '</button></div>' +
      '<div class="sheet-body">' + bodyHtml + '</div></div>';
    sheetWrap.hidden = false;
    return sheetWrap.querySelector('.sheet-body');
  }

  function closeSheet() {
    sheetWrap.hidden = true;
    sheetWrap.innerHTML = '';
  }

  /* ---------- Xabarlar va tasdiqlash ---------- */
  function toast(message, type) {
    var wrap = document.getElementById('toasts');
    var el = document.createElement('div');
    el.className = 'toast ' + (type || '');
    el.textContent = message;
    wrap.appendChild(el);
    setTimeout(function () { el.remove(); }, 3600);
  }

  function confirmBox(message) {
    var tg = window.Telegram && window.Telegram.WebApp;
    if (tg && typeof tg.showConfirm === 'function') {
      return new Promise(function (resolve) { tg.showConfirm(message, function (ok) { resolve(!!ok); }); });
    }
    return Promise.resolve(window.confirm(message));
  }

  function errorMessage(e) {
    if (e && e.code === 'insufficient_stock') return e.message;
    return (e && e.message) || 'Noma’lum xatolik';
  }

  var helpers = {
    api: api,
    download: download,
    esc: esc,
    fmt: fmt,
    money: money,
    num: num,
    uuid: uuid,
    icon: icon,
    today: todayStr,
    isAdmin: isAdmin,
    openSheet: openSheet,
    closeSheet: closeSheet,
    toast: toast,
    confirm: confirmBox,
    go: go,
    state: state,
    errorMessage: errorMessage,
    currency: currency
  };
  window.Somsa = helpers;

  /* ---------- Hodisalar ---------- */
  document.getElementById('menuBtn').addEventListener('click', openMenu);
  sheetWrap.addEventListener('click', function (ev) {
    if (ev.target === sheetWrap || ev.target.closest('[data-close]')) closeSheet();
  });
  window.addEventListener('hashchange', route_);
  document.getElementById('adminBtn').addEventListener('click', function () { go('admin'); });
  document.getElementById('logoutBtn').addEventListener('click', function () {
    confirmBox('Tizimdan chiqasizmi?').then(function (ok) {
      if (!ok) return;
      api('POST', '/auth/logout', {}).catch(function () { /* baribir chiqamiz */ }).then(function () {
        clearSession();
        location.hash = '';
        showLogin('');
      });
    });
  });

  /* ---------- Boot ---------- */
  function boot() {
    var tg = window.Telegram && window.Telegram.WebApp;
    if (!tg || !tg.initData) {
      notInTelegram();
      return;
    }
    try { tg.ready(); tg.expand(); } catch (_) { /* eski klient */ }
    state.initData = tg.initData;

    var stored = loadSession();
    if (stored) {
      state.session = stored.session;
      state.user = stored.user;
      api('GET', '/me').then(function (me) {
        applyMe(me);
        go();
      }).catch(function () {
        clearSession();
        tryLogin('');
      });
      return;
    }
    tryLogin('');
  }

  // Skriptlar defer bilan yuklanadi: DOM tayyor, to'g'ridan-to'g'ri ishga tushiramiz.
  boot();
  state.booted = true;
})();
