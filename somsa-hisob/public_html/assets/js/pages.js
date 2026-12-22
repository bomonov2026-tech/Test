/* SOMSA HISOB — sahifalar. Barcha ma'lumotlar /api dan (haqiqiy MySQL). */
(function () {
  'use strict';

  var S = window.Somsa;
  var esc = S.esc;
  var fmt = S.fmt;
  var money = S.money;
  var PAGES = {};

  var CATEGORY = { juft: 'Juft somsa', katta: 'Katta somsa' };
  var FILLING = { mol: 'Mol go’shti', qoy: 'Qo’y go’shti', ot: 'Ot go’shti', tovuq: 'Tovuq go’shti', kokat: 'Ko’kat', qovoq: 'Qovoq' };
  var EXPENSE = { salary: 'Ish haqi', gas: 'Gaz', electricity: 'Elektr', transport: 'Transport', other: 'Boshqa xarajat' };
  var MOVE = { opening: 'Boshlang‘ich qoldiq', purchase: 'Kirim', production: 'Ishlab chiqarish sarfi', production_void: 'Bekor qilingan partiya', adjustment: 'Inventarizatsiya' };

  /* ---------- Umumiy yordamchilar ---------- */
  function head(title, sub, actions) {
    return '<div class="page-head"><div><h1>' + esc(title) + '</h1>' +
      (sub ? '<p class="muted small">' + esc(sub) + '</p>' : '') + '</div>' +
      (actions || '') + '</div>';
  }
  function fmtDate(ymd) {
    var p = String(ymd || '').slice(0, 10).split('-');
    return p.length === 3 ? p[2] + '.' + p[1] + '.' + p[0] : String(ymd || '');
  }
  function fmtTime(ts) {
    var m = /^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})/.exec(String(ts || ''));
    return m ? m[3] + '.' + m[2] + '.' + m[1] + ' ' + m[4] + ':' + m[5] : String(ts || '');
  }
  function empty(text) {
    return '<div class="empty"><div class="ico-big">' + S.icon('empty') + '</div>' + esc(text) + '</div>';
  }
  function banner(text, kind) {
    return '<div class="banner ' + (kind || '') + '">' + esc(text) + '</div>';
  }
  function chip(text, kind) {
    return '<span class="chip ' + (kind || '') + '">' + esc(text) + '</span>';
  }
  function kpi(label, valueHtml, sub, accent) {
    return '<div class="kpi' + (accent ? ' accent' : '') + '"><div class="label">' + esc(label) + '</div>' +
      '<div class="value">' + valueHtml + '</div>' +
      (sub ? '<div class="small muted" style="margin-top:4px">' + esc(sub) + '</div>' : '') + '</div>';
  }
  function row(title, sub, end, actions) {
    return '<div class="row"><div class="row-main"><div class="row-title">' + title + '</div>' +
      (sub ? '<div class="row-sub">' + sub + '</div>' : '') + '</div>' +
      '<div class="row-end">' + (end || '') + (actions ? '<div class="row-actions" style="justify-content:flex-end;margin-top:4px">' + actions + '</div>' : '') + '</div></div>';
  }
  function field(label, inner, hint) {
    return '<div class="field"><label>' + esc(label) + '</label>' + inner +
      (hint ? '<span class="small muted">' + esc(hint) + '</span>' : '') + '</div>';
  }
  function setBusy(btn, on) {
    if (!btn) return;
    if (!btn.dataset.label) btn.dataset.label = btn.textContent;
    btn.disabled = !!on;
    btn.textContent = on ? 'Kuting…' : btn.dataset.label;
  }
  function errText(e) {
    return S.errorMessage(e);
  }
  function monthStart() {
    var d = new Date();
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-01';
  }
  function $(root, sel) { return root.querySelector(sel); }
  function $$(root, sel) { return Array.prototype.slice.call(root.querySelectorAll(sel)); }

  /* ===================== BOSH SAHIFA ===================== */
  PAGES.dashboard = function (root) {
    return S.api('GET', '/dashboard').then(function (d) {
      var low = d.low_stock || [];
      root.innerHTML =
        head('Bosh sahifa', 'Bugun · ' + fmtDate(d.date)) +
        '<div class="kpis">' +
          kpi('Bugungi ishlab chiqarish', fmt(d.produced_today) + ' <small>dona</small>') +
          kpi('Bugungi sotuv', fmt(d.sold_today) + ' <small>dona</small>') +
          kpi('Qolgan mahsulot', fmt(d.remaining) + ' <small>dona</small>', money(d.remaining_value) + ' tannarxda') +
          kpi('Bugungi tushum', money(d.revenue_today)) +
          kpi('Bugungi xarajat', money(d.expenses_today)) +
          kpi('Bugungi sof foyda', money(d.net_profit_today), 'Tushum − tannarx − xarajat', true) +
        '</div>' +
        '<section class="card"><div class="card-head"><h2>Ombor ogohlantirishlari</h2>' +
          chip(low.length + ' ta', low.length ? 'amber' : 'green') + '</div>' +
          (low.length
            ? '<div class="list">' + low.map(function (i) {
                return row(esc(i.name), 'Minimal qoldiq: ' + fmt(i.min_qty, 2) + ' ' + esc(i.unit),
                  '<span class="bad num">' + fmt(i.stock_qty, 2) + ' ' + esc(i.unit) + '</span>');
              }).join('') + '</div>'
            : '<p class="muted small">Barcha masalliqlar minimal qoldiqdan yuqori.</p>') +
        '</section>' +
        '<section class="card card-soft"><h3>Tezkor amallar</h3><div class="btn-row" style="margin-top:10px">' +
          '<a class="btn secondary" href="#/production">Ishlab chiqarish</a>' +
          '<a class="btn secondary" href="#/sales">Sotuv</a>' +
          '<a class="btn secondary" href="#/reports">Hisobot</a>' +
        '</div></section>';
    });
  };

  /* ===================== OMBOR ===================== */
  PAGES.ingredients = function (root) {
    return S.api('GET', '/ingredients').then(function (res) {
      var items = res.items || [];
      var total = items.reduce(function (s, i) { return s + i.stock_value; }, 0);
      var lowCount = items.filter(function (i) { return i.is_low; }).length;
      root.innerHTML =
        head('Masalliqlar ombori', items.length + ' ta masalliq',
          '<button class="btn sm admin-only" type="button" data-act="new">' + S.icon('plus') + ' Yangi</button>') +
        '<div class="kpis">' +
          kpi('Umumiy qiymat', money(total)) +
          kpi('Kam qolgan', lowCount + ' <small>ta</small>', 'Minimal qoldiqdan past', lowCount > 0) +
        '</div>' +
        '<section class="card">' +
          (items.length
            ? '<div class="list">' + items.map(function (i) {
                var actions =
                  '<button class="btn sm secondary admin-only" type="button" data-act="purchase" data-id="' + i.id + '">Kirim</button>' +
                  '<button class="btn sm ghost" type="button" data-act="history" data-id="' + i.id + '">Tarix</button>';
                return row(
                  esc(i.name) + (i.is_low ? ' ' + chip('kam', 'red') : ''),
                  'Qoldiq: <b class="num">' + fmt(i.stock_qty, 3) + '</b> ' + esc(i.unit) +
                    ' · min ' + fmt(i.min_qty, 2) + ' · narx ' + fmt(i.avg_price, 2),
                  '<b class="num">' + money(i.stock_value) + '</b>',
                  actions);
              }).join('') + '</div>'
            : empty('Masalliqlar hali qo‘shilmagan.')) +
        '</section>' +
        '<section class="card admin-only"><h3>Inventarizatsiya</h3><p class="small muted" style="margin:4px 0 10px">Haqiqiy qoldiqni kiriting — farq avtomatik yoziladi.</p>' +
          '<button class="btn secondary" type="button" data-act="adjust">Qoldiqni tekshirish</button></section>';

      root.onclick = function (ev) {
        var b = ev.target.closest('[data-act]');
        if (!b) return;
        var id = Number(b.getAttribute('data-id'));
        var item = items.find(function (x) { return x.id === id; });
        var act = b.getAttribute('data-act');
        if (act === 'new') return openNewIngredient();
        if (act === 'purchase') return openPurchase(item);
        if (act === 'history') return openHistory(item);
        if (act === 'adjust') return openAdjust(items);
      };
    });
  };

  function openNewIngredient() {
    var body = S.openSheet('Yangi masalliq',
      field('Nomi', '<input id="ing_name" maxlength="120" placeholder="Masalan: Sarimsoq">') +
      '<div class="grid-2">' +
        field('O‘lchov', '<select id="ing_unit"><option value="kg">kg</option><option value="dona">dona</option></select>') +
        field('Minimal qoldiq', '<input id="ing_min" type="number" step="any" min="0" value="0" inputmode="decimal">') +
      '</div>' +
      '<div class="grid-2">' +
        field('Boshlang‘ich qoldiq', '<input id="ing_open" type="number" step="any" min="0" value="0" inputmode="decimal">') +
        field('Boshlang‘ich narx', '<input id="ing_price" type="number" step="any" min="0" value="0" inputmode="decimal">') +
      '</div>' +
      '<div class="sheet-actions"><button class="btn" id="ing_save" type="button">Saqlash</button></div>');
    $(body.parentNode, '#ing_save').addEventListener('click', function (ev) {
      var btn = ev.currentTarget;
      var payload = {
        name: $(body, '#ing_name').value,
        unit: $(body, '#ing_unit').value,
        min_qty: S.num($(body, '#ing_min').value),
        opening_qty: S.num($(body, '#ing_open').value),
        opening_price: S.num($(body, '#ing_price').value)
      };
      setBusy(btn, true);
      S.api('POST', '/ingredients', payload).then(function () {
        S.toast('Masalliq qo‘shildi', 'ok');
        S.go();
      }).catch(function (e) { S.toast(errText(e), 'error'); setBusy(btn, false); });
    });
  }

  function openPurchase(item) {
    var body = S.openSheet('Kirim: ' + item.name,
      '<p class="small muted" style="margin:-4px 0 12px">Hozirgi qoldiq: <b>' + fmt(item.stock_qty, 3) + ' ' + esc(item.unit) + '</b> · o‘rtacha narx ' + fmt(item.avg_price, 2) + '</p>' +
      '<div class="grid-2">' +
        field('Miqdor (' + esc(item.unit) + ')', '<input id="p_qty" type="number" step="any" min="0" inputmode="decimal">') +
        field('Birlik narxi', '<input id="p_price" type="number" step="any" min="0" inputmode="decimal">') +
      '</div>' +
      '<div class="grid-2">' +
        field('Sana', '<input id="p_date" type="date" value="' + S.today() + '">') +
        field('Izoh', '<input id="p_note" maxlength="255" placeholder="Ixtiyoriy">') +
      '</div>' +
      '<div class="sheet-actions"><button class="btn green" id="p_save" type="button">Kirimni saqlash</button></div>');
    var btn = $(body.parentNode, '#p_save');
    btn.addEventListener('click', function () {
      var qty = S.num($(body, '#p_qty').value);
      var price = S.num($(body, '#p_price').value);
      if (qty <= 0) return S.toast('Miqdorni kiriting', 'error');
      setBusy(btn, true);
      S.api('POST', '/ingredients/' + item.id + '/purchase', {
        qty: qty, unit_price: price, purchase_date: $(body, '#p_date').value, note: $(body, '#p_note').value
      }).then(function () {
        S.toast('Kirim saqlandi. Yangi o‘rtacha narx hisoblandi.', 'ok');
        S.go();
      }).catch(function (e) { S.toast(errText(e), 'error'); setBusy(btn, false); });
    });
  }

  function openHistory(item) {
    var body = S.openSheet('Tarix: ' + item.name, '<div class="empty">Yuklanmoqda…</div>');
    S.api('GET', '/ingredients/' + item.id + '/movements?limit=80').then(function (res) {
      $(body.parentNode, '.sheet-body').innerHTML = (res.items.length
        ? '<div class="list">' + res.items.map(function (m) {
            var sign = m.qty > 0 ? '+' : '';
            return row(esc(MOVE[m.movement_type] || m.movement_type),
              esc(fmtDate(m.movement_date)) + ' · ' + esc(m.note || '') + ' · qoldiq ' + fmt(m.balance_after, 3),
              '<b class="num ' + (m.qty >= 0 ? 'good' : 'bad') + '">' + sign + fmt(m.qty, 3) + '</b>');
          }).join('') + '</div>'
        : empty('Harakatlar yo‘q.'));
    }).catch(function (e) { body.innerHTML = banner(errText(e), 'error'); });
  }

  function openAdjust(items) {
    var opts = items.map(function (i) { return '<option value="' + i.id + '">' + esc(i.name) + ' (' + fmt(i.stock_qty, 3) + ' ' + esc(i.unit) + ')</option>'; }).join('');
    var body = S.openSheet('Inventarizatsiya',
      field('Masalliq', '<select id="a_item">' + opts + '</select>') +
      field('Haqiqiy qoldiq', '<input id="a_actual" type="number" step="any" min="0" inputmode="decimal">') +
      field('Izoh', '<input id="a_reason" maxlength="255" placeholder="Masalan: oylik sanoq">') +
      '<div class="sheet-actions"><button class="btn" id="a_save" type="button">Saqlash</button></div>');
    var btn = $(body.parentNode, '#a_save');
    btn.addEventListener('click', function () {
      setBusy(btn, true);
      S.api('POST', '/inventory/adjust', {
        item_type: 'ingredient', item_id: Number($(body, '#a_item').value),
        actual_qty: S.num($(body, '#a_actual').value), reason: $(body, '#a_reason').value
      }).then(function (r) {
        S.toast(r.diff === 0 ? 'Farq yo‘q' : 'Farq yozildi: ' + fmt(r.diff, 3), 'ok');
        S.go();
      }).catch(function (e) { S.toast(errText(e), 'error'); setBusy(btn, false); });
    });
  }

  /* ===================== RETSEPTLAR ===================== */
  PAGES.recipes = function (root, arg) {
    if (arg) return recipeDetail(root, Number(arg));
    return S.api('GET', '/products').then(function (res) {
      var items = res.items || [];
      var groups = ['juft', 'katta'].map(function (cat) {
        var list = items.filter(function (p) { return p.category === cat; });
        return '<section class="card"><div class="card-head"><h2>' + esc(CATEGORY[cat]) + '</h2>' + chip(list.length + ' ta', 'gray') + '</div>' +
          '<div class="list">' + list.map(function (p) {
            var r = p.recipe;
            return '<a class="row" href="#/recipes/' + p.id + '" style="color:inherit;text-decoration:none">' +
              '<div class="row-main"><div class="row-title">' + esc(p.name) + '</div>' +
              '<div class="row-sub">' + (r ? 'Retsept v' + r.version + ' · yo‘qotish ' + fmt(r.loss_percent, 1) + '%' : '') + '</div></div>' +
              '<div class="row-end">' + (r
                ? '<div class="small muted">tannarx</div><b class="num">' + money(r.cost_per_piece) + '</b><div class="small">sotuv ' + money(r.sale_price) + '</div>'
                : chip('Retsept yo‘q', 'amber')) + '</div></a>';
          }).join('') + '</div></section>';
      }).join('');
      root.innerHTML = head('Retseptlar', '1 dona uchun masalliq va tannarx') + groups;
    });
  };

  function recipeDetail(root, productId) {
    return Promise.all([S.api('GET', '/products/' + productId), S.api('GET', '/ingredients')]).then(function (res) {
      var p = res[0];
      var ingredients = res[1].items.filter(function (i) { return i.is_active; });
      var r = p.recipe;
      var admin = S.isAdmin();

      var itemsHtml = r ? '<div class="table-wrap"><table><thead><tr><th>Masalliq</th><th>1 donaga</th><th>Yo‘qotish bilan</th><th>Tannarx</th></tr></thead><tbody>' +
        r.items.map(function (it) {
          return '<tr><td>' + esc(it.name) + '</td><td>' + fmt(it.qty_per_piece, 4) + ' ' + esc(it.unit) + '</td><td>' + fmt(it.qty_with_loss, 4) + ' ' + esc(it.unit) +
            '</td><td>' + money(it.cost_per_piece) + '</td></tr>';
        }).join('') + '</tbody><tfoot><tr><td>Jami (1 dona)</td><td></td><td></td><td>' + money(r.cost_per_piece) + '</td></tr></tfoot></table></div>'
        : empty('Bu mahsulot uchun retsept hali yo‘q. Quyida yarating.');

      root.innerHTML =
        '<a class="small" href="#/recipes">← Retseptlar</a>' +
        head(p.name, r ? 'Retsept v' + r.version + ' · ' + r.name : 'Retsept yaratilmagan') +
        '<div class="kpis">' +
          kpi('Tannarx (1 dona)', r ? money(r.cost_per_piece) : '—', 'Joriy o‘rtacha narxlarda') +
          kpi('Sotuv narxi', r ? money(r.sale_price) : '—', r ? 'Yo‘qotish ' + fmt(r.loss_percent, 2) + '%' : '') +
        '</div>' +
        '<section class="card"><div class="card-head"><h2>Faol retsept</h2></div>' + itemsHtml + '</section>' +
        (admin ? '<section class="card" id="recipeForm"></section>' : '') +
        '<section class="card"><div class="card-head"><h2>Versiyalar tarixi</h2></div>' +
          (p.history && p.history.length
            ? '<div class="list">' + p.history.map(function (h) {
                return row('v' + h.version + ' · ' + esc(h.name), esc(fmtTime(h.created_at)) + ' · ' + esc(h.created_by_name || ''),
                  '<span class="small">' + money(h.sale_price) + '</span>');
              }).join('') + '</div>'
            : empty('Versiyalar yo‘q.')) +
        '</section>';

      if (admin) renderRecipeForm($(root, '#recipeForm'), p, ingredients);
    });
  }

  function renderRecipeForm(host, product, ingredients) {
    var cur = product.recipe;
    var state = {
      name: cur ? cur.name : product.name,
      loss: cur ? cur.loss_percent : 0,
      price: cur ? cur.sale_price : 0,
      items: cur ? cur.items.map(function (it) { return { ingredient_id: it.ingredient_id, qty: it.qty_per_piece }; }) : [{ ingredient_id: 0, qty: 0 }]
    };
    var priceOf = {};
    ingredients.forEach(function (i) { priceOf[i.id] = { price: i.avg_price, unit: i.unit, name: i.name }; });

    function draw() {
      var preview = previewRecipe();
      host.innerHTML =
        '<div class="card-head"><h2>' + (cur ? 'Yangi versiya yaratish' : 'Retsept yaratish') + '</h2></div>' +
        '<p class="small muted" style="margin:-4px 0 12px">Saqlangach yangi versiya bo‘ladi. Eski ishlab chiqarish hisoblari o‘zgarmaydi.</p>' +
        field('Retsept nomi', '<input id="rf_name" maxlength="160" value="' + esc(state.name) + '">') +
        '<div class="grid-2">' +
          field('Yo‘qotish, %', '<input id="rf_loss" type="number" step="0.01" min="0" max="99.99" inputmode="decimal" value="' + state.loss + '">') +
          field('Sotuv narxi (1 dona)', '<input id="rf_price" type="number" step="1" min="0" inputmode="numeric" value="' + state.price + '">') +
        '</div>' +
        '<h3 style="margin:6px 0 8px">Masalliqlar (1 dona uchun)</h3>' +
        state.items.map(function (it, idx) {
          var opts = '<option value="0">— tanlang —</option>' + ingredients.map(function (i) {
            return '<option value="' + i.id + '"' + (i.id === it.ingredient_id ? ' selected' : '') + '>' + esc(i.name) + ' (' + esc(i.unit) + ')</option>';
          }).join('');
          var unit = priceOf[it.ingredient_id] ? priceOf[it.ingredient_id].unit : '';
          return '<div class="grid-3" style="grid-template-columns:2fr 1fr auto;align-items:end;margin-bottom:8px">' +
            '<select data-ing="' + idx + '">' + opts + '</select>' +
            '<input data-qty="' + idx + '" type="number" step="0.0001" min="0" inputmode="decimal" value="' + (it.qty || '') + '" placeholder="miqdor' + (unit ? ', ' + esc(unit) : '') + '">' +
            '<button class="icon-btn" type="button" data-rm="' + idx + '" aria-label="O‘chirish">' + S.icon('x') + '</button></div>';
        }).join('') +
        '<button class="btn ghost" type="button" data-add="1" style="margin-bottom:12px">' + S.icon('plus') + ' Masalliq qo‘shish</button>' +
        '<div class="preview"><div class="prow"><span>Taxminiy tannarx (1 dona)</span><b>' + money(preview.cost) + '</b></div>' +
          '<div class="prow"><span>Sotuv narxi</span><b>' + money(state.price) + '</b></div>' +
          '<div class="prow"><span>Taxminiy foyda (1 dona)</span><b class="' + (state.price - preview.cost >= 0 ? 'good' : 'bad') + '">' + money(state.price - preview.cost) + '</b></div></div>' +
        '<button class="btn" type="button" id="rf_save">Retseptni saqlash</button>';
      bind();
    }

    function previewRecipe() {
      var loss = Number(state.loss) || 0;
      var cost = 0;
      state.items.forEach(function (it) {
        var p = priceOf[it.ingredient_id];
        if (p && it.qty > 0) cost += p.price * it.qty * (1 + loss / 100);
      });
      return { cost: Math.round(cost * 100) / 100 };
    }

    function bind() {
      $(host, '#rf_name').addEventListener('input', function (e) { state.name = e.target.value; });
      $(host, '#rf_loss').addEventListener('input', function (e) { state.loss = S.num(e.target.value); refreshPreview(); });
      $(host, '#rf_price').addEventListener('input', function (e) { state.price = S.num(e.target.value); refreshPreview(); });
      $$(host, '[data-ing]').forEach(function (el) {
        el.addEventListener('change', function (e) { state.items[Number(el.getAttribute('data-ing'))].ingredient_id = Number(e.target.value); draw(); });
      });
      $$(host, '[data-qty]').forEach(function (el) {
        el.addEventListener('input', function (e) { state.items[Number(el.getAttribute('data-qty'))].qty = S.num(e.target.value); refreshPreview(); });
      });
      $$(host, '[data-rm]').forEach(function (el) {
        el.addEventListener('click', function () {
          state.items.splice(Number(el.getAttribute('data-rm')), 1);
          if (!state.items.length) state.items.push({ ingredient_id: 0, qty: 0 });
          draw();
        });
      });
      $(host, '[data-add]').addEventListener('click', function () { state.items.push({ ingredient_id: 0, qty: 0 }); draw(); });
      $(host, '#rf_save').addEventListener('click', function (e) {
        var btn = e.currentTarget;
        var items = state.items.filter(function (it) { return it.ingredient_id > 0; }).map(function (it) {
          return { ingredient_id: it.ingredient_id, qty_per_piece: it.qty };
        });
        if (!items.length) return S.toast('Kamida bitta masalliq tanlang', 'error');
        setBusy(btn, true);
        S.api('POST', '/products/' + product.id + '/recipes', {
          name: state.name, loss_percent: state.loss, sale_price: state.price, items: items
        }).then(function () {
          S.toast('Yangi retsept versiyasi saqlandi', 'ok');
          S.go('recipes/' + product.id);
        }).catch(function (err) { S.toast(errText(err), 'error'); setBusy(btn, false); });
      });
    }

    function refreshPreview() {
      var prev = previewRecipe();
      var box = $(host, '.preview');
      if (!box) return;
      box.innerHTML = '<div class="prow"><span>Taxminiy tannarx (1 dona)</span><b>' + money(prev.cost) + '</b></div>' +
        '<div class="prow"><span>Sotuv narxi</span><b>' + money(state.price) + '</b></div>' +
        '<div class="prow"><span>Taxminiy foyda (1 dona)</span><b class="' + (state.price - prev.cost >= 0 ? 'good' : 'bad') + '">' + money(state.price - prev.cost) + '</b></div>';
    }

    draw();
  }

  /* ===================== ISHLAB CHIQARISH ===================== */
  var prodState = { category: 'juft', productId: null, recipe: null, key: null };

  PAGES.production = function (root) {
    var today = S.today();
    return Promise.all([
      S.api('GET', '/production?from=' + today + '&to=' + today),
      S.api('GET', '/products')
    ]).then(function (res) {
      var batches = res[0].items;
      var products = res[1].items;
      prodState.key = S.uuid();
      if (!prodState.productId) {
        var first = products.find(function (p) { return p.category === prodState.category; });
        prodState.productId = first ? first.id : null;
      }
      var admin = S.isAdmin();

      root.innerHTML =
        head('Ishlab chiqarish', 'Bugun · ' + fmtDate(today)) +
        (admin ? '<section class="card" id="prodForm"></section>' : banner('Siz kuzatuvchi rejimidasiz — faqat ko‘rish.', 'info')) +
        '<section class="card"><div class="card-head"><h2>Bugungi partiyalar</h2>' + chip(batches.length + ' ta', 'gray') + '</div>' +
          (batches.length
            ? '<div class="list">' + batches.map(function (b) {
                var voided = b.status === 'voided';
                return row(esc(b.product_name) + (voided ? ' ' + chip('bekor', 'red') : ''),
                  esc(fmtTime(b.created_at)) + ' · ' + fmt(b.produced_qty) + ' dona' + (b.defect_qty ? ' (brak ' + b.defect_qty + ')' : '') +
                    ' · tannarx ' + money(b.unit_cost) + '/dona' + (voided && b.void_reason ? ' · ' + esc(b.void_reason) : ''),
                  '<b class="num">' + money(b.ingredient_cost) + '</b>',
                  admin && !voided ? '<button class="btn sm danger" type="button" data-void="' + b.id + '">Bekor qilish</button>' : '');
              }).join('') + '</div>'
            : empty('Bugun ishlab chiqarish kiritilmagan.')) +
        '</section>';

      if (admin) {
        drawProductionForm($(root, '#prodForm'), products, function () { PAGES.production(root); });
      }

      root.onclick = function (ev) {
        var b = ev.target.closest('[data-void]');
        if (!b) return;
        var id = Number(b.getAttribute('data-void'));
        openVoid(id, function () { PAGES.production(root); });
      };
    });
  };

  function drawProductionForm(host, products, onSaved) {
    function draw() {
      var list = products.filter(function (p) { return p.category === prodState.category; });
      if (!list.find(function (p) { return p.id === prodState.productId; })) {
        prodState.productId = list.length ? list[0].id : null;
      }
      host.innerHTML =
        '<div class="card-head"><h2>Yangi partiya</h2></div>' +
        '<div class="seg" role="tablist">' +
          '<button type="button" data-cat="juft" class="' + (prodState.category === 'juft' ? 'active' : '') + '">Juft somsa</button>' +
          '<button type="button" data-cat="katta" class="' + (prodState.category === 'katta' ? 'active' : '') + '">Katta somsa</button>' +
        '</div>' +
        field('Mahsulot', '<select id="pf_product">' + (list.length
          ? list.map(function (p) {
              return '<option value="' + p.id + '"' + (p.id === prodState.productId ? ' selected' : '') + '>' + esc(p.name) +
                (p.recipe ? '' : ' (retsept yo‘q)') + '</option>';
            }).join('')
          : '<option value="">Mahsulot yo‘q</option>') + '</select>') +
        field('Ishlab chiqarildi (dona)', '<input id="pf_qty" type="number" min="1" step="1" inputmode="numeric" placeholder="Masalan: 100">') +
        '<div class="grid-2">' +
          field('Brak (dona)', '<input id="pf_defect" type="number" min="0" step="1" inputmode="numeric" value="0">') +
          field('Sana', '<input id="pf_date" type="date" value="' + S.today() + '">') +
        '</div>' +
        '<div id="pf_preview"></div>' +
        '<button class="btn" type="button" id="pf_save">Saqlash</button>';
      bind();
      loadRecipe();
    }

    function bind() {
      $$(host, '[data-cat]').forEach(function (b) {
        b.addEventListener('click', function () { prodState.category = b.getAttribute('data-cat'); prodState.productId = null; draw(); });
      });
      $(host, '#pf_product').addEventListener('change', function (e) { prodState.productId = Number(e.target.value); loadRecipe(); });
      $(host, '#pf_qty').addEventListener('input', updatePreview);
      $(host, '#pf_save').addEventListener('click', save);
    }

    function loadRecipe() {
      prodState.recipe = null;
      if (!prodState.productId) { updatePreview(); return; }
      S.api('GET', '/products/' + prodState.productId).then(function (p) {
        prodState.recipe = p.recipe;
        updatePreview();
      }).catch(function () { updatePreview(); });
    }

    function updatePreview() {
      var box = $(host, '#pf_preview');
      if (!box) return;
      var count = parseInt($(host, '#pf_qty').value, 10) || 0;
      var r = prodState.recipe;
      if (!r) {
        box.innerHTML = banner('Bu mahsulot uchun retsept yo‘q. Avval «Retsept» bo‘limida yarating.', '');
        return;
      }
      if (count <= 0) { box.innerHTML = ''; return; }
      var total = r.cost_per_piece * count;
      box.innerHTML = '<div class="preview"><div class="label-lite" style="margin-bottom:6px">Masalliq sarfi (taxminiy)</div>' +
        r.items.map(function (it) {
          return '<div class="prow"><span>' + esc(it.name) + '</span><b class="num">' + fmt(it.qty_with_loss * count, 3) + ' ' + esc(it.unit) + '</b></div>';
        }).join('') +
        '<div class="prow" style="border-top:1px solid #e3eaf6;margin-top:6px;padding-top:8px"><span>Jami tannarx</span><b>' + money(total) + '</b></div>' +
        '<div class="prow"><span>1 dona tannarxi</span><b>' + money(r.cost_per_piece) + '</b></div></div>';
    }

    function save(ev) {
      var btn = ev.currentTarget;
      var payload = {
        idempotency_key: prodState.key,
        product_id: prodState.productId,
        produced_qty: parseInt($(host, '#pf_qty').value, 10) || 0,
        defect_qty: parseInt($(host, '#pf_defect').value, 10) || 0,
        production_date: $(host, '#pf_date').value
      };
      if (!payload.product_id) return S.toast('Mahsulotni tanlang', 'error');
      if (payload.produced_qty < 1) return S.toast('Ishlab chiqarilgan sonni kiriting', 'error');
      setBusy(btn, true);
      S.api('POST', '/production', payload).then(function (res) {
        S.toast(res.duplicate ? 'Bu partiya allaqachon saqlangan' : 'Ishlab chiqarish saqlandi', 'ok');
        prodState.key = S.uuid();
        onSaved();
      }).catch(function (e) {
        S.toast(errText(e), 'error');
        setBusy(btn, false);
      });
    }

    draw();
  }

  function openVoid(batchId, onDone) {
    var body = S.openSheet('Partiyani bekor qilish',
      banner('Masalliq va tayyor mahsulot qoldig‘i to‘liq qaytariladi.', 'info') +
      field('Sabab', '<input id="v_reason" maxlength="255" placeholder="Masalan: noto‘g‘ri kiritilgan">') +
      '<div class="sheet-actions"><button class="btn danger" id="v_save" type="button">Bekor qilish</button></div>');
    var btn = $(body.parentNode, '#v_save');
    btn.addEventListener('click', function () {
      var reason = $(body, '#v_reason').value.trim();
      if (reason.length < 3) return S.toast('Sababni kamida 3 belgida yozing', 'error');
      setBusy(btn, true);
      S.api('POST', '/production/' + batchId + '/void', { reason: reason }).then(function () {
        S.toast('Partiya bekor qilindi, qoldiqlar qaytarildi', 'ok');
        onDone();
      }).catch(function (e) { S.toast(errText(e), 'error'); setBusy(btn, false); });
    });
  }

  /* ===================== SOTUV ===================== */
  PAGES.sales = function (root) {
    var today = S.today();
    return Promise.all([S.api('GET', '/products'), S.api('GET', '/sales?date=' + today)]).then(function (res) {
      var products = res[0].items;
      var sales = res[1].items;
      var admin = S.isAdmin();
      var key = S.uuid();

      var listHtml = sales.length
        ? '<div class="list">' + sales.map(function (s) {
            var cancelled = s.status === 'cancelled';
            return row(fmt(s.total_qty) + ' dona · ' + money(s.total_amount) + (cancelled ? ' ' + chip('bekor', 'red') : ''),
              esc(fmtTime(s.created_at)) + ' · tannarx ' + money(s.total_cost) + (s.created_by_name ? ' · ' + esc(s.created_by_name) : ''),
              '',
              admin && !cancelled ? '<button class="btn sm danger" type="button" data-cancel="' + s.id + '">Bekor qilish</button>' : '');
          }).join('') + '</div>'
        : empty('Bugun sotuv kiritilmagan.');

      var formHtml = admin
        ? '<section class="card"><div class="card-head"><h2>Sotuv</h2><span class="small muted" id="sl_total"></span></div>' +
          products.map(function (p) {
            var stock = p.stock_qty;
            var price = p.sale_price || 0;
            return '<div class="qty-line"><div><div class="title">' + esc(p.name) + '</div>' +
              '<div class="small muted">Qoldiq: <b class="num">' + fmt(stock) + '</b> dona' + (p.recipe ? '' : ' · retsept yo‘q') + '</div></div>' +
              '<div class="stepper" style="justify-self:end">' +
                '<button type="button" data-step="-1" data-pid="' + p.id + '"' + (stock === 0 ? ' disabled' : '') + '>−</button>' +
                '<input type="number" inputmode="numeric" min="0" max="' + stock + '" step="1" value="" data-qty="' + p.id + '" data-stock="' + stock + '" data-price-of="' + p.id + '" placeholder="0"' + (stock === 0 ? ' disabled' : '') + '>' +
                '<button type="button" data-step="1" data-pid="' + p.id + '"' + (stock === 0 ? ' disabled' : '') + '>+</button>' +
              '</div>' +
              '<input class="price-input" type="number" inputmode="numeric" min="0" step="1" value="' + price + '" data-price="' + p.id + '" aria-label="Narx" style="grid-column:1 / -1;margin-top:6px;width:100%">' +
            '</div>';
          }).join('') +
          '<div class="totals"><span>Jami tushum</span><span class="big num" id="sl_sum">0 ' + esc(S.currency()) + '</span></div>' +
          '<button class="btn" type="button" id="sl_save">Sotuvni saqlash</button></section>'
        : banner('Kuzatuvchi rejimi — sotuvni faqat hisobchi kiritadi.', 'info') +
          '<section class="card"><div class="card-head"><h2>Qoldiq</h2></div><div class="list">' +
          products.map(function (p) { return row(esc(p.name), '', '<b class="num">' + fmt(p.stock_qty) + ' dona</b>'); }).join('') +
          '</div></section>';

      root.innerHTML =
        head('Sotuv', 'Bugun · ' + fmtDate(today)) +
        formHtml +
        '<section class="card"><div class="card-head"><h2>Bugungi sotuvlar</h2>' + chip(sales.length + ' ta', 'gray') + '</div>' + listHtml + '</section>';

      if (!admin) return;

      function recalc() {
        var qty = 0, sum = 0;
        $$(root, '[data-qty]').forEach(function (inp) {
          var pid = inp.getAttribute('data-qty');
          var q = parseInt(inp.value, 10) || 0;
          var stock = parseInt(inp.getAttribute('data-stock'), 10) || 0;
          if (q > stock) { q = stock; inp.value = stock; S.toast('Qoldiqdan ko‘p sotib bo‘lmaydi', 'error'); }
          var priceEl = root.querySelector('[data-price="' + pid + '"]');
          var price = priceEl ? S.num(priceEl.value) : 0;
          qty += q;
          sum += q * price;
        });
        $(root, '#sl_sum').textContent = money(sum);
        $(root, '#sl_total').textContent = fmt(qty) + ' dona';
      }

      $$(root, '[data-step]').forEach(function (b) {
        b.addEventListener('click', function () {
          var pid = b.getAttribute('data-pid');
          var inp = root.querySelector('[data-qty="' + pid + '"]');
          var v = (parseInt(inp.value, 10) || 0) + Number(b.getAttribute('data-step'));
          inp.value = Math.max(0, Math.min(v, parseInt(inp.getAttribute('data-stock'), 10) || 0));
          recalc();
        });
      });
      $$(root, '[data-qty], [data-price]').forEach(function (inp) { inp.addEventListener('input', recalc); });

      $(root, '#sl_save').addEventListener('click', function (ev) {
        var btn = ev.currentTarget;
        var items = [];
        $$(root, '[data-qty]').forEach(function (inp) {
          var pid = Number(inp.getAttribute('data-qty'));
          var q = parseInt(inp.value, 10) || 0;
          if (q > 0) {
            items.push({ product_id: pid, qty: q, unit_price: S.num(root.querySelector('[data-price="' + pid + '"]').value) });
          }
        });
        if (!items.length) return S.toast('Kamida bitta mahsulot sonini kiriting', 'error');
        setBusy(btn, true);
        S.api('POST', '/sales', { idempotency_key: key, sale_date: today, items: items }).then(function (res) {
          S.toast(res.duplicate ? 'Bu sotuv allaqachon saqlangan' : 'Sotuv saqlandi', 'ok');
          S.go('sales');
        }).catch(function (e) { S.toast(errText(e), 'error'); setBusy(btn, false); });
      });

      root.onclick = function (ev) {
        var b = ev.target.closest('[data-cancel]');
        if (!b) return;
        var id = Number(b.getAttribute('data-cancel'));
        var body = S.openSheet('Sotuvni bekor qilish',
          banner('Mahsulot qoldig‘i va tannarx to‘liq qaytariladi.', 'info') +
          field('Sabab', '<input id="c_reason" maxlength="255" placeholder="Masalan: xato kiritilgan">') +
          '<div class="sheet-actions"><button class="btn danger" id="c_save" type="button">Bekor qilish</button></div>');
        var cb = $(body.parentNode, '#c_save');
        cb.addEventListener('click', function () {
          var reason = $(body, '#c_reason').value.trim();
          if (reason.length < 3) return S.toast('Sababni kamida 3 belgida yozing', 'error');
          setBusy(cb, true);
          S.api('POST', '/sales/' + id + '/cancel', { reason: reason }).then(function () {
            S.toast('Sotuv bekor qilindi', 'ok');
            S.go('sales');
          }).catch(function (e) { S.toast(errText(e), 'error'); setBusy(cb, false); });
        });
      };
    });
  };

  /* ===================== XARAJATLAR ===================== */
  PAGES.expenses = function (root) {
    var from = monthStart();
    var to = S.today();
    return S.api('GET', '/expenses?from=' + from + '&to=' + to).then(function (res) {
      var items = res.items || [];
      var admin = S.isAdmin();
      var byCat = {};
      var total = 0;
      items.forEach(function (e) { byCat[e.category] = (byCat[e.category] || 0) + e.amount; total += e.amount; });

      root.innerHTML =
        head('Xarajatlar', 'Joriy oy · ' + fmtDate(from) + ' — ' + fmtDate(to),
          '<button class="btn sm admin-only" type="button" data-act="new">' + S.icon('plus') + ' Qo‘shish</button>') +
        '<div class="kpis">' +
          kpi('Jami xarajat', money(total)) +
          kpi('Yozuvlar', items.length + ' <small>ta</small>') +
        '</div>' +
        '<section class="card"><div class="card-head"><h2>Kategoriya bo‘yicha</h2></div><div class="pl-grid">' +
          Object.keys(EXPENSE).map(function (k) {
            return '<div class="pl-item"><div class="label">' + esc(EXPENSE[k]) + '</div><div class="value">' + money(byCat[k] || 0) + '</div></div>';
          }).join('') + '</div></section>' +
        '<section class="card"><div class="card-head"><h2>Yozuvlar</h2></div>' +
          (items.length
            ? '<div class="list">' + items.map(function (e) {
                return row(esc(EXPENSE[e.category] || e.category), esc(fmtDate(e.expense_date)) + (e.note ? ' · ' + esc(e.note) : ''),
                  '<b class="num">' + money(e.amount) + '</b>',
                  admin ? '<button class="btn sm ghost" type="button" data-act="edit" data-id="' + e.id + '">' + S.icon('edit') + '</button>' +
                          '<button class="btn sm danger" type="button" data-act="del" data-id="' + e.id + '">' + S.icon('trash') + '</button>' : '');
              }).join('') + '</div>'
            : empty('Bu oyda xarajat yozilmagan.')) +
        '</section>';

      root.onclick = function (ev) {
        var b = ev.target.closest('[data-act]');
        if (!b) return;
        var act = b.getAttribute('data-act');
        var item = items.find(function (x) { return x.id === Number(b.getAttribute('data-id')); });
        if (act === 'new') return openExpense(null, function () { PAGES.expenses(root); });
        if (act === 'edit') return openExpense(item, function () { PAGES.expenses(root); });
        if (act === 'del') {
          S.confirm('Xarajatni o‘chirasizmi?').then(function (ok) {
            if (!ok) return;
            S.api('DELETE', '/expenses/' + item.id).then(function () {
              S.toast('O‘chirildi', 'ok');
              PAGES.expenses(root);
            }).catch(function (e) { S.toast(errText(e), 'error'); });
          });
        }
      };
    });
  };

  function openExpense(item, onDone) {
    var isNew = !item;
    var cats = Object.keys(EXPENSE).map(function (k) {
      return '<option value="' + k + '"' + (item && item.category === k ? ' selected' : '') + '>' + esc(EXPENSE[k]) + '</option>';
    }).join('');
    var body = S.openSheet(isNew ? 'Yangi xarajat' : 'Xarajatni tahrirlash',
      '<div class="grid-2">' +
        field('Sana', '<input id="e_date" type="date" value="' + (item ? item.expense_date : S.today()) + '">') +
        field('Kategoriya', '<select id="e_cat">' + cats + '</select>') +
      '</div>' +
      field('Summa (so‘m)', '<input id="e_amount" type="number" step="1" min="1" inputmode="numeric" value="' + (item ? item.amount : '') + '">') +
      field('Izoh', '<input id="e_note" maxlength="255" value="' + esc(item ? item.note || '' : '') + '">') +
      '<div class="sheet-actions"><button class="btn" id="e_save" type="button">Saqlash</button></div>');
    var btn = $(body.parentNode, '#e_save');
    btn.addEventListener('click', function () {
      var payload = {
        expense_date: $(body, '#e_date').value,
        category: $(body, '#e_cat').value,
        amount: S.num($(body, '#e_amount').value),
        note: $(body, '#e_note').value
      };
      setBusy(btn, true);
      var req = isNew ? S.api('POST', '/expenses', payload) : S.api('PATCH', '/expenses/' + item.id, payload);
      req.then(function () {
        S.toast('Xarajat saqlandi', 'ok');
        onDone();
      }).catch(function (e) { S.toast(errText(e), 'error'); setBusy(btn, false); });
    });
  }

  /* ===================== HISOBOT ===================== */
  var repState = { period: 'day', date: null };

  PAGES.reports = function (root) {
    if (!repState.date) repState.date = S.today();
    var admin = S.isAdmin();
    return S.api('GET', '/reports?period=' + repState.period + '&date=' + repState.date).then(function (r) {
      var t = r.totals;
      var periodLabel = r.period.from === r.period.to ? fmtDate(r.period.from) : fmtDate(r.period.from) + ' — ' + fmtDate(r.period.to);

      root.innerHTML =
        head('Hisobot', periodLabel) +
        '<div class="seg" role="tablist">' +
          ['day', 'week', 'month'].map(function (p) {
            var label = { day: 'Kunlik', week: 'Haftalik', month: 'Oylik' }[p];
            return '<button type="button" data-period="' + p + '" class="' + (repState.period === p ? 'active' : '') + '">' + label + '</button>';
          }).join('') +
        '</div>' +
        field('Sana', '<input id="rp_date" type="date" value="' + repState.date + '">') +
        '<div class="kpis">' +
          kpi('Ishlab chiqarildi', fmt(t.produced) + ' <small>dona</small>', 'Brak: ' + fmt(t.defect) + ' dona') +
          kpi('Sotildi', fmt(t.sold) + ' <small>dona</small>') +
          kpi('Tushum', money(t.revenue)) +
          kpi('Sof foyda', money(t.net_profit), 'Tushum − tannarx − xarajat', true) +
        '</div>' +
        '<section class="card"><div class="card-head"><h2>Moliya</h2></div><div class="pl-grid">' +
          '<div class="pl-item"><div class="label">Tannarx (sotilgan)</div><div class="value">' + money(t.cogs) + '</div></div>' +
          '<div class="pl-item"><div class="label">Yalpi foyda</div><div class="value">' + money(t.gross_profit) + '</div></div>' +
          '<div class="pl-item"><div class="label">Masalliq qiymati</div><div class="value">' + money(t.ingredient_cost) + '</div></div>' +
          '<div class="pl-item"><div class="label">Brak qiymati</div><div class="value">' + money(t.defect_value) + '</div></div>' +
          '<div class="pl-item"><div class="label">Xarajatlar</div><div class="value">' + money(t.expenses) + '</div></div>' +
          '<div class="pl-item"><div class="label">Qoldiq (hozir)</div><div class="value">' + fmt(t.remaining_now) + ' dona · ' + money(t.remaining_value_now) + '</div></div>' +
        '</div></section>' +
        '<section class="card"><div class="card-head"><h2>Mahsulotlar</h2></div>' +
          '<div class="table-wrap"><table><thead><tr><th>Mahsulot</th><th>Ishlab</th><th>Brak</th><th>Sotildi</th><th>Qoldiq</th><th>Tushum</th></tr></thead><tbody>' +
          r.products.map(function (p) {
            return '<tr><td>' + esc(p.name) + '</td><td>' + fmt(p.produced) + '</td><td>' + fmt(p.defect) + '</td><td>' + fmt(p.sold) +
              '</td><td>' + fmt(p.unsold_end) + '</td><td>' + fmt(p.revenue) + '</td></tr>';
          }).join('') +
          '</tbody><tfoot><tr><td>Jami</td><td>' + fmt(t.produced) + '</td><td>' + fmt(t.defect) + '</td><td>' + fmt(t.sold) +
          '</td><td>' + fmt(t.remaining_now) + '</td><td>' + fmt(t.revenue) + '</td></tr></tfoot></table></div></section>' +
        '<section class="card"><div class="card-head"><h2>Masalliq sarfi</h2></div>' +
          (r.ingredients.length
            ? '<div class="table-wrap"><table><thead><tr><th>Masalliq</th><th>Sarf</th><th>Qiymati</th></tr></thead><tbody>' +
              r.ingredients.map(function (i) {
                return '<tr><td>' + esc(i.name) + '</td><td>' + fmt(i.qty, 3) + ' ' + esc(i.unit) + '</td><td>' + money(i.amount) + '</td></tr>';
              }).join('') + '</tbody></table></div>'
            : empty('Bu davrda masalliq sarflanmagan.')) +
        '</section>' +
        (r.low_stock.length
          ? '<section class="card"><div class="card-head"><h2>Kam qolgan masalliqlar</h2></div><div class="list">' +
            r.low_stock.map(function (i) { return row(esc(i.name), 'Minimal: ' + fmt(i.min_qty, 2) + ' ' + esc(i.unit), '<b class="bad">' + fmt(i.stock_qty, 2) + ' ' + esc(i.unit) + '</b>'); }).join('') +
            '</div></section>'
          : '') +
        '<section class="card"><div class="card-head"><h2>Eksport</h2></div><div class="export-row">' +
          '<button class="btn secondary" type="button" data-export="xlsx">Excel</button>' +
          '<button class="btn secondary" type="button" data-export="csv">CSV</button>' +
          '<button class="btn secondary" type="button" data-export="pdf">PDF</button>' +
        '</div></section>' +
        (admin
          ? '<section class="card"><h2 style="margin-bottom:6px">Telegram kanal</h2>' +
            '<p class="small muted" style="margin-bottom:12px">Tanlangan sananing kunlik hisobot rasmini kanalga yuboradi. Avtomatik yuborilmaydi.</p>' +
            '<button class="btn green" type="button" id="tgSend">' + S.icon('send') + ' TELEGRAM KANALGA YUBORISH</button></section>'
          : '');

      $$(root, '[data-period]').forEach(function (b) {
        b.addEventListener('click', function () { repState.period = b.getAttribute('data-period'); PAGES.reports(root); });
      });
      $(root, '#rp_date').addEventListener('change', function (e) { repState.date = e.target.value || S.today(); PAGES.reports(root); });
      $$(root, '[data-export]').forEach(function (b) {
        b.addEventListener('click', function () {
          var fmtName = b.getAttribute('data-export');
          var path = '/reports/export?period=' + repState.period + '&date=' + repState.date + '&format=' + fmtName;
          setBusy(b, true);
          S.download(path, 'somsa-hisobot.' + fmtName).catch(function (e) { S.toast(errText(e), 'error'); }).then(function () { setBusy(b, false); });
        });
      });
      var tg = $(root, '#tgSend');
      if (tg) {
        tg.addEventListener('click', function () {
          S.confirm('Hisobotni ' + fmtDate(repState.date) + ' sanasi uchun Telegram kanalga yuborasizmi?').then(function (ok) {
            if (!ok) return;
            sendToChannel(tg, repState.date, false);
          });
        });
      }
    });
  };

  function sendToChannel(btn, date, confirmResend) {
    setBusy(btn, true);
    S.api('POST', '/telegram/send-report', { date: date, confirm_resend: confirmResend }).then(function (res) {
      S.toast('Kanalga yuborildi (xabar #' + res.message_id + ')', 'ok');
      setBusy(btn, false);
    }).catch(function (e) {
      if (e.code === 'resend_confirmation_required') {
        setBusy(btn, false);
        S.confirm(e.message + ' Qayta yuborilsinmi?').then(function (ok) {
          if (ok) sendToChannel(btn, date, true);
        });
        return;
      }
      S.toast(errText(e), 'error');
      setBusy(btn, false);
    });
  }

  /* ===================== BOSHQARUV (admin) ===================== */
  PAGES.admin = function (root, tab) {
    if (!S.isAdmin()) {
      root.innerHTML = banner('Bu bo‘lim faqat hisobchi uchun.', 'error');
      return Promise.resolve();
    }
    var current = tab || 'users';
    var tabs = [['users', 'Foydalanuvchilar'], ['settings', 'Sozlamalar'], ['audit', 'Audit'], ['telegram', 'Telegram']];
    var seg = '<div class="seg" style="grid-auto-flow:row;grid-template-columns:repeat(4,1fr)">' + tabs.map(function (t) {
      return '<a href="#/admin/' + t[0] + '" class="small" style="text-align:center;padding:9px 4px;border-radius:10px;text-decoration:none;font-weight:650;' +
        (t[0] === current ? 'background:#fff;color:#1d4ed8;box-shadow:0 1px 2px rgba(0,0,0,.05)' : 'color:#64748b') + '">' + esc(t[1]) + '</a>';
    }).join('') + '</div>';

    root.innerHTML = head('Boshqaruv', 'Faqat hisobchi') + seg + '<div id="admBody"><div class="boot"><div class="spinner"></div></div></div>';
    var body = $(root, '#admBody');
    if (current === 'users') return adminUsers(body);
    if (current === 'settings') return adminSettings(body);
    if (current === 'audit') return adminAudit(body);
    return adminTelegram(body);
  };

  function adminUsers(body) {
    return S.api('GET', '/users').then(function (res) {
      body.innerHTML =
        '<section class="card"><div class="card-head"><h2>Foydalanuvchilar</h2><button class="btn sm" type="button" id="addUser">' + S.icon('plus') + ' Kuzatuvchi</button></div>' +
        '<div class="list">' + res.items.map(function (u) {
          var blocked = u.status === 'blocked';
          var actions = u.role === 'admin' ? '' :
            '<button class="btn sm ghost" type="button" data-regen="' + u.id + '">Kodni yangilash</button>' +
            '<button class="btn sm ' + (blocked ? 'secondary' : 'danger') + '" type="button" data-status="' + u.id + '" data-next="' + (blocked ? 'active' : 'blocked') + '">' +
            (blocked ? 'Faollashtirish' : 'Bloklash') + '</button>';
          return row(esc(u.full_name) + (u.username ? ' <span class="muted small">@' + esc(u.username) + '</span>' : ''),
            (u.role === 'admin' ? 'Hisobchi (admin)' : 'Kuzatuvchi') + ' · ' + (u.telegram_bound ? 'Telegram bog‘langan' : 'kod kutilmoqda') +
            (u.last_login_at ? ' · oxirgi kirish ' + esc(fmtTime(u.last_login_at)) : ''),
            chip(blocked ? 'bloklangan' : 'faol', blocked ? 'red' : 'green'),
            actions);
        }).join('') + '</div></section>';

      $(body, '#addUser').addEventListener('click', function () {
        var sb = S.openSheet('Yangi kuzatuvchi',
          field('Ism familiya', '<input id="u_name" maxlength="120">') +
          field('Telegram username (ixtiyoriy)', '<input id="u_user" maxlength="64" placeholder="@username">') +
          '<div class="sheet-actions"><button class="btn" id="u_save" type="button">Yaratish</button></div>');
        var btn = $(sb.parentNode, '#u_save');
        btn.addEventListener('click', function () {
          setBusy(btn, true);
          S.api('POST', '/users', { full_name: $(sb, '#u_name').value, username: $(sb, '#u_user').value }).then(function (r) {
            showCode('Kirish kodi', r.access_code, r.note);
            adminUsers(body);
          }).catch(function (e) { S.toast(errText(e), 'error'); setBusy(btn, false); });
        });
      });

      $$(body, '[data-regen]').forEach(function (b) {
        b.addEventListener('click', function () {
          S.confirm('Yangi kod yaratilsinmi? Foydalanuvchi sessiyasi yopiladi va u yangi kod bilan qayta kiradi.').then(function (ok) {
            if (!ok) return;
            S.api('POST', '/users/' + b.getAttribute('data-regen') + '/regenerate-code', {}).then(function (r) {
              showCode('Yangi kod', r.access_code, r.note);
              adminUsers(body);
            }).catch(function (e) { S.toast(errText(e), 'error'); });
          });
        });
      });

      $$(body, '[data-status]').forEach(function (b) {
        b.addEventListener('click', function () {
          var next = b.getAttribute('data-next');
          S.confirm(next === 'blocked' ? 'Foydalanuvchini bloklaysizmi?' : 'Foydalanuvchini faollashtirasizmi?').then(function (ok) {
            if (!ok) return;
            S.api('POST', '/users/' + b.getAttribute('data-status') + '/status', { status: next }).then(function () {
              S.toast('Holat yangilandi', 'ok');
              adminUsers(body);
            }).catch(function (e) { S.toast(errText(e), 'error'); });
          });
        });
      });
    });
  }

  function showCode(title, code, note) {
    var body = S.openSheet(title,
      '<p class="muted" style="margin-bottom:10px">' + esc(note || '') + '</p>' +
      '<div class="kpi accent" style="text-align:center"><div class="label">Kirish kodi</div><div class="value num" style="font-size:26px;letter-spacing:.12em">' + esc(code) + '</div></div>' +
      '<div class="sheet-actions"><button class="btn secondary" type="button" id="copyCode">Nusxalash</button></div>');
    $(body.parentNode, '#copyCode').addEventListener('click', function () {
      if (navigator.clipboard) navigator.clipboard.writeText(code).then(function () { S.toast('Nusxalandi', 'ok'); }, function () { S.toast('Nusxalab bo‘lmadi', 'error'); });
    });
  }

  function adminSettings(body) {
    return S.api('GET', '/settings').then(function (res) {
      var s = res.settings;
      body.innerHTML =
        '<section class="card"><div class="card-head"><h2>Umumiy sozlamalar</h2></div>' +
        field('Korxona nomi', '<input id="s_company" maxlength="120" value="' + esc(s.company_name) + '">') +
        field('Valyuta', '<input id="s_currency" maxlength="120" value="' + esc(s.currency) + '">') +
        field('Hisobot sarlavhasi', '<input id="s_sub" maxlength="120" value="' + esc(s.report_subtitle) + '">') +
        '<button class="btn" type="button" id="s_save">Saqlash</button></section>' +
        '<section class="card card-soft"><p class="small muted">Bot tokeni, kanal ID va ma’lumotlar bazasi parollari faqat serverdagi config faylida saqlanadi va bu yerda ko‘rinmaydi.</p></section>';
      $(body, '#s_save').addEventListener('click', function (ev) {
        var btn = ev.currentTarget;
        setBusy(btn, true);
        S.api('PUT', '/settings', {
          company_name: $(body, '#s_company').value,
          currency: $(body, '#s_currency').value,
          report_subtitle: $(body, '#s_sub').value
        }).then(function (r) {
          S.state.settings = r.settings;
          S.toast('Sozlamalar saqlandi', 'ok');
          setBusy(btn, false);
        }).catch(function (e) { S.toast(errText(e), 'error'); setBusy(btn, false); });
      });
    });
  }

  function adminAudit(body) {
    return S.api('GET', '/audit').then(function (res) {
      body.innerHTML = '<section class="card"><div class="card-head"><h2>Audit jurnali</h2>' + chip('oxirgi 200', 'gray') + '</div>' +
        (res.items.length
          ? '<div class="list">' + res.items.map(function (a) {
              return row(esc(a.action), esc(fmtTime(a.created_at)) + ' · ' + esc(a.user_name || 'tizim') + ' · ' + esc(a.entity_type) + (a.entity_id ? ' #' + esc(a.entity_id) : ''),
                '<span class="small muted">' + esc(a.ip_address || '') + '</span>');
            }).join('') + '</div>'
          : empty('Yozuvlar yo‘q.')) + '</section>';
    });
  }

  function adminTelegram(body) {
    return S.api('GET', '/telegram/logs').then(function (res) {
      body.innerHTML = '<section class="card"><div class="card-head"><h2>Telegram yuborishlar</h2></div>' +
        (res.items.length
          ? '<div class="list">' + res.items.map(function (t) {
              var ok = t.status === 'sent';
              return row('Hisobot ' + esc(fmtDate(t.report_date)) + ' ' + chip(ok ? 'yuborildi' : 'xato', ok ? 'green' : 'red'),
                esc(fmtTime(t.created_at)) + ' · ' + esc(t.user_name || '') + (ok ? ' · xabar #' + esc(t.telegram_message_id) : ' · ' + esc(t.error_message || '')) +
                (t.confirmed_resend ? ' · qayta yuborish' : ''), '');
            }).join('') + '</div>'
          : empty('Hali yuborilmagan.')) + '</section>';
    });
  }

  window.SomsaPages = PAGES;
})();
