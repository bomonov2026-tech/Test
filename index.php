<?php
/*
 * Shashlik & Somsa — hisob-kitob kalkulyatori (bitta fayl: index.php)
 * Talab: PHP 7.4+. Baza yoki boshqa sozlama fayli kerak emas.
 * Narxlar va normalar quyidagi $CFG massivida. O'zgartirib, faylni almashtiring.
 * Narxlar taxminiy — bozor narxiga qarab yangilang.
 */

$CFG = array(
    'currency'    => "so'm",
    'people'      => 10,       // standart mehmonlar soni
    'onion_price' => 6000,     // piyoz, so'm/kg

    'shashlik' => array(
        'grams_per_person' => 250, // bir kishiga go'sht, gramm
        'grams_per_skewer' => 100, // bitta sixtaga go'sht, gramm
        'onion_per_kg'     => 0.5, // 1 kg go'shtga piyoz, kg
        'meats' => array(
            array('id' => 'mol',   'name' => "Mol go'shti",  'price' => 95000),  // so'm/kg
            array('id' => 'qoy',   'name' => "Qo'y go'shti", 'price' => 120000), // so'm/kg
            array('id' => 'tovuq', 'name' => 'Tovuq',        'price' => 45000),  // so'm/kg
        ),
    ),

    'somsa' => array(
        'per_person' => 3, // bir kishiga dona
        'fillings' => array(
            array('id' => 'gosht',     'name' => "Go'shtli",    'price' => 6000), // so'm/dona
            array('id' => 'kartoshka', 'name' => 'Kartoshkali', 'price' => 4500),
            array('id' => 'qovoq',     'name' => 'Qovoqli',     'price' => 4500),
        ),
    ),
);

header('Content-Type: text/html; charset=utf-8');
$cfgJson = json_encode($CFG, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?><!doctype html>
<html lang="uz">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title>Shashlik &amp; Somsa hisobi</title>
<script src="https://telegram.org/js/telegram-web-app.js"></script>
<style>
:root{--bg:#eef1fb;--card:#ffffff;--tx:#111827;--sub:#6b7280;--ln:#e3e7f4;--soft:#eef0ff;--ac:#4f46e5;--grad:linear-gradient(145deg,#6366f1 0%,#7c3aed 100%);--sh:0 1px 2px rgba(17,24,39,.04),0 8px 22px rgba(79,70,229,.08);color-scheme:light}
:root[data-theme="dark"]{--bg:#0b1020;--card:#141b2f;--tx:#e8ecf8;--sub:#8d97b0;--ln:#222b44;--soft:#1c2546;--ac:#818cf8;--sh:0 1px 2px rgba(0,0,0,.35),0 10px 26px rgba(0,0,0,.3);color-scheme:dark}
@media (prefers-color-scheme:dark){:root:not([data-theme="light"]){--bg:#0b1020;--card:#141b2f;--tx:#e8ecf8;--sub:#8d97b0;--ln:#222b44;--soft:#1c2546;--ac:#818cf8;--sh:0 1px 2px rgba(0,0,0,.35),0 10px 26px rgba(0,0,0,.3);color-scheme:dark}}

*{box-sizing:border-box}
html,body{margin:0;padding:0;background:var(--bg);color:var(--tx);overflow-x:hidden}
body{font-family:Inter,-apple-system,"SF Pro Text",Roboto,"Segoe UI",Arial,sans-serif;-webkit-font-smoothing:antialiased;min-height:100vh}
.wrap{max-width:520px;margin:0 auto;padding:16px 16px calc(48px + env(safe-area-inset-bottom))}
button{font:inherit}

/* sarlavha */
.hd{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:4px 0 14px}
.brand{display:flex;align-items:center;gap:12px;min-width:0}
.logo{width:44px;height:44px;border-radius:16px;background:var(--grad);display:flex;align-items:center;justify-content:center;font-size:22px;box-shadow:0 10px 20px rgba(99,102,241,.28),inset 0 1px 0 rgba(255,255,255,.25);flex:0 0 auto}
.brand b{display:block;font-size:18px;font-weight:800;letter-spacing:-.5px}
.brand span{display:block;font-size:13px;color:var(--sub);margin-top:2px}
.ib{width:44px;height:44px;border-radius:16px;border:1px solid var(--ln);background:var(--card);color:var(--tx);font-size:18px;cursor:pointer;box-shadow:var(--sh);flex:0 0 auto}
.ib:active{background:var(--soft)}

/* asosiy natija banneri */
.hero{position:relative;overflow:hidden;background:linear-gradient(120deg,#4338ca 0%,#6d28d9 55%,#a21caf 100%);color:#fff;border-radius:26px;padding:20px 20px 18px;box-shadow:0 16px 34px rgba(79,70,229,.32);margin-bottom:12px}
.hero:before{content:"";position:absolute;inset:0;background:radial-gradient(120% 80% at 0 0,rgba(255,255,255,.18),transparent 55%);pointer-events:none}
.hero>*{position:relative}
.hl{font-size:14px;opacity:.85;font-weight:600}
.hv{font-size:38px;font-weight:800;letter-spacing:-1px;margin:6px 0 8px;font-variant-numeric:tabular-nums;word-break:break-word}
.hv small{font-size:16px;font-weight:700;letter-spacing:0;opacity:.9;margin-left:4px}
.hs{display:flex;flex-wrap:wrap;gap:6px 10px;font-size:14px;opacity:.92}
.hs b{font-weight:800}

/* kartalar */
.card{background:var(--card);border:1px solid var(--ln);border-radius:24px;box-shadow:var(--sh);padding:16px;margin-bottom:12px}
.sh{position:relative;margin:0 0 12px;padding-left:12px;font-size:16px;font-weight:800;letter-spacing:-.2px;display:flex;align-items:center;gap:8px}
.sh:before{content:"";position:absolute;left:0;top:3px;bottom:3px;width:4px;border-radius:4px;background:var(--grad)}
.lbl{font-size:13px;color:var(--sub);margin:12px 0 6px;font-weight:600}
.lbl:first-of-type{margin-top:0}
.note{font-size:13px;color:var(--sub);margin-top:8px;line-height:1.5}

/* +/- boshqaruvi */
.stepper{display:flex;align-items:center;gap:10px}
.stepper button{width:44px;height:44px;flex:0 0 44px;border-radius:16px;border:1px solid var(--ln);background:var(--soft);color:var(--ac);font-size:22px;font-weight:700;cursor:pointer;line-height:1}
.stepper button:active{transform:scale(.95)}
.stepper input,.field{width:100%;min-width:0;height:44px;border-radius:16px;border:1px solid var(--ln);background:var(--bg);color:var(--tx);font-size:17px;font-weight:700;text-align:center;padding:0 10px;font-variant-numeric:tabular-nums;outline:none}
.stepper input:focus,.field:focus{border-color:var(--ac)}
.field{text-align:left;font-weight:600}

/* tanlash chiplari */
.chips{display:flex;flex-wrap:wrap;gap:8px}
.chip{border:1px solid var(--ln);background:var(--card);color:var(--tx);border-radius:999px;padding:10px 14px;font-size:14px;font-weight:650;cursor:pointer}
.chip:active{background:var(--soft)}
.chip[aria-checked="true"]{background:var(--grad);color:#fff;border-color:transparent;box-shadow:0 6px 14px rgba(99,102,241,.3)}

/* natija qatorlari */
.rows{margin-top:12px}
.row{display:flex;justify-content:space-between;align-items:baseline;gap:12px;padding:11px 0;border-top:1px solid var(--ln);font-size:15px}
.row:first-child{border-top:0;padding-top:4px}
.row span{color:var(--sub);min-width:0}
.row b{font-weight:750;text-align:right;font-variant-numeric:tabular-nums;word-break:break-word}
.row.tot{margin-top:4px;padding:14px 14px;border-radius:18px;background:var(--soft);border:0}
.row.tot span{color:var(--ac);font-weight:700}
.row.tot b{font-size:18px;font-weight:800;color:var(--ac)}

.btn{width:100%;margin-top:14px;padding:14px;border:0;border-radius:18px;background:var(--grad);color:#fff;font-weight:700;font-size:16px;box-shadow:0 10px 22px rgba(99,102,241,.3);cursor:pointer}
.btn:active{transform:scale(.99)}

.toast{position:fixed;left:50%;bottom:calc(20px + env(safe-area-inset-bottom));transform:translate(-50%,20px);background:rgba(17,24,39,.94);color:#fff;padding:12px 18px;border-radius:18px;font-size:14px;font-weight:600;opacity:0;pointer-events:none;transition:opacity .2s,transform .2s;max-width:calc(100% - 32px);text-align:center}
:root[data-theme="dark"] .toast{background:rgba(232,236,248,.96);color:#0b1020}
.toast.on{opacity:1;transform:translate(-50%,0)}

@media (max-width:360px){
  .hv{font-size:32px}
  .stepper button{width:40px;flex-basis:40px}
}
</style>
</head>
<body>
<div class="wrap">

  <header class="hd">
    <div class="brand">
      <span class="logo" aria-hidden="true">🍢</span>
      <div><b>Shashlik &amp; Somsa</b><span>hisob-kitob kalkulyatori</span></div>
    </div>
    <button type="button" class="ib" id="theme" aria-label="Mavzuni almashtirish">🌙</button>
  </header>

  <section class="hero" aria-live="polite">
    <div class="hl">Jami xarajat</div>
    <div class="hv"><span id="hTotal">0</span><small><?php echo htmlspecialchars($CFG['currency'], ENT_QUOTES, 'UTF-8'); ?></small></div>
    <div class="hs">
      <span>👥 <b id="hPeople">0</b> kishi</span>
      <span>·</span>
      <span>1 kishiga <b id="hPer">0</b></span>
    </div>
  </section>

  <section class="card">
    <h2 class="sh">Mehmonlar soni</h2>
    <div class="stepper">
      <button type="button" data-step-key="people" data-d="-1" aria-label="Kamaytirish">−</button>
      <input id="people" type="number" inputmode="numeric" min="1" max="500" data-key="people" aria-label="Mehmonlar soni">
      <button type="button" data-step-key="people" data-d="1" aria-label="Ko'paytirish">+</button>
    </div>
  </section>

  <section class="card">
    <h2 class="sh">🍢 Shashlik</h2>

    <div class="lbl">Go'sht turi</div>
    <div class="chips" id="meatChips" role="radiogroup" aria-label="Go'sht turi"></div>
    <div class="note" id="meatNote"></div>

    <div class="lbl">Bir kishiga go'sht (gramm)</div>
    <div class="stepper">
      <button type="button" data-step-key="gpp" data-d="-50" aria-label="Kamaytirish">−</button>
      <input id="gpp" type="number" inputmode="numeric" min="50" max="1000" step="50" data-key="gpp" aria-label="Bir kishiga go'sht">
      <button type="button" data-step-key="gpp" data-d="50" aria-label="Ko'paytirish">+</button>
    </div>

    <div class="lbl">Bitta sixta (gramm)</div>
    <div class="stepper">
      <button type="button" data-step-key="gps" data-d="-10" aria-label="Kamaytirish">−</button>
      <input id="gps" type="number" inputmode="numeric" min="20" max="300" step="10" data-key="gps" aria-label="Bitta sixta">
      <button type="button" data-step-key="gps" data-d="10" aria-label="Ko'paytirish">+</button>
    </div>

    <div class="rows">
      <div class="row"><span>Go'sht</span><b id="oMeat">—</b></div>
      <div class="row"><span>Sixta soni</span><b id="oSkew">—</b></div>
      <div class="row"><span>Piyoz</span><b id="oOnion">—</b></div>
      <div class="row"><span>Shashlik summasi</span><b id="oShash">—</b></div>
    </div>
  </section>

  <section class="card">
    <h2 class="sh">🥟 Somsa</h2>

    <div class="lbl">Turi</div>
    <div class="chips" id="fillChips" role="radiogroup" aria-label="Somsa turi"></div>
    <div class="note" id="fillNote"></div>

    <div class="lbl">Bir kishiga (dona)</div>
    <div class="stepper">
      <button type="button" data-step-key="spp" data-d="-1" aria-label="Kamaytirish">−</button>
      <input id="spp" type="number" inputmode="numeric" min="1" max="20" data-key="spp" aria-label="Bir kishiga somsa">
      <button type="button" data-step-key="spp" data-d="1" aria-label="Ko'paytirish">+</button>
    </div>

    <div class="rows">
      <div class="row"><span>Somsa soni</span><b id="oPieces">—</b></div>
      <div class="row"><span>Somsa summasi</span><b id="oSomsa">—</b></div>
    </div>
  </section>

  <section class="card">
    <h2 class="sh">➕ Qo'shimcha xarajat</h2>
    <div class="lbl">Ko'mir, non, salat, ichimlik va boshqalar (<?php echo htmlspecialchars($CFG['currency'], ENT_QUOTES, 'UTF-8'); ?>)</div>
    <input class="field" id="extra" type="number" inputmode="numeric" min="0" step="1000" data-key="extra" aria-label="Qo'shimcha xarajat">
  </section>

  <section class="card">
    <h2 class="sh">🧾 Natija</h2>
    <div class="rows">
      <div class="row"><span>Shashlik</span><b id="rShash">—</b></div>
      <div class="row"><span>Somsa</span><b id="rSomsa">—</b></div>
      <div class="row"><span>Qo'shimcha</span><b id="rExtra">—</b></div>
      <div class="row tot"><span>Jami</span><b id="rTotal">—</b></div>
      <div class="row"><span>1 kishiga</span><b id="rPer">—</b></div>
    </div>
    <button class="btn" id="copy" type="button">Natijani nusxalash</button>
    <div class="note">Narxlar va normalar taxminiy. Ularni index.php ichidagi <b>$CFG</b> massivida o'zgartirishingiz mumkin.</div>
  </section>

</div>
<div class="toast" id="toast" role="status" aria-live="polite"></div>

<script>
(function () {
  'use strict';

  var CFG = <?php echo $cfgJson; ?>;
  var KEY = 'shashlik-somsa-v1';
  var LIM = { people: [1, 500], gpp: [50, 1000], gps: [20, 300], spp: [1, 20], extra: [0, 1000000000] };
  var CUR = CFG.currency;

  var S = {
    people: CFG.people,
    meat: CFG.shashlik.meats[0].id,
    gpp: CFG.shashlik.grams_per_person,
    gps: CFG.shashlik.grams_per_skewer,
    filling: CFG.somsa.fillings[0].id,
    spp: CFG.somsa.per_person,
    extra: 0
  };
  var summary = '';

  function $(id) { return document.getElementById(id); }
  function clamp(k, v) {
    var l = LIM[k];
    v = Math.round(v);
    return Math.min(l[1], Math.max(l[0], v));
  }
  function fmt(n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, ' '); }
  function fmtKg(n) { return String(Math.round(n * 100) / 100).replace('.', ','); }
  function find(list, id) {
    for (var i = 0; i < list.length; i++) if (list[i].id === id) return list[i];
    return list[0];
  }
  function txt(id, v) { $(id).textContent = v; }

  function load() {
    try {
      var raw = localStorage.getItem(KEY);
      if (!raw) return;
      var o = JSON.parse(raw);
      Object.keys(LIM).forEach(function (k) {
        if (typeof o[k] === 'number' && isFinite(o[k])) S[k] = clamp(k, o[k]);
      });
      if (typeof o.meat === 'string') S.meat = o.meat;
      if (typeof o.filling === 'string') S.filling = o.filling;
    } catch (e) { /* saqlash ishlamasa, standart qiymatlar */ }
  }
  function save() {
    try { localStorage.setItem(KEY, JSON.stringify(S)); } catch (e) {}
  }

  function chips(box, list, key, selected) {
    box.innerHTML = '';
    list.forEach(function (it) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'chip';
      b.setAttribute('role', 'radio');
      b.setAttribute('aria-checked', String(it.id === selected));
      b.setAttribute('data-chip', key);
      b.setAttribute('data-id', it.id);
      b.textContent = it.name;
      box.appendChild(b);
    });
  }
  function syncChips() {
    chips($('meatChips'), CFG.shashlik.meats, 'meat', S.meat);
    chips($('fillChips'), CFG.somsa.fillings, 'filling', S.filling);
  }
  function syncInputs() {
    ['people', 'gpp', 'gps', 'spp', 'extra'].forEach(function (k) { $(k).value = S[k]; });
  }

  function render() {
    var P = S.people;
    var meat = find(CFG.shashlik.meats, S.meat);
    var fil = find(CFG.somsa.fillings, S.filling);

    var meatKg = P * S.gpp / 1000;
    var skewers = Math.ceil(P * S.gpp / S.gps);
    var onionKg = meatKg * CFG.shashlik.onion_per_kg;
    var meatCost = Math.round(meatKg * meat.price);
    var onionCost = Math.round(onionKg * CFG.onion_price);
    var shash = meatCost + onionCost;

    var pieces = Math.ceil(P * S.spp);
    var somsa = pieces * fil.price;
    var extra = S.extra;
    var total = shash + somsa + extra;
    var per = Math.round(total / P);

    txt('hTotal', fmt(total));
    txt('hPeople', P);
    txt('hPer', fmt(per) + ' ' + CUR);

    txt('meatNote', meat.name + ': 1 kg — ' + fmt(meat.price) + ' ' + CUR + '. Piyoz: 1 kg — ' + fmt(CFG.onion_price) + ' ' + CUR + '.');
    txt('fillNote', fil.name + ' somsa: 1 dona — ' + fmt(fil.price) + ' ' + CUR + '.');

    txt('oMeat', fmtKg(meatKg) + ' kg');
    txt('oSkew', skewers + ' ta');
    txt('oOnion', fmtKg(onionKg) + ' kg');
    txt('oShash', fmt(shash) + ' ' + CUR);

    txt('oPieces', pieces + ' dona');
    txt('oSomsa', fmt(somsa) + ' ' + CUR);

    txt('rShash', fmt(shash) + ' ' + CUR);
    txt('rSomsa', fmt(somsa) + ' ' + CUR);
    txt('rExtra', fmt(extra) + ' ' + CUR);
    txt('rTotal', fmt(total) + ' ' + CUR);
    txt('rPer', fmt(per) + ' ' + CUR);

    summary =
      'Shashlik & Somsa hisobi (' + P + ' kishi)\n' +
      'Go\'sht (' + meat.name + '): ' + fmtKg(meatKg) + ' kg\n' +
      'Sixta: ' + skewers + ' ta\n' +
      'Piyoz: ' + fmtKg(onionKg) + ' kg\n' +
      'Shashlik summasi: ' + fmt(shash) + ' ' + CUR + '\n' +
      'Somsa (' + fil.name + '): ' + pieces + ' dona — ' + fmt(somsa) + ' ' + CUR + '\n' +
      'Qo\'shimcha: ' + fmt(extra) + ' ' + CUR + '\n' +
      'Jami: ' + fmt(total) + ' ' + CUR + '\n' +
      '1 kishiga: ' + fmt(per) + ' ' + CUR;
  }

  var toastTimer = null;
  function toast(msg) {
    var t = $('toast');
    t.textContent = msg;
    t.classList.add('on');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { t.classList.remove('on'); }, 1800);
  }
  function fallbackCopy(text) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    var ok = false;
    try { ok = document.execCommand('copy'); } catch (e) {}
    document.body.removeChild(ta);
    toast(ok ? 'Nusxa olindi' : 'Nusxa olib bo\'lmadi');
  }
  function copySummary() {
    try {
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(summary).then(
          function () { toast('Nusxa olindi'); },
          function () { fallbackCopy(summary); }
        );
        return;
      }
    } catch (e) {}
    fallbackCopy(summary);
  }

  function isDark() {
    var t = document.documentElement.getAttribute('data-theme');
    if (t === 'dark') return true;
    if (t === 'light') return false;
    return !!(window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches);
  }
  function applyTheme(dark) {
    document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
    $('theme').textContent = dark ? '☀️' : '🌙';
  }
  function loadTheme() {
    try {
      var t = localStorage.getItem('shashlik-somsa-theme');
      if (t === 'dark' || t === 'light') document.documentElement.setAttribute('data-theme', t);
    } catch (e) {}
    applyTheme(isDark());
  }

  // Tugmalar (+/-, chiplar, mavzu, nusxa)
  document.addEventListener('click', function (e) {
    var el = e.target.closest ? e.target.closest('[data-step-key],[data-chip],#theme,#copy') : null;
    if (!el) return;

    if (el.hasAttribute('data-step-key')) {
      var k = el.getAttribute('data-step-key');
      S[k] = clamp(k, S[k] + Number(el.getAttribute('data-d')));
      $(k).value = S[k];
    } else if (el.hasAttribute('data-chip')) {
      S[el.getAttribute('data-chip')] = el.getAttribute('data-id');
      syncChips();
    } else if (el.id === 'theme') {
      var dark = !isDark();
      applyTheme(dark);
      try { localStorage.setItem('shashlik-somsa-theme', dark ? 'dark' : 'light'); } catch (err) {}
      return;
    } else if (el.id === 'copy') {
      copySummary();
      return;
    }
    render();
    save();
  });

  // Qo'lda kiritilgan qiymatlar
  document.addEventListener('input', function (e) {
    var k = e.target.getAttribute && e.target.getAttribute('data-key');
    if (!k) return;
    var v = parseFloat(e.target.value);
    if (isNaN(v)) return;
    S[k] = clamp(k, v);
    render();
    save();
  });
  document.addEventListener('change', function (e) {
    var k = e.target.getAttribute && e.target.getAttribute('data-key');
    if (!k) return;
    e.target.value = S[k];
  });

  try {
    var tg = window.Telegram && window.Telegram.WebApp;
    if (tg) { tg.ready(); tg.expand(); }
  } catch (e) {}

  load();
  loadTheme();
  syncInputs();
  syncChips();
  render();
})();
</script>
</body>
</html>
