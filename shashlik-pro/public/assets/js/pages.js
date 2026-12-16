/* SHASHLIK PRO — sahifalar. Har bir sahifa: render(view, app) → Promise.
 * Barcha ma’lumot API dan keladi; foydalanuvchi matni faqat SHP.h orqali chiqariladi. */
(function () {
  'use strict';
  var SHP = window.SHP;
  if (!SHP) return;
  var h = SHP.h;

  /* ---------- Umumiy yordamchilar ---------- */
  function pageHead(title, subtitle, actionsHtml) {
    return '<div class="page-head"><div><h1>' + h(title) + '</h1>' +
      (subtitle ? '<p>' + h(subtitle) + '</p>' : '') + '</div>' +
      (actionsHtml ? '<div class="form-actions">' + actionsHtml + '</div>' : '') + '</div>';
  }

  function fieldRow(label, inner, hint) {
    return '<label class="field"><span class="field-label">' + h(label) + '</span>' + inner +
      (hint ? '<span class="field-hint">' + h(hint) + '</span>' : '') + '</label>';
  }

  function selectHtml(name, options, selected, attrs) {
    return '<select name="' + name + '"' + (attrs || '') + '>' + options.map(function (o) {
      return '<option value="' + h(o.value) + '"' + (String(o.value) === String(selected) ? ' selected' : '') + '>' + h(o.label) + '</option>';
    }).join('') + '</select>';
  }

  function checkHtml(name, label, checked, disabled) {
    return '<label class="check"><input type="checkbox" name="' + name + '"' + (checked ? ' checked' : '') +
      (disabled ? ' disabled' : '') + '><span>' + h(label) + '</span></label>';
  }

  function table(columns, rowsHtml, opts) {
    var head = columns.map(function (c) { return '<th>' + h(c) + '</th>'; }).join('');
    return '<div class="table-wrap"><table class="data' + (opts && opts.stack === false ? '' : ' stack') + '">' +
      '<thead><tr>' + head + '</tr></thead><tbody>' + rowsHtml + '</tbody></table></div>';
  }

  function td(label, html, cls) {
    return '<td data-label="' + h(label) + '"' + (cls ? ' class="' + cls + '"' : '') + '>' + html + '</td>';
  }

  function badge(text, kind) {
    return '<span class="badge badge-' + (kind || 'info') + '">' + h(text) + '</span>';
  }

  function errBox(form, e) {
    if (e && e.fields) SHP.showFieldErrors(form, e.fields);
    var box = SHP.$('.form-alert', form);
    if (box) { box.textContent = SHP.errorMessage(e); box.hidden = false; box.classList.remove('is-ok'); }
  }

  function formValues(form) {
    var out = {};
    Array.prototype.forEach.call(form.elements, function (el) {
      if (!el.name || el.disabled) return;
      out[el.name] = el.type === 'checkbox' ? el.checked : el.value;
    });
    return out;
  }

  function loading(view) { view.innerHTML = '<div class="card">' + SHP.skeleton(5) + '</div>'; }

  function copyText(text) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      return navigator.clipboard.writeText(text).then(function () { SHP.toast('Nusxalandi', 'ok'); }, function () { SHP.toast('Nusxalab bo‘lmadi', 'error'); });
    }
    return Promise.resolve(SHP.toast('Nusxalab bo‘lmadi — matnni qo‘lda belgilang', 'error'));
  }

  /* ============================================================
   * DASHBOARD
   * ============================================================ */
  var dash = { range: 'today', from: '', to: '' };

  function renderDashboard(view) {
    view.innerHTML = pageHead('Bosh sahifa', 'Ko‘rsatkichlar ma’lumotlar bazasidagi haqiqiy yozuvlardan hisoblanadi.') +
      '<div class="toolbar">' +
        selectHtml('range', [
          { value: 'today', label: 'Bugun' }, { value: 'yesterday', label: 'Kecha' },
          { value: 'week', label: 'Bu hafta' }, { value: 'month', label: 'Bu oy' },
          { value: 'custom', label: 'Oraliq' },
        ], dash.range, ' aria-label="Sana oralig‘i"') +
        '<input type="date" name="from" aria-label="Boshlanish" value="' + h(dash.from) + '" hidden>' +
        '<input type="date" name="to" aria-label="Tugash" value="' + h(dash.to) + '" hidden>' +
        '<button class="btn btn-sm" type="button" data-apply hidden>Qo‘llash</button>' +
      '</div>' +
      '<div id="dash-body">' + SHP.skeleton(6) + '</div>';

    var rangeSel = SHP.$('select[name="range"]', view);
    var fromIn = SHP.$('input[name="from"]', view);
    var toIn = SHP.$('input[name="to"]', view);
    var applyBtn = SHP.$('[data-apply]', view);

    function toggleCustom() {
      var custom = rangeSel.value === 'custom';
      fromIn.hidden = !custom; toIn.hidden = !custom; applyBtn.hidden = !custom;
      if (custom && !fromIn.value) { fromIn.value = SHP.todayIso(); toIn.value = SHP.todayIso(); }
    }
    rangeSel.addEventListener('change', function () {
      dash.range = rangeSel.value;
      toggleCustom();
      if (dash.range !== 'custom') load();
    });
    applyBtn.addEventListener('click', function () {
      if (!fromIn.value || !toIn.value) { SHP.toast('Sanalarni tanlang', 'error'); return; }
      dash.from = fromIn.value; dash.to = toIn.value; load();
    });
    toggleCustom();

    function load() {
      var body = SHP.$('#dash-body', view);
      body.innerHTML = SHP.skeleton(6);
      var qs = SHP.qs({ range: dash.range, from: dash.range === 'custom' ? dash.from : '', to: dash.range === 'custom' ? dash.to : '' });
      return SHP.get('/dashboard' + qs).then(function (res) {
        draw(body, res.data);
      }).catch(function (e) {
        body.innerHTML = SHP.state('⚠️', 'Ma’lumot yuklanmadi', SHP.errorMessage(e), true);
      });
    }

    return load();
  }

  function draw(body, d) {
    var s = d.security;
    var chart = d.chart;
    var max = 1;
    chart.labels.forEach(function (_, i) { max = Math.max(max, chart.success[i], chart.failed[i]); });
    var step = chart.labels.length > 14 ? Math.ceil(chart.labels.length / 14) : 1;

    var cols = chart.labels.map(function (label, i) {
      var ok = Math.round((chart.success[i] / max) * 100);
      var bad = Math.round((chart.failed[i] / max) * 100);
      var parts = label.split('-');
      return '<div class="chart-col" title="' + h(label + ': muvaffaqiyatli ' + chart.success[i] + ', xato ' + chart.failed[i]) + '">' +
        '<div class="chart-bars"><div class="chart-bar ok" style="height:' + ok + '%"></div>' +
        '<div class="chart-bar bad" style="height:' + bad + '%"></div></div>' +
        '<span class="chart-label">' + (i % step === 0 ? h(parts[2] + '.' + parts[1]) : '&nbsp;') + '</span></div>';
    }).join('');

    var modules = d.modules.map(function (m) {
      return '<div class="module-row"><div><strong>' + h(m.name) + '</strong><div class="small muted">' + h(m.phase) + '-faza</div></div>' +
        (m.status === 'ready' ? badge('Tayyor', 'ok') : badge('Tez orada', 'warn')) + '</div>';
    }).join('');

    body.innerHTML =
      '<p class="muted small">Oraliq: <strong>' + h(d.range.label) + '</strong> · ' + h(d.range.from) +
        (d.range.to !== d.range.from ? ' — ' + h(d.range.to) : '') + '</p>' +
      '<div class="kpi-grid">' +
        stat('Faol foydalanuvchilar', SHP.num(s.users_active), 'Jami: ' + SHP.num(s.users_total)) +
        stat('Faol sessiyalar', SHP.num(s.active_sessions), 'Hozir tizimda', '') +
        stat('Muvaffaqiyatli kirishlar', SHP.num(s.logins_success), 'Tanlangan oraliqda', 'good') +
        stat('Xato urinishlar', SHP.num(s.logins_failed), 'Parol/Telegram rad etilgan', s.logins_failed > 0 ? 'bad' : '') +
      '</div>' +
      '<div class="grid-2" style="margin-top:14px">' +
        '<section class="card"><div class="card-head"><h2>Kirishlar (kunlik)</h2>' +
          '<div class="legend"><span><i style="background:var(--green)"></i>Muvaffaqiyatli</span><span><i style="background:var(--red)"></i>Xato</span></div></div>' +
          (chart.labels.length ? '<div class="chart">' + cols + '</div>' : SHP.state('📭', 'Ma’lumot yo‘q', '')) +
        '</section>' +
        '<section class="card"><div class="card-head"><h2>Modullar holati</h2></div>' +
          '<div class="module-list">' + modules + '</div>' +
          '<p class="small muted" style="margin-top:12px">Ishlab chiqarish, sotuv va moliya ko‘rsatkichlari modullar tayyor bo‘lgach shu sahifada paydo bo‘ladi. Ularning qiymatlari ma’lumotlar bazasidan olinadi — qo‘lda kiritilmaydi.</p>' +
        '</section>' +
      '</div>' +
      '<p class="small muted" style="margin-top:12px">Yangilangan: ' + h(SHP.dt(d.generated_at)) + '</p>';

    function stat(label, value, sub, tone) {
      return '<div class="stat' + (tone === 'good' ? ' is-good' : tone === 'bad' ? ' is-bad' : '') + '">' +
        '<span class="stat-label">' + h(label) + '</span><span class="stat-value">' + h(value) + '</span>' +
        '<span class="stat-sub">' + h(sub) + '</span></div>';
    }
  }

  /* ============================================================
   * FOYDALANUVCHILAR
   * ============================================================ */
  var users = { q: '', role_id: '', active: '', page: 1, sort: 'full_name', dir: 'asc' };

  function renderUsers(view, app) {
    var canManage = app.can('users.manage');
    return SHP.get('/role-options').then(function (rolesRes) {
      var roles = rolesRes.data;
      view.innerHTML = pageHead('Foydalanuvchilar', 'Xodimlar, rollar va Telegram ulanishi', canManage ? '<button class="btn btn-primary" data-new>+ Yangi foydalanuvchi</button>' : '') +
        '<div class="toolbar">' +
          '<input class="grow" type="search" name="q" placeholder="Ism, login, email yoki telefon" aria-label="Qidirish" value="' + h(users.q) + '">' +
          selectHtml('role_id', [{ value: '', label: 'Barcha rollar' }].concat(roles.map(function (r) { return { value: r.id, label: r.name }; })), users.role_id, ' aria-label="Rol bo‘yicha"') +
          selectHtml('active', [{ value: '', label: 'Barcha holatlar' }, { value: '1', label: 'Faol' }, { value: '0', label: 'Bloklangan' }], users.active, ' aria-label="Holat bo‘yicha"') +
        '</div><div id="users-body">' + SHP.skeleton(5) + '</div><div id="users-pager"></div>';

      var search = SHP.$('input[name="q"]', view);
      var run = SHP.debounce(function () { users.q = search.value.trim(); users.page = 1; load(); }, 350);
      search.addEventListener('input', run);
      SHP.$('select[name="role_id"]', view).addEventListener('change', function (e) { users.role_id = e.target.value; users.page = 1; load(); });
      SHP.$('select[name="active"]', view).addEventListener('change', function (e) { users.active = e.target.value; users.page = 1; load(); });
      var newBtn = SHP.$('[data-new]', view);
      if (newBtn) newBtn.addEventListener('click', function () { openUserForm(null, roles, load); });

      function load() {
        var body = SHP.$('#users-body', view);
        body.innerHTML = SHP.skeleton(5);
        var qs = SHP.qs({ q: users.q, role_id: users.role_id, active: users.active, page: users.page, per_page: 20, sort: users.sort, dir: users.dir });
        return SHP.get('/users' + qs).then(function (res) {
          var rows = res.data;
          if (!rows.length) {
            body.innerHTML = SHP.state('🔎', 'Foydalanuvchi topilmadi', 'Qidiruv yoki filtrni o‘zgartiring.');
            SHP.$('#users-pager', view).innerHTML = '';
            return;
          }
          body.innerHTML = table(['Foydalanuvchi', 'Rol', 'Holat', 'Telegram', 'Oxirgi kirish', ''], rows.map(function (u) {
            var tg = u.telegram_id ? badge('Ulangan', 'ok') : '<span class="muted">—</span>';
            var actions = canManage
              ? '<button class="btn btn-sm" data-edit="' + u.id + '">Tahrirlash</button> ' +
                '<button class="btn btn-sm" data-reset="' + u.id + '" title="Bir martalik parol tiklash havolasi">Tiklash havolasi</button>'
              : '';
            return '<tr>' +
              td('Foydalanuvchi', '<div class="cell-main">' + h(u.full_name) + '</div><div class="cell-sub">@' + h(u.username) + (u.email ? ' · ' + h(u.email) : '') + '</div>', 'cell-title') +
              td('Rol', h(u.role.name)) +
              td('Holat', u.is_active ? badge('Faol', 'ok') : badge('Bloklangan', 'bad') + (u.must_change_password ? ' ' + badge('Parol', 'warn') : '')) +
              td('Telegram', tg) +
              td('Oxirgi kirish', '<span class="num">' + h(SHP.dt(u.last_login_at)) + '</span>') +
              td('', actions, 'actions') +
            '</tr>';
          }).join(''));
          body.querySelectorAll('[data-edit]').forEach(function (b) {
            b.addEventListener('click', function () {
              var user = rows.filter(function (x) { return String(x.id) === b.getAttribute('data-edit'); })[0];
              openUserForm(user, roles, load);
            });
          });
          body.querySelectorAll('[data-reset]').forEach(function (b) {
            b.addEventListener('click', function () { issueResetLink(b.getAttribute('data-reset')); });
          });
          var pager = SHP.$('#users-pager', view);
          pager.innerHTML = '';
          pager.appendChild(SHP.pager(res.meta, function (p) { users.page = p; load(); }));
        });
      }
      return load();
    });
  }

  function openUserForm(user, roles, onSaved) {
    var isEdit = !!user;
    var roleOptions = roles.map(function (r) { return { value: r.id, label: r.name }; });
    var html = '<form class="form" novalidate>' +
      '<div class="form-row" style="grid-template-columns:1fr">' +
        fieldRow('To‘liq ism', '<input type="text" name="full_name" required maxlength="150" value="' + h(user ? user.full_name : '') + '">') +
        fieldRow('Login', '<input type="text" name="username" required maxlength="40" autocomplete="off" value="' + h(user ? user.username : '') + '">', '3–40 belgi: harf, raqam, . _ -') +
      '</div>' +
      '<div class="form-row">' +
        fieldRow('Email', '<input type="email" name="email" maxlength="190" value="' + h(user && user.email ? user.email : '') + '">') +
        fieldRow('Telefon', '<input type="text" name="phone" maxlength="30" value="' + h(user && user.phone ? user.phone : '') + '">') +
      '</div>' +
      '<div class="form-row">' +
        fieldRow('Rol', selectHtml('role_id', roleOptions, user ? user.role.id : (roleOptions[0] ? roleOptions[0].value : ''), ' required')) +
        fieldRow('Telegram ID (raqam)', '<input type="number" name="telegram_id" min="1" inputmode="numeric" value="' + h(user && user.telegram_id ? user.telegram_id : '') + '">', 'Mini App kirishi uchun. Bo‘sh qolsa ulanmagan.') +
      '</div>' +
      fieldRow('Telegram username', '<input type="text" name="telegram_username" maxlength="64" placeholder="@username" value="' + h(user && user.telegram_username ? user.telegram_username : '') + '">') +
      (isEdit ? '' : fieldRow('Boshlang‘ich parol', '<input type="password" name="password" required maxlength="72" autocomplete="new-password">', 'Kamida 10 belgi, harf va raqam. Xodim birinchi kirishda almashtiradi.')) +
      '<div class="form-row">' +
        checkHtml('is_active', 'Faol (kirishga ruxsat)', user ? user.is_active : true) +
        checkHtml('must_change_password', 'Birinchi kirishda parolni almashtirish', user ? user.must_change_password : true) +
      '</div>' +
      '<div class="form-alert" role="alert" hidden></div>' +
    '</form>';

    var modal = SHP.modal({ title: isEdit ? 'Foydalanuvchini tahrirlash' : 'Yangi foydalanuvchi', content: html, width: 'min(640px, 96vw)' });
    var form = SHP.$('form', modal.el);
    var submit = document.createElement('button');
    submit.type = 'button'; submit.className = 'btn btn-primary'; submit.textContent = isEdit ? 'Saqlash' : 'Yaratish';
    var cancel = document.createElement('button');
    cancel.type = 'button'; cancel.className = 'btn'; cancel.textContent = 'Bekor qilish';
    cancel.addEventListener('click', function () { modal.close(); });
    var foot = SHP.$('.modal-foot', modal.el);
    foot.hidden = false; foot.append(cancel, submit);

    submit.addEventListener('click', function () {
      var v = formValues(form);
      var payload = {
        username: v.username.trim(),
        full_name: v.full_name.trim(),
        email: v.email.trim() || null,
        phone: v.phone.trim() || null,
        role_id: Number(v.role_id),
        telegram_id: v.telegram_id === '' ? null : Number(v.telegram_id),
        telegram_username: v.telegram_username.trim() || null,
        is_active: !!v.is_active,
        must_change_password: !!v.must_change_password,
      };
      if (!isEdit) payload.password = v.password;
      SHP.busy(submit, true, 'Saqlanmoqda…');
      SHP.showFieldErrors(form, {});
      var req = isEdit ? SHP.patch('/users/' + user.id, payload) : SHP.post('/users', payload);
      req.then(function () {
        SHP.toast(isEdit ? 'Saqlandi' : 'Foydalanuvchi yaratildi', 'ok');
        modal.close();
        onSaved();
      }).catch(function (e) {
        errBox(form, e);
      }).finally(function () { SHP.busy(submit, false); });
    });
  }

  function issueResetLink(id) {
    SHP.confirm('Parolni tiklash havolasi', 'Yangi bir martalik havola yaratiladi (60 daqiqa). Eski havolalar bekor bo‘ladi. Davom etasizmi?', 'Havola yaratish', false)
      .then(function (ok) {
        if (!ok) return;
        return SHP.post('/users/' + id + '/password-reset').then(function (res) {
          var input = document.createElement('input');
          input.type = 'text'; input.readOnly = true; input.value = res.data.link; input.setAttribute('aria-label', 'Tiklash havolasi');
          var row = document.createElement('div'); row.className = 'copy-row';
          var btn = document.createElement('button'); btn.className = 'btn btn-primary'; btn.type = 'button'; btn.textContent = 'Nusxalash';
          btn.addEventListener('click', function () { copyText(input.value); });
          row.append(input, btn);
          var p = document.createElement('p');
          p.className = 'small muted';
          p.textContent = 'Havolani foydalanuvchiga xavfsiz kanal orqali yuboring. Muddati: ' + SHP.dt(res.data.expires_at) + '. Havola faqat shu oynada ko‘rsatiladi.';
          SHP.modal({ title: 'Tiklash havolasi tayyor', content: row, footer: p, width: 'min(560px, 96vw)' });
        });
      }).catch(function (e) { SHP.toast(SHP.errorMessage(e), 'error'); });
  }

  /* ============================================================
   * ROLLAR VA RUXSATLAR
   * ============================================================ */
  function renderRoles(view, app) {
    return Promise.all([SHP.get('/roles'), SHP.get('/permissions')]).then(function (out) {
      var roles = out[0].data;
      var catalog = out[1].data;
      var canManage = app.can('roles.manage');
      view.innerHTML = pageHead('Rollar va ruxsatlar', 'Har bir rol uchun ruxsatlarni sozlang. O‘zingizda bo‘lmagan ruxsatni bera olmaysiz.',
        canManage ? '<button class="btn btn-primary" data-new-role>+ Yangi rol</button>' : '') +
        '<div class="role-cards">' + roles.map(function (r) {
          return '<button type="button" class="role-card" data-role="' + r.id + '">' +
            '<div class="card-head" style="margin:0"><strong>' + h(r.name) + '</strong>' + (r.is_system ? badge('Tizim', 'info') : '') + '</div>' +
            '<span class="role-meta">' + h(r.code) + '</span>' +
            '<span class="role-meta">' + h(r.description || '') + '</span>' +
            '<span class="role-meta">Ruxsatlar: <strong>' + h(r.permissions_count) + '</strong> · Foydalanuvchilar: <strong>' + h(r.users_count) + '</strong></span>' +
          '</button>';
        }).join('') + '</div><div id="role-detail"></div>';

      view.querySelectorAll('[data-role]').forEach(function (b) {
        b.addEventListener('click', function () { openRole(b.getAttribute('data-role')); });
      });
      var nr = SHP.$('[data-new-role]', view);
      if (nr) nr.addEventListener('click', function () { openNewRole(catalog); });

      function openRole(id) {
        var detail = SHP.$('#role-detail', view);
        detail.innerHTML = '<div class="card">' + SHP.skeleton(4) + '</div>';
        SHP.get('/roles/' + id).then(function (res) {
          drawRoleDetail(detail, res.data, catalog, canManage, function () { app.refresh(); });
          detail.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }).catch(function (e) { detail.innerHTML = SHP.state('⚠️', 'Yuklab bo‘lmadi', SHP.errorMessage(e), true); });
      }
    });
  }

  function drawRoleDetail(container, role, catalog, canManage, onChanged) {
    var locked = !canManage || role.code === 'super_admin';
    var selected = {};
    role.permissions.forEach(function (p) { selected[p] = true; });

    var groups = catalog.map(function (g) {
      return '<fieldset class="perm-group"><legend><strong>' + h(g.module) + '</strong></legend><div class="perm-grid">' +
        g.items.map(function (it) {
          return checkHtml('perm', it.description + ' · ' + it.code, !!selected[it.code] || role.code === 'super_admin', locked).replace('name="perm"', 'name="perm" value="' + h(it.code) + '"');
        }).join('') + '</div></fieldset>';
    }).join('');

    container.innerHTML = '<section class="card">' +
      '<div class="card-head"><div><h2 style="margin:0">' + h(role.name) + '</h2><span class="small muted">' + h(role.code) + ' · Foydalanuvchilar: ' + h(role.users_count) + '</span></div>' +
        '<div class="form-actions">' +
          (role.code === 'super_admin' ? badge('Tahrirlab bo‘lmaydi', 'warn') : '') +
          (!locked && !role.is_system && role.users_count === 0 ? '<button class="btn btn-danger btn-sm" data-delete>Rolni o‘chirish</button>' : '') +
        '</div></div>' +
      '<form class="form" novalidate>' +
        '<div class="form-row">' +
          fieldRow('Nomi', '<input type="text" name="name" maxlength="100" value="' + h(role.name) + '"' + (locked ? ' disabled' : '') + '>') +
          fieldRow('Tavsif', '<input type="text" name="description" maxlength="255" value="' + h(role.description || '') + '"' + (locked ? ' disabled' : '') + '>') +
        '</div>' +
        '<h3 style="margin-top:8px">Ruxsatlar</h3>' + groups +
        '<div class="form-alert" role="alert" hidden></div>' +
        (locked ? '' : '<div class="form-actions"><button class="btn btn-primary" type="submit">Ruxsatlar va nomni saqlash</button></div>') +
      '</form></section>';

    var form = SHP.$('form', container);
    if (!locked) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var v = formValues(form);
        var codes = SHP.$$('input[name="perm"]:checked', form).map(function (el) { return el.value; });
        var submit = SHP.$('button[type="submit"]', form);
        SHP.busy(submit, true, 'Saqlanmoqda…');
        SHP.showFieldErrors(form, {});
        SHP.patch('/roles/' + role.id, { name: v.name.trim(), description: v.description.trim() || null })
          .then(function () { return SHP.put('/roles/' + role.id + '/permissions', { permissions: codes }); })
          .then(function () { SHP.toast('Rol saqlandi', 'ok'); onChanged(); })
          .catch(function (err) { errBox(form, err); })
          .finally(function () { SHP.busy(submit, false); });
      });
    }
    var del = SHP.$('[data-delete]', container);
    if (del) {
      del.addEventListener('click', function () {
        SHP.confirm('Rolni o‘chirish', 'Rol “' + role.name + '” butunlay o‘chiriladi. Davom etasizmi?', 'O‘chirish', true).then(function (ok) {
          if (!ok) return;
          SHP.del('/roles/' + role.id).then(function () { SHP.toast('Rol o‘chirildi', 'ok'); onChanged(); })
            .catch(function (e) { SHP.toast(SHP.errorMessage(e), 'error'); });
        });
      });
    }
  }

  function openNewRole(catalog) {
    var groups = catalog.map(function (g) {
      return '<fieldset class="perm-group"><legend><strong>' + h(g.module) + '</strong></legend><div class="perm-grid">' +
        g.items.map(function (it) {
          return checkHtml('perm', it.description + ' · ' + it.code, false, false).replace('name="perm"', 'name="perm" value="' + h(it.code) + '"');
        }).join('') + '</div></fieldset>';
    }).join('');
    var html = '<form class="form" novalidate>' +
      '<div class="form-row">' +
        fieldRow('Rol kodi', '<input type="text" name="code" required maxlength="40" placeholder="masalan: waiter">', 'Kichik lotin harf, raqam va pastki chiziq.') +
        fieldRow('Nomi', '<input type="text" name="name" required maxlength="100">') +
      '</div>' +
      fieldRow('Tavsif', '<input type="text" name="description" maxlength="255">') +
      '<h3 style="margin-top:8px">Ruxsatlar</h3>' + groups +
      '<div class="form-alert" role="alert" hidden></div></form>';
    var modal = SHP.modal({ title: 'Yangi rol', content: html, width: 'min(720px, 96vw)' });
    var form = SHP.$('form', modal.el);
    var submit = document.createElement('button');
    submit.type = 'button'; submit.className = 'btn btn-primary'; submit.textContent = 'Yaratish';
    var foot = SHP.$('.modal-foot', modal.el);
    foot.hidden = false; foot.appendChild(submit);
    submit.addEventListener('click', function () {
      var v = formValues(form);
      var codes = SHP.$$('input[name="perm"]:checked', form).map(function (el) { return el.value; });
      SHP.busy(submit, true, 'Yaratilmoqda…');
      SHP.post('/roles', { code: v.code.trim(), name: v.name.trim(), description: v.description.trim() || null, permissions: codes })
        .then(function () { SHP.toast('Rol yaratildi', 'ok'); modal.close(); SHP.app.refresh(); })
        .catch(function (e) { errBox(form, e); })
        .finally(function () { SHP.busy(submit, false); });
    });
  }

  /* ============================================================
   * AUDIT VA KIRISH TARIXI
   * ============================================================ */
  var audit = { tab: 'audit', from: '', to: '', action: '', event: '', page: 1 };

  function renderAudit(view) {
    view.innerHTML = pageHead('Audit va kirishlar', 'Kim, qachon, nimani o‘zgartirgan va kim tizimga kirgan.') +
      '<div class="tabs" role="tablist">' +
        '<button class="tab' + (audit.tab === 'audit' ? ' is-active' : '') + '" role="tab" data-tab="audit">Audit jurnali</button>' +
        '<button class="tab' + (audit.tab === 'logins' ? ' is-active' : '') + '" role="tab" data-tab="logins">Kirish tarixi</button>' +
      '</div>' +
      '<div class="toolbar">' +
        '<input type="date" name="from" aria-label="Boshlanish" value="' + h(audit.from) + '">' +
        '<input type="date" name="to" aria-label="Tugash" value="' + h(audit.to) + '">' +
        (audit.tab === 'audit'
          ? selectHtml('filter', [{ value: '', label: 'Barcha amallar' }, { value: 'user.', label: 'Foydalanuvchi' }, { value: 'role.', label: 'Rol va ruxsat' }, { value: 'settings.', label: 'Sozlamalar' }], audit.action, ' aria-label="Amal turi"')
          : selectHtml('filter', [
              { value: '', label: 'Barcha hodisalar' }, { value: 'login_success', label: 'Kirish' }, { value: 'login_failed', label: 'Xato kirish' },
              { value: 'telegram_login', label: 'Telegram kirish' }, { value: 'telegram_denied', label: 'Telegram rad' },
              { value: 'logout', label: 'Chiqish' }, { value: 'session_expired', label: 'Sessiya tugagan' }, { value: 'password_reset', label: 'Parol tiklash' },
            ], audit.event, ' aria-label="Hodisa turi"')) +
      '</div><div id="audit-body">' + SHP.skeleton(6) + '</div><div id="audit-pager"></div>';

      view.querySelectorAll('[data-tab]').forEach(function (b) {
        b.addEventListener('click', function () { audit.tab = b.getAttribute('data-tab'); audit.page = 1; audit.action = ''; audit.event = ''; renderAudit(view); });
      });
      SHP.$('input[name="from"]', view).addEventListener('change', function (e) { audit.from = e.target.value; audit.page = 1; load(); });
      SHP.$('input[name="to"]', view).addEventListener('change', function (e) { audit.to = e.target.value; audit.page = 1; load(); });
      SHP.$('select[name="filter"]', view).addEventListener('change', function (e) {
        if (audit.tab === 'audit') audit.action = e.target.value; else audit.event = e.target.value;
        audit.page = 1; load();
      });
      load();

      function load() {
        var body = SHP.$('#audit-body', view);
        body.innerHTML = SHP.skeleton(6);
        var isAudit = audit.tab === 'audit';
        var qs = SHP.qs({ from: audit.from, to: audit.to, action: isAudit ? audit.action : '', event: isAudit ? '' : audit.event, page: audit.page, per_page: 30 });
        SHP.get((isAudit ? '/audit-logs' : '/login-logs') + qs).then(function (res) {
          var rows = res.data;
          if (!rows.length) { body.innerHTML = SHP.state('🗂', 'Yozuv topilmadi', 'Filtrni o‘zgartirib ko‘ring.'); SHP.$('#audit-pager', view).innerHTML = ''; return; }
          if (isAudit) {
            body.innerHTML = table(['Vaqt', 'Kim', 'Amal', 'Obyekt', 'IP', ''], rows.map(function (r, i) {
              return '<tr>' +
                td('Vaqt', '<span class="num">' + h(SHP.dt(r.created_at)) + '</span>') +
                td('Kim', h(r.full_name || r.username || 'Tizim') + (r.channel ? '<div class="cell-sub">' + h(r.channel) + '</div>' : '')) +
                td('Amal', '<span class="cell-main">' + h(r.action) + '</span>') +
                td('Obyekt', h(r.entity_type) + (r.entity_id ? ' #' + h(r.entity_id) : '')) +
                td('IP', '<span class="num small">' + h(r.ip || '—') + '</span>') +
                td('', '<button class="btn btn-sm" data-detail="' + i + '">Batafsil</button>', 'actions') +
              '</tr>';
            }).join(''));
            body.querySelectorAll('[data-detail]').forEach(function (b) {
              b.addEventListener('click', function () { showAuditDetail(rows[Number(b.getAttribute('data-detail'))]); });
            });
          } else {
            body.innerHTML = table(['Vaqt', 'Foydalanuvchi', 'Hodisa', 'Kanal', 'Izoh', 'IP'], rows.map(function (r) {
              var ok = ['login_success', 'telegram_login', 'logout', 'password_reset'].indexOf(r.event) !== -1;
              return '<tr>' +
                td('Vaqt', '<span class="num">' + h(SHP.dt(r.created_at)) + '</span>') +
                td('Foydalanuvchi', h(r.full_name || r.username_attempted || '—')) +
                td('Hodisa', badge(eventLabel(r.event), ok ? 'ok' : (r.event === 'session_expired' ? 'warn' : 'bad'))) +
                td('Kanal', h(r.channel)) +
                td('Izoh', '<span class="small">' + h(r.reason || '') + '</span>') +
                td('IP', '<span class="num small">' + h(r.ip || '—') + '</span>') +
              '</tr>';
            }).join(''));
          }
          var pager = SHP.$('#audit-pager', view);
          pager.innerHTML = '';
          pager.appendChild(SHP.pager(res.meta, function (p) { audit.page = p; load(); }));
        }).catch(function (e) { body.innerHTML = SHP.state('⚠️', 'Yuklab bo‘lmadi', SHP.errorMessage(e), true); });
      }
  }

  function eventLabel(ev) {
    return ({
      login_success: 'Kirish', login_failed: 'Xato kirish', telegram_login: 'Telegram kirish', telegram_denied: 'Telegram rad',
      logout: 'Chiqish', session_expired: 'Sessiya tugadi', password_reset: 'Parol tiklash',
    })[ev] || ev;
  }

  function showAuditDetail(row) {
    var wrap = document.createElement('div');
    wrap.innerHTML = '<dl class="kv">' +
      '<dt>Vaqt</dt><dd>' + h(SHP.dt(row.created_at)) + '</dd>' +
      '<dt>Amal</dt><dd>' + h(row.action) + '</dd>' +
      '<dt>Obyekt</dt><dd>' + h(row.entity_type) + ' ' + h(row.entity_id || '') + '</dd>' +
      '<dt>IP</dt><dd>' + h(row.ip || '—') + '</dd></dl>';
    [['Eski qiymat', row.old_values], ['Yangi qiymat', row.new_values]].forEach(function (pair) {
      if (!pair[1]) return;
      var label = document.createElement('p'); label.className = 'small muted'; label.style.marginTop = '12px'; label.textContent = pair[0];
      var pre = document.createElement('pre'); pre.className = 'json-view'; pre.textContent = JSON.stringify(pair[1], null, 2);
      wrap.append(label, pre);
    });
    SHP.modal({ title: 'Audit yozuvi', content: wrap, width: 'min(620px, 96vw)' });
  }

  /* ============================================================
   * SOZLAMALAR
   * ============================================================ */
  function renderSettings(view) {
    return SHP.get('/settings').then(function (res) {
      var s = res.data;
      var b = s.business;
      var t = s.telegram;
      view.innerHTML = pageHead('Sozlamalar', 'Biznes ma’lumotlari va Telegram integratsiyasi') +
        '<form class="card form" novalidate>' +
          '<h2>Biznes</h2>' +
          fieldRow('Nomi', '<input type="text" name="b_name" maxlength="150" value="' + h(b.name) + '">') +
          fieldRow('Manzil', '<input type="text" name="b_address" maxlength="255" value="' + h(b.address) + '">') +
          fieldRow('Telefon', '<input type="text" name="b_phone" maxlength="30" value="' + h(b.phone) + '">') +
          '<h2 style="margin-top:12px">Telegram</h2>' +
          '<p class="small muted">Bot tokeni xavfsizlik uchun bu yerda ko‘rsatilmaydi: ' +
            (t.bot_token_configured ? badge('sozlangan', 'ok') : badge('sozlanmagan', 'bad')) +
            ' — token server konfiguratsiyasida (config/config.php yoki SHP_BOT_TOKEN).</p>' +
          fieldRow('Bot username', '<input type="text" name="t_bot" maxlength="33" placeholder="@shashlik_pro_bot" value="' + h(t.bot_username || '') + '">', '5–32 belgi, lotin harf, raqam va _') +
          fieldRow('Mini App manzili', '<input type="url" name="t_mini" maxlength="255" placeholder="https://myxvest.ru/tg" value="' + h(t.mini_app_url || '') + '">', 'https:// bilan boshlansin') +
          fieldRow('Hisobot kanali', '<input type="text" name="t_chat" maxlength="64" placeholder="-100… yoki @kanal" value="' + h(t.report_chat_id || '') + '">', 'Kunlik hisobotlar shu kanalga yuboriladi (7-fazada)') +
          checkHtml('t_notify', 'Telegram bildirishnomalarini yoqish', t.notifications_enabled) +
          '<div class="form-alert" role="alert" hidden></div>' +
          '<div class="form-actions"><button class="btn btn-primary" type="submit">Saqlash</button></div>' +
        '</form>';

      var form = SHP.$('form', view);
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var v = formValues(form);
        var submit = SHP.$('button[type="submit"]', form);
        SHP.busy(submit, true, 'Saqlanmoqda…');
        SHP.showFieldErrors(form, {});
        SHP.put('/settings', {
          business: { name: v.b_name.trim() || null, address: v.b_address.trim() || null, phone: v.b_phone.trim() || null },
          telegram: {
            bot_username: v.t_bot.trim() || null,
            mini_app_url: v.t_mini.trim() || null,
            report_chat_id: v.t_chat.trim() || null,
            notifications_enabled: !!v.t_notify,
          },
        }).then(function () { SHP.toast('Sozlamalar saqlandi', 'ok'); })
          .catch(function (err) { errBox(form, err); })
          .finally(function () { SHP.busy(submit, false); });
      });
    });
  }

  /* ============================================================
   * PROFIL
   * ============================================================ */
  function renderProfile(view, app) {
    var u = app.user();
    var banner = u.must_change_password
      ? '<div class="form-alert card" style="background:var(--amber-soft);color:var(--amber)">Davom etishdan oldin parolni almashtiring.</div>' : '';
    view.innerHTML = pageHead('Profil', u.full_name) + banner +
      '<section class="card"><dl class="kv">' +
        '<dt>Login</dt><dd>' + h(u.username) + '</dd>' +
        '<dt>Rol</dt><dd>' + h(u.role_name) + '</dd>' +
        '<dt>Email</dt><dd>' + h(u.email || '—') + '</dd>' +
        '<dt>Telegram</dt><dd>' + (u.telegram_id ? 'ulangan' + (u.telegram_username ? ' (@' + h(u.telegram_username) + ')' : '') : 'ulanmagan') + '</dd>' +
        '<dt>Oxirgi kirish</dt><dd>' + h(SHP.dt(u.last_login_at)) + '</dd>' +
      '</dl></section>' +
      '<section class="card"><h2>Parolni o‘zgartirish</h2>' +
        '<form class="form" novalidate>' +
          fieldRow('Joriy parol', '<input type="password" name="current_password" required autocomplete="current-password" maxlength="1024">') +
          fieldRow('Yangi parol', '<input type="password" name="new_password" required autocomplete="new-password" minlength="10" maxlength="72">', 'Kamida 10 belgi, harf va raqam. Boshqa qurilmalardagi sessiyalar tugaydi.') +
          '<div class="form-alert" role="alert" hidden></div>' +
          '<div class="form-actions"><button class="btn btn-primary" type="submit">Parolni yangilash</button></div>' +
        '</form></section>' +
      '<section class="card"><h2>Hisob</h2><button class="btn btn-danger" type="button" data-logout>Tizimdan chiqish</button></section>';

      var form = SHP.$('form', view);
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var v = formValues(form);
        var submit = SHP.$('button[type="submit"]', form);
        SHP.busy(submit, true, 'Saqlanmoqda…');
        SHP.showFieldErrors(form, {});
        SHP.post('/me/password', { current_password: v.current_password, new_password: v.new_password })
          .then(function () {
            SHP.toast('Parol yangilandi', 'ok');
            form.reset();
            u.must_change_password = false;
            app.go('dashboard');
          })
          .catch(function (err) { errBox(form, err); })
          .finally(function () { SHP.busy(submit, false); });
      });
      SHP.$('[data-logout]', view).addEventListener('click', function () { app.logout(); });
  }

  window.SHP_PAGES = {
    dashboard: renderDashboard,
    users: renderUsers,
    roles: renderRoles,
    audit: renderAudit,
    settings: renderSettings,
    profile: renderProfile,
  };
})();
