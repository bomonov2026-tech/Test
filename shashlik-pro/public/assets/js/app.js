/* SHASHLIK PRO — ilova qobig‘i: autentifikatsiya, navigatsiya, marshrutlash.
 * Ikki rejim: data-mode="web" (admin panel, yon menyu) va "tg" (Telegram Mini App, pastki menyu). */
(function () {
  'use strict';
  var SHP = window.SHP;
  if (!SHP) return;

  var ICONS = {
    dashboard: '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
    users: '<circle cx="9" cy="8" r="4"/><path d="M2 21c0-3.9 3.1-7 7-7s7 3.1 7 7"/><path d="M16 4.1a4 4 0 0 1 0 7.8M22 21c0-3.2-2-5.9-5-6.7"/>',
    roles: '<path d="M12 3l8 3v6c0 4.5-3.4 8.2-8 9-4.6-.8-8-4.5-8-9V6l8-3z"/><path d="M9 12l2 2 4-4"/>',
    audit: '<path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1"/><circle cx="4.5" cy="12" r="1"/><circle cx="4.5" cy="18" r="1"/>',
    settings: '<path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="16" cy="18" r="2"/>',
    profile: '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/>',
  };

  var NAV = [
    { id: 'dashboard', label: 'Bosh sahifa', perm: 'dashboard.view' },
    { id: 'users', label: 'Foydalanuvchilar', perm: 'users.view' },
    { id: 'roles', label: 'Rollar va ruxsatlar', perm: 'roles.view' },
    { id: 'audit', label: 'Audit va kirishlar', perm: 'audit.view' },
    { id: 'settings', label: 'Sozlamalar', perm: 'settings.manage' },
    { id: 'profile', label: 'Profil', perm: null },
  ];

  var mode = SHP.mode;
  var state = { user: null, channel: null, perms: {}, isSuper: false };
  var root = null;
  var view = null;
  var tg = null;
  var backBound = false;

  function icon(id) {
    return '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (ICONS[id] || '') + '</svg>';
  }

  function can(perm) {
    if (!perm) return true;
    return state.isSuper || !!state.perms[perm];
  }

  function visibleNav() {
    return NAV.filter(function (n) { return n.id !== 'profile' && can(n.perm); });
  }

  function applySession(data) {
    var user = data.user;
    state.user = user;
    state.channel = data.channel || null;
    state.isSuper = user.role_code === 'super_admin';
    state.perms = {};
    (user.permissions || []).forEach(function (p) { state.perms[p] = true; });
    SHP.csrf = data.csrf_token || null;
  }

  function currentRoute() {
    var h = (window.location.hash || '').replace(/^#\/?/, '').split('?')[0];
    return h || 'dashboard';
  }

  function go(id) {
    var target = '#/' + id;
    if (window.location.hash === target) {
      route();
    } else {
      window.location.hash = target;
    }
  }

  /* ---------- Telegram ---------- */
  function applyTelegramTheme() {
    tg = window.Telegram && window.Telegram.WebApp ? window.Telegram.WebApp : null;
    if (!tg) return;
    try { tg.ready(); tg.expand(); } catch (_) { /* eski klient */ }
    var p = tg.themeParams || {};
    var s = document.documentElement.style;
    if (p.bg_color) s.setProperty('--bg', p.bg_color);
    if (p.secondary_bg_color) s.setProperty('--surface-2', p.secondary_bg_color);
    if (p.section_bg_color) s.setProperty('--surface', p.section_bg_color);
    if (p.text_color) s.setProperty('--text', p.text_color);
    if (p.hint_color) s.setProperty('--muted', p.hint_color);
    if (p.button_color) { s.setProperty('--primary', p.button_color); s.setProperty('--primary-hover', p.button_color); }
    if (p.button_text_color) s.setProperty('--primary-ink', p.button_text_color);
  }

  function setBackButton(show) {
    if (!tg || !tg.BackButton) return;
    if (!backBound) {
      tg.BackButton.onClick(function () { go('dashboard'); });
      backBound = true;
    }
    if (show) tg.BackButton.show(); else tg.BackButton.hide();
  }

  /* ---------- Shell ---------- */
  function navButton(item, active, labelHtml) {
    return '<button type="button" class="nav-link' + (active ? ' is-active' : '') + '" data-route="' + item.id + '"' +
      (active ? ' aria-current="page"' : '') + '>' + icon(item.id) + labelHtml + '</button>';
  }

  function renderShell() {
    var items = visibleNav();
    var isWeb = mode === 'web';
    var side = '';
    if (isWeb) {
      side = '<aside class="sidebar" aria-label="Asosiy menyu">' +
        '<div class="brand-line"><span class="brand-mark" aria-hidden="true">SP</span><span class="brand-text">SHASHLIK PRO</span></div>' +
        items.map(function (n) { return navButton(n, false, '<span class="label">' + SHP.h(n.label) + '</span>'); }).join('') +
        '<div class="sidebar-foot">' + SHP.h(state.user.full_name) + '</div></aside>';
    }
    var bottom = items.slice(0, 5).map(function (n) {
      return '<button type="button" data-route="' + n.id + '" aria-label="' + SHP.h(n.label) + '">' + icon(n.id) + '<span>' + SHP.h(n.label.split(' ')[0]) + '</span></button>';
    }).join('') +
      '<button type="button" data-route="profile" aria-label="Profil">' + icon('profile') + '<span>Profil</span></button>';

    root.innerHTML =
      '<div class="layout">' + side +
        '<div class="main">' +
          '<header class="topbar">' +
            '<div class="title" id="page-title"></div>' +
            (isWeb ? '<div class="who">' + SHP.h(state.user.full_name) + ' · ' + SHP.h(state.user.role_name) + '</div>' : '') +
            '<button type="button" class="icon-btn" data-route="profile" aria-label="Profil">' + icon('profile') + '</button>' +
          '</div>' +
          '<main class="content" id="view" tabindex="-1"></main>' +
        '</div></div>' +
      '<nav class="bottom-nav" aria-label="Pastki menyu">' + bottom + '</nav>';

    view = document.getElementById('view');
    root.addEventListener('click', function (e) {
      var target = e.target.closest('[data-route]');
      if (target) go(target.getAttribute('data-route'));
    });
  }

  function setActive(id) {
    SHP.$$('[data-route]', root).forEach(function (el) {
      var on = el.getAttribute('data-route') === id;
      el.classList.toggle('is-active', on);
      if (on) el.setAttribute('aria-current', 'page'); else el.removeAttribute('aria-current');
    });
  }

  function setTitle(text) {
    var t = document.getElementById('page-title');
    if (t) t.textContent = text;
    document.title = text + ' — SHASHLIK PRO';
  }

  /* ---------- Marshrutlash ---------- */
  function route() {
    if (!state.user || !view) return;
    var id = currentRoute();
    if (state.user.must_change_password) {
      id = 'profile';
      if (currentRoute() !== 'profile') { window.location.hash = '#/profile'; }
    }
    var item = NAV.filter(function (n) { return n.id === id; })[0];
    if (!item) {
      go('dashboard');
      return;
    }
    setActive(id);
    setTitle(item.label);
    setBackButton(id !== 'dashboard' && mode === 'tg');

    if (!can(item.perm)) {
      view.innerHTML = SHP.state('⛔', 'Ruxsat yo‘q', 'Bu bo‘lim sizning rolingiz uchun mavjud emas.');
      return;
    }
    var pages = window.SHP_PAGES || {};
    var render = pages[id];
    if (typeof render !== 'function') {
      view.innerHTML = SHP.state('🧩', 'Sahifa hali tayyor emas', 'Bu modul keyingi fazada qo‘shiladi.');
      return;
    }
    view.scrollTop = 0;
    Promise.resolve()
      .then(function () { return render(view, api); })
      .catch(function (e) {
        if (e && e.status === 401) return; // onUnauthorized boshqaradi
        view.innerHTML = SHP.state('⚠️', 'Yuklab bo‘lmadi', SHP.errorMessage(e), true) +
          '<div class="form-actions" style="justify-content:center"><button class="btn" data-retry>Qayta urinish</button></div>';
        var btn = view.querySelector('[data-retry]');
        if (btn) btn.addEventListener('click', route);
      });
  }

  /* ---------- Ilova API (sahifalar uchun) ---------- */
  var api = {
    go: go,
    refresh: route,
    can: can,
    user: function () { return state.user; },
    isSuper: function () { return state.isSuper; },
    logout: logout,
    applySession: applySession,
    setTitle: setTitle,
  };
  SHP.app = api;

  async function logout() {
    try { await SHP.post('/auth/logout'); } catch (_) { /* sessiya allaqachon tugagan bo‘lishi mumkin */ }
    SHP.csrf = null;
    if (mode === 'web') {
      window.location.replace(SHP.base + '/login');
    } else {
      root.innerHTML = SHP.state('👋', 'Chiqildi', 'Qayta kirish uchun Mini Appni qayta oching.');
    }
  }

  function fatal(e) {
    root.innerHTML = '<div class="boot">' + SHP.state('⚠️', 'Ilovani ochib bo‘lmadi', SHP.errorMessage(e), true) +
      '<button class="btn btn-primary" data-reload>Qayta yuklash</button></div>';
    var b = root.querySelector('[data-reload]');
    if (b) b.addEventListener('click', function () { window.location.reload(); });
  }

  // 401 ni faqat ilova ishga tushgandan keyin boshqaramiz (boshlang‘ich tekshiruvda emas).
  function bindUnauthorized() {
    SHP.onUnauthorized = function () {
      if (mode === 'web') {
        window.location.replace(SHP.base + '/login');
      } else if (root) {
        SHP.csrf = null;
        root.innerHTML = SHP.state('🔒', 'Sessiya tugadi', 'Mini Appni qayta oching: kirish avtomatik bo‘ladi.', true);
      }
    };
  }

  /* ---------- Boot ---------- */
  async function boot() {
    root = document.getElementById('app');
    if (!root) return;
    if (mode === 'tg') applyTelegramTheme();

    try {
      var me = await SHP.get('/auth/me');
      applySession(me.data);
    } catch (e) {
      if (e.status !== 401) return fatal(e);
      if (mode !== 'tg') {
        window.location.replace(SHP.base + '/login');
        return;
      }
      var initData = tg && tg.initData ? tg.initData : '';
      if (!initData) {
        return fatal(new Error('Bu sahifa faqat Telegram ichida ochiladi.'));
      }
      try {
        var t = await SHP.post('/auth/telegram', { init_data: initData });
        applySession(t.data);
      } catch (e2) {
        return fatal(e2);
      }
    }

    renderShell();
    bindUnauthorized();
    window.addEventListener('hashchange', route);
    route();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
