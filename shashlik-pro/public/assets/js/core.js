/* SHASHLIK PRO — umumiy yadro: API klienti, UI yordamchilari. Global: window.SHP */
(function () {
  'use strict';

  var SHP = (window.SHP = window.SHP || {});
  var body = document.body;

  SHP.mode = body.getAttribute('data-mode') || 'web';
  SHP.base = body.getAttribute('data-base') || '';
  SHP.csrf = null;
  SHP.onUnauthorized = null;

  /* ---------- Xato ---------- */
  function ApiError(status, code, message, fields) {
    var e = new Error(message || 'Xatolik yuz berdi.');
    e.name = 'ApiError';
    e.status = status;
    e.code = code || 'ERROR';
    e.fields = fields || {};
    return e;
  }
  SHP.ApiError = ApiError;

  SHP.errorMessage = function (e) {
    if (!e) return 'Noma’lum xatolik.';
    if (e.name === 'ApiError' && e.code === 'NETWORK') return e.message;
    return e.message || 'Xatolik yuz berdi.';
  };

  /* ---------- API ---------- */
  SHP.api = async function (method, path, payload) {
    var headers = { Accept: 'application/json' };
    var opts = { method: method, headers: headers, credentials: 'same-origin' };
    if (payload !== undefined) {
      headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(payload);
    }
    if (method !== 'GET' && SHP.csrf) {
      headers['X-CSRF-Token'] = SHP.csrf;
    }

    var res;
    try {
      res = await fetch(SHP.base + '/api' + path, opts);
    } catch (_) {
      throw ApiError(0, 'NETWORK', 'Internetga ulanish yo‘q yoki server javob bermayapti.');
    }

    var json = null;
    try { json = await res.json(); } catch (_) { json = null; }

    if (!res.ok) {
      var err = (json && json.error) || {};
      var e = ApiError(res.status, err.code || 'HTTP_' + res.status, err.message || 'Xatolik yuz berdi.', err.fields);
      if (res.status === 401 && typeof SHP.onUnauthorized === 'function') SHP.onUnauthorized(e);
      throw e;
    }
    return json || { data: null };
  };

  SHP.get = function (path) { return SHP.api('GET', path); };
  SHP.post = function (path, body) { return SHP.api('POST', path, body === undefined ? {} : body); };
  SHP.patch = function (path, body) { return SHP.api('PATCH', path, body); };
  SHP.put = function (path, body) { return SHP.api('PUT', path, body); };
  SHP.del = function (path) { return SHP.api('DELETE', path); };

  /** { a: 1, b: '', c: null } → '?a=1' (bo‘sh qiymatlar tashlanadi) */
  SHP.qs = function (obj) {
    var parts = [];
    Object.keys(obj || {}).forEach(function (k) {
      var v = obj[k];
      if (v === null || v === undefined || v === '') return;
      parts.push(encodeURIComponent(k) + '=' + encodeURIComponent(v));
    });
    return parts.length ? '?' + parts.join('&') : '';
  };

  /* ---------- Format ---------- */
  SHP.h = function (value) {
    return String(value === null || value === undefined ? '' : value)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  };

  SHP.money = function (n) {
    if (n === null || n === undefined || n === '') return '—';
    return new Intl.NumberFormat('uz-UZ', { maximumFractionDigits: 0 }).format(Number(n)) + ' UZS';
  };

  SHP.num = function (n) {
    return new Intl.NumberFormat('uz-UZ').format(Number(n || 0));
  };

  /** "2026-12-16 09:30:00" → "16.12.2026 09:30" */
  SHP.dt = function (s) {
    if (!s) return '—';
    var m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(String(s));
    return m ? m[3] + '.' + m[2] + '.' + m[1] + ' ' + m[4] + ':' + m[5] : String(s);
  };

  SHP.todayIso = function () {
    var d = new Date();
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  };

  SHP.debounce = function (fn, ms) {
    var t;
    return function () {
      var args = arguments, self = this;
      clearTimeout(t);
      t = setTimeout(function () { fn.apply(self, args); }, ms || 300);
    };
  };

  /* ---------- DOM ---------- */
  SHP.$ = function (sel, root) { return (root || document).querySelector(sel); };
  SHP.$$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };

  /** Ishonchli bo‘lmagan matn — faqat textContent orqali. */
  SHP.node = function (html) {
    var t = document.createElement('template');
    t.innerHTML = html.trim();
    return t.content.firstElementChild;
  };

  SHP.state = function (icon, title, text, isError) {
    return '<div class="state' + (isError ? ' is-error' : '') + '" role="status">' +
      '<div class="state-ico" aria-hidden="true">' + SHP.h(icon) + '</div>' +
      '<strong>' + SHP.h(title) + '</strong>' +
      (text ? '<span>' + SHP.h(text) + '</span>' : '') + '</div>';
  };

  SHP.skeleton = function (rows) {
    var out = '';
    for (var i = 0; i < (rows || 4); i++) out += '<div class="skeleton" style="width:' + (60 + ((i * 17) % 40)) + '%"></div>';
    return out;
  };

  /* ---------- Toast ---------- */
  SHP.toast = function (message, kind) {
    var host = document.getElementById('toasts');
    if (!host) return;
    var el = document.createElement('div');
    el.className = 'toast' + (kind === 'ok' ? ' is-ok' : kind === 'error' ? ' is-error' : '');
    el.setAttribute('role', kind === 'error' ? 'alert' : 'status');
    el.textContent = message;
    host.appendChild(el);
    setTimeout(function () { el.remove(); }, kind === 'error' ? 5200 : 3200);
  };

  /* ---------- Modal ---------- */
  /**
   * @param {{title: string, content: Node|string, footer?: Node|string, width?: string}} opts
   * @returns {{el: HTMLDialogElement, close: function(): void, body: HTMLElement}}
   */
  SHP.modal = function (opts) {
    var dlg = document.createElement('dialog');
    dlg.className = 'modal';
    if (opts.width) dlg.style.width = opts.width;
    dlg.innerHTML =
      '<div class="modal-inner">' +
        '<div class="modal-head"><h2></h2>' +
        '<button type="button" class="icon-btn" data-close aria-label="Yopish">×</button></div>' +
        '<div class="modal-body"></div>' +
        '<div class="modal-foot" hidden></div>' +
      '</div>';
    dlg.querySelector('h2').textContent = opts.title || '';
    var bodyEl = dlg.querySelector('.modal-body');
    var foot = dlg.querySelector('.modal-foot');
    appendTo(bodyEl, opts.content);
    if (opts.footer) { foot.hidden = false; appendTo(foot, opts.footer); }

    dlg.querySelector('[data-close]').addEventListener('click', function () { dlg.close(); });
    dlg.addEventListener('close', function () { dlg.remove(); });
    dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });
    document.body.appendChild(dlg);
    dlg.showModal();
    return { el: dlg, body: bodyEl, close: function () { dlg.close(); } };
  };

  function appendTo(parent, content) {
    if (content === null || content === undefined) return;
    if (typeof content === 'string') parent.insertAdjacentHTML('beforeend', content);
    else parent.appendChild(content);
  }

  /** Tasdiqlash oynasi. Promise<boolean>. */
  SHP.confirm = function (title, text, okLabel, danger) {
    return new Promise(function (resolve) {
      var footer = document.createElement('div');
      footer.style.display = 'contents';
      var cancel = document.createElement('button');
      cancel.type = 'button'; cancel.className = 'btn'; cancel.textContent = 'Bekor qilish';
      var ok = document.createElement('button');
      ok.type = 'button'; ok.className = 'btn ' + (danger ? 'btn-danger' : 'btn-primary'); ok.textContent = okLabel || 'Tasdiqlash';
      footer.append(cancel, ok);
      var p = document.createElement('p'); p.textContent = text || '';
      var m = SHP.modal({ title: title, content: p, footer: footer, width: 'min(440px, 94vw)' });
      var answered = false;
      function done(v) { if (answered) return; answered = true; resolve(v); m.close(); }
      ok.addEventListener('click', function () { done(true); });
      cancel.addEventListener('click', function () { done(false); });
      m.el.addEventListener('close', function () { done(false); });
    });
  };

  /* ---------- Pagination ---------- */
  /** Sahifalash boshqaruvi. meta: {page, pages, total}. */
  SHP.pager = function (meta, onPage) {
    var wrap = document.createElement('div');
    wrap.className = 'pager';
    var info = document.createElement('span');
    info.className = 'muted small';
    info.textContent = 'Jami: ' + SHP.num(meta.total) + ' ta · ' + meta.page + ' / ' + meta.pages;
    var nav = document.createElement('div');
    nav.className = 'form-actions';
    var prev = document.createElement('button'); prev.className = 'btn btn-sm'; prev.textContent = '‹ Oldingi';
    var next = document.createElement('button'); next.className = 'btn btn-sm'; next.textContent = 'Keyingi ›';
    prev.disabled = meta.page <= 1;
    next.disabled = meta.page >= meta.pages;
    prev.addEventListener('click', function () { onPage(meta.page - 1); });
    next.addEventListener('click', function () { onPage(meta.page + 1); });
    nav.append(prev, next);
    wrap.append(info, nav);
    return wrap;
  };

  /** Form xatolarini maydonlarga ko‘rsatish. */
  SHP.showFieldErrors = function (form, fields) {
    SHP.$$('[data-error-for]', form).forEach(function (el) { el.textContent = ''; });
    SHP.$$('.is-invalid', form).forEach(function (el) { el.classList.remove('is-invalid'); });
    Object.keys(fields || {}).forEach(function (name) {
      var holder = SHP.$('[data-error-for="' + name + '"]', form);
      var input = form.elements[name];
      if (holder) holder.textContent = fields[name];
      if (input && input.classList) input.classList.add('is-invalid');
    });
  };

  /** Tugma yuklanish holati. */
  SHP.busy = function (btn, on, label) {
    if (!btn) return;
    if (on) {
      btn.dataset.label = btn.textContent;
      btn.textContent = label || 'Kuting…';
      btn.disabled = true;
    } else {
      btn.textContent = btn.dataset.label || btn.textContent;
      btn.disabled = false;
    }
  };
})();
