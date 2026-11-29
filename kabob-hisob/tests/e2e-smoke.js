/*
 * Brauzer smoke-testi (Playwright). Ishga tushirish:
 *   1) php tests/run.php            (test bazani tayyorlaydi)
 *   2) php -S 127.0.0.1:8099 -t public tests/http-router.php
 *   3) node tests/e2e-smoke.js
 * Bitta faylli versiya uchun: SINGLE=1 BASE=http://127.0.0.1:8098/ node tests/e2e-smoke.js
 * Test bazada owner (telegram_id 111111) va oshpaz (333333) bo'lishi kerak.
 */
const { chromium } = require('playwright');

const BASE = process.env.BASE || 'http://127.0.0.1:8099/';
// API manzili: ko'p faylli — /api/yo'l, bitta faylli — index.php?r=/yo'l
const apiUrl = (path) => {
  if (!process.env.SINGLE) return `${BASE}api${path}`;
  const [route, query] = path.split('?');
  return `${BASE}index.php?r=${encodeURIComponent(route)}${query ? '&' + query : ''}`;
};
const errors = [];
let failures = 0;
const ok = (name, cond, extra = '') => {
  if (cond) console.log('  ok   ' + name);
  else { failures++; console.log('  FAIL ' + name + (extra ? ' :: ' + extra : '')); }
};

async function newPage(browser) {
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, locale: 'uz-UZ' });
  const page = await ctx.newPage();
  // Telegram SDK tarmoqqa chiqmasligi uchun stub
  await page.route('https://telegram.org/**', (r) => r.fulfill({ status: 200, contentType: 'application/javascript', body: '' }));
  page.on('pageerror', (e) => errors.push('pageerror: ' + e.message));
  page.on('console', (m) => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) errors.push('console: ' + m.text()); });
  return { ctx, page };
}

async function devLogin(page, tgId) {
  await page.goto(BASE);
  await page.locator('details summary').click();
  await page.fill('#devId', String(tgId));
  await page.click('#devLogin');
  await page.waitForSelector('#bottomnav a');
}

async function csrf(page) {
  const r = await page.request.get(apiUrl('/auth/me'));
  return (await r.json()).data.csrf;
}

async function api(page, method, path, body, token) {
  const r = await page.request.fetch(apiUrl(path), {
    method,
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token },
    data: body === undefined ? undefined : JSON.stringify(body),
  });
  return { status: r.status(), json: await r.json() };
}

(async () => {
  const browser = await chromium.launch();

  // ---------------------------------------------------------- Owner
  const { ctx, page } = await newPage(browser);
  console.log('Owner oqimi');
  await page.goto(BASE);
  ok('login ekrani ko\'rinadi', (await page.locator('#devLogin').count()) === 1);
  await devLogin(page, 111111);
  const navLabels = await page.locator('#bottomnav a').allInnerTexts();
  ok('owner menyusi 5 ta bo\'lim', navLabels.length === 5, navLabels.join('|'));

  // Ma'lumot tayyorlash (API orqali): kirimlar va retseptlar
  const tok = await csrf(page);
  const ings = (await (await page.request.get(apiUrl('/ingredients'))).json()).data;
  const id = (name) => ings.find((i) => i.name === name).id;
  const seedPurchase = await api(page, 'POST', '/purchases', {
    purchase_date: new Date().toISOString().slice(0, 10),
    items: [
      { ingredient_id: id('Mol go\'shti'), quantity: 20, unit_price: 90000 },
      { ingredient_id: id('Shashlik sixi'), quantity: 100, unit_price: 500 },
      { ingredient_id: id('Un'), quantity: 10, unit_price: 6000 },
      { ingredient_id: id('Qo\'y go\'shti'), quantity: 10, unit_price: 75000 },
    ],
  }, tok);
  ok('API: kirim yaratildi', seedPurchase.status === 200, JSON.stringify(seedPurchase.json));
  const products = (await (await page.request.get(apiUrl('/products'))).json()).data;
  const kabob = products.find((p) => p.code === 'KABOB');
  const somsa = products.find((p) => p.code === 'SOMSA');
  const rk = await api(page, 'POST', `/products/${kabob.id}/recipe`, { yield_qty: 10, items: [
    { ingredient_id: id('Mol go\'shti'), quantity: 0.1 }, { ingredient_id: id('Shashlik sixi'), quantity: 1 }] }, tok);
  const rs = await api(page, 'POST', `/products/${somsa.id}/recipe`, { yield_qty: 10, items: [
    { ingredient_id: id('Un'), quantity: 0.2 }, { ingredient_id: id('Qo\'y go\'shti'), quantity: 0.1 }] }, tok);
  ok('API: kabob va somsa retseptlari', rk.status === 200 && rs.status === 200);

  // UI: Dashboard
  await page.reload();
  await page.waitForSelector('.hero');
  ok('bosh sahifa: savdo kartasi', (await page.locator('.hero .kpi-label').first().innerText()).includes('Sof savdo'));
  ok('bosh sahifa: kabob va somsa tezkor bo\'limlari', (await page.locator('a.tile').count()) === 2);
  ok('bosh sahifa: foyda kartasi (owner)', (await page.locator('.kpi-label', { hasText: 'Yalpi foyda' }).count()) === 1);
  await page.locator('[data-period="month"]').click();
  await page.waitForTimeout(300);
  ok('davr almashtirish (oy)', (await page.locator('[data-period="month"].active').count()) === 1);

  // UI: Ombor -> Kirim (modal orqali)
  await page.locator('#bottomnav a', { hasText: 'Ombor' }).click();
  await page.waitForSelector('[data-ing]');
  ok('ombor: qoldiq ro\'yxati', (await page.locator('[data-ing]').count()) > 5);
  await page.locator('[data-tab="purchases"]').click();
  await page.waitForSelector('#fabAdd');
  await page.locator('#fabAdd').click();
  await page.waitForSelector('#pSave');
  await page.locator('#pAddRow').click();
  const pRows = page.locator('#pRows .repeat-row');
  ok('kirim: qator qo\'shildi', (await pRows.count()) === 2);
  const sel = pRows.nth(0).locator('select');
  await sel.selectOption({ label: 'Mol go\'shti (kg)' });
  await pRows.nth(0).locator('[data-k="quantity"]').fill('5');
  await pRows.nth(0).locator('[data-k="unit_price"]').fill('92000');
  await pRows.nth(1).locator('select').selectOption({ label: 'Un (kg)' });
  await pRows.nth(1).locator('[data-k="quantity"]').fill('2');
  await pRows.nth(1).locator('[data-k="unit_price"]').fill('6500');
  const total = await page.locator('#pTotal').innerText();
  ok('kirim: jami hisoblanadi (460 000 + 13 000)', total.replace(/\s/g, '').includes('473000'), total);
  await page.locator('#pSave').click();
  await page.waitForSelector('#modal', { state: 'hidden' });
  ok('kirim: saqlanib modal yopildi', true);

  // UI: Go'sht tozalash
  await page.locator('[data-tab="meat"]').click();
  await page.waitForSelector('.list');
  const trimBtn = page.locator('[data-trim]').first();
  ok('go\'sht: tozalash tugmasi bor', (await trimBtn.count()) === 1);
  await trimBtn.click();
  await page.waitForSelector('#tSave');
  await page.fill('#tBone', '1');
  await page.fill('#tFat', '0.5');
  await page.fill('#tWaste', '0.5');
  // Birinchi ochiq go'sht partiyasi: 5 kg kirim − (1 + 0.5 + 0.5) = 3 kg sof
  ok('tozalash: sof go\'sht preview (5 − 2 = 3 kg)', (await page.locator('#tNet').innerText()).includes('3 kg'), await page.locator('#tNet').innerText());
  await page.locator('#tSave').click();
  await page.waitForSelector('#modal', { state: 'hidden' });
  ok('tozalash: saqlandi', true);

  // UI: Ishlab chiqarish
  await page.locator('#bottomnav a', { hasText: 'Ishlab' }).click();
  await page.waitForSelector('#view .h-title');
  await page.locator('#fabProd').click();
  await page.waitForSelector('#prSave');
  await page.waitForTimeout(400);
  ok('ishlab: reja hisoblanadi', (await page.locator('#prPlan').innerText()).includes('Reja'));
  await page.fill('#prProduced', '12');
  await page.fill('#prDefect', '1');
  await page.fill('#prWaste', '1');
  await page.locator('#prSave').click();
  await page.waitForSelector('#modal', { state: 'hidden' });
  ok('ishlab: partiya saqlandi', (await page.locator('.item .name', { hasText: 'Kabob' }).count()) >= 1);

  // UI: Savdo
  await page.locator('#bottomnav a', { hasText: 'Savdo' }).click();
  await page.waitForSelector('#view .h-title');
  await page.locator('#fabSale').click();
  await page.waitForSelector('#sSave');
  await page.locator('#sRows .repeat-row [data-k="unit_price"]').first().fill('30000');
  await page.locator('#sRows .repeat-row [data-k="discount_amount"]').first().fill('5000');
  await page.locator('#sRows .repeat-row [data-k="quantity"]').first().fill('4');
  ok('savdo: jami (4×30 000 − 5 000)', (await page.locator('#sTotal').innerText()).replace(/\s/g, '').includes('115000'));
  await page.locator('#sSave').click();
  await page.waitForSelector('#modal', { state: 'hidden' });
  ok('savdo: saqlandi, cheklar ro\'yxatida', (await page.locator('[data-sale]').count()) >= 1);

  // Savdo detali -> qaytarish
  await page.locator('[data-sale]').first().click();
  await page.waitForSelector('[data-ret]');
  await page.locator('[data-ret]').first().click();
  await page.waitForSelector('#rSave');
  await page.fill('#rQty', '1');
  await page.fill('#rReason', 'Test qaytarish');
  await page.locator('#rSave').click();
  await page.waitForSelector('#modal', { state: 'hidden' });
  ok('qaytarish: bajarildi', true);

  // Hisobot
  await page.locator('#bottomnav a', { hasText: 'Hisobot' }).click();
  await page.waitForSelector('#rCsv');
  await page.waitForSelector('table.tbl tbody tr');
  ok('hisobot: sof foyda kartasi (owner)', (await page.locator('.kpi-label', { hasText: 'Sof foyda' }).count()) === 1);
  ok('hisobot: mahsulotlar jadvali', (await page.locator('table.tbl tbody tr').count()) === 2);
  const csvBtn = (await page.locator('#rCsv').count()) === 1;
  const csvRes = await page.request.get(apiUrl('/reports/export?from=2026-11-01&to=2026-11-30'));
  const csvText = await csvRes.text();
  ok('hisobot: Excel (CSV) tugmasi va fayl (BOM, ;)', csvBtn && csvRes.status() === 200 && csvText.charCodeAt(0) === 0xFEFF && csvText.includes(';'));

  // Admin
  await page.goto(BASE + '#/admin');
  await page.waitForSelector('[data-atab]');
  ok('admin: xodimlar ro\'yxati', (await page.locator('[data-user]').count()) >= 1);
  await page.locator('[data-atab="roles"]').click();
  await page.waitForSelector('.card');
  ok('admin: rollar va ruxsatlar', (await page.locator('.badge').count()) > 10);

  // Logout
  page.once('dialog', (d) => d.accept());
  await page.locator('#logoutBtn').click();
  await page.waitForSelector('#devLogin', { state: 'attached' });
  ok('chiqish: login ekrani qaytdi', (await page.locator('.hero').count()) === 0);
  await ctx.close();

  // ---------------------------------------------------------- Oshpaz
  console.log('Oshpaz oqimi');
  const cook = await newPage(browser);
  await devLogin(cook.page, 333333);
  const cookNav = await cook.page.locator('#bottomnav a').allInnerTexts();
  ok('oshpaz menyusi: savdo va hisobot yo\'q', !cookNav.some((t) => /Savdo|Hisobot/.test(t)), cookNav.join('|'));
  ok('oshpaz: foyda ko\'rinmaydi', (await cook.page.locator('.kpi-label', { hasText: 'Yalpi foyda' }).count()) === 0);
  await cook.page.goto(BASE + '#/admin');
  await cook.page.waitForSelector('#view');
  ok('oshpaz: admin ochilmaydi', (await cook.page.locator('[data-atab]').count()) === 0);
  await cook.ctx.close();

  await browser.close();
  console.log(`\nJS xatolar: ${errors.length}`);
  errors.slice(0, 10).forEach((e) => console.log('  ' + e));
  console.log(failures === 0 && errors.length === 0 ? 'SMOKE: OK' : `SMOKE: ${failures} xato`);
  process.exit(failures === 0 && errors.length === 0 ? 0 : 1);
})().catch((e) => { console.error(e); process.exit(1); });
