# SHASHLIK PRO — Ishlab chiqish rejasi va holati

Har faza tugagach: testlar, DB izchilligi tekshiruvi (`php bin/doctor.php`), xatolarni tuzatish, hujjatni yangilash.

Holat belgilari: ✅ tugagan · 🟡 qisman · ⬜ rejada

## Faza 1 — Poydevor ✅ (joriy)

| Band | Holat | Izoh |
|---|---|---|
| Loyiha poydevori (autoloader, konfiguratsiya, router, xato boshqaruvi) | ✅ | Composer runtime talab qilinmaydi |
| Ma’lumotlar bazasi + migratsiya tizimi | ✅ | `001_foundation.sql`, `bin/migrate.php` |
| Autentifikatsiya (web login, logout, me) | ✅ | Parol `password_hash`/`password_verify` |
| Sessiyalar (server-side, token hash, idle/absolute muddat, rotatsiya) | ✅ | `user_sessions` |
| CSRF (Origin + sessiyaga bog‘langan token) | ✅ | Xavfli metodlarda |
| Login rate-limit (IP va login bo‘yicha) | ✅ | `login_failures` |
| Parolni tiklash (admin link + o‘z-o‘zidan email, mail yoqilgan bo‘lsa) | ✅ | Bir martalik, muddatli token |
| Parolni o‘zgartirish, `must_change_password` | ✅ | Boshqa sessiyalar bekor qilinadi |
| Rollar, ruxsatlar, RBAC (sozlanadigan matritsa) | ✅ | Ruxsat berish cheklovi bilan |
| Foydalanuvchilar CRUD, faollashtirish/bloklash | ✅ | Last-admin himoyasi |
| Audit jurnali va kirish tarixi (ko‘rish, filtr) | ✅ | Immutable (ilova darajasida) |
| Sozlamalar (biznes, Telegram: bot username, Mini App URL) | ✅ | Bot tokeni DB’da emas |
| Dashboard — faqat real DB qiymatlari (sessiyalar, kirishlar, foydalanuvchilar, audit, kunlik grafik) | ✅ | Moliyaviy kartalar 2–5 fazada; ko‘rsatilganda “tez orada” belgisi bilan |
| Web Admin Panel shell (sidebar, planshet, mobil pastki menyu) | ✅ | Vanilla JS |
| Telegram autentifikatsiyasi (`initData` HMAC, `auth_date`) | ✅ | Serverda tekshiriladi |
| Telegram Mini App shell (`/tg`) | ✅ | Telegram tema, safe-area, BackButton |
| Testlar (unit + integratsiya: auth, RBAC, parol, Telegram, rate-limit) | ✅ | `phpunit` |
| Hujjatlar (ARCHITECTURE, DATABASE, PLAN, SECURITY, DEPLOYMENT) | ✅ | |

**Faza 1 da qilinmagan (ataylab keyingi fazaga):** Telegram bot webhook (`/bot/webhook.php`),
cron vazifalari, backup, Excel/PDF eksport, ikki faktorli autentifikatsiya.

## Faza 2 — Mahsulotlar, xarid va inventar ⬜

- Kategoriya, birlik, mahsulot (turlari: raw_material / finished_product / supply), rasm.
- Ta’minotchilar (CRUD, soft-delete).
- Xarid hujjati: tasdiqlash tranzaksiyada, takroriy tasdiqlashga qarshi himoya (idempotency).
- Stok ledger (`stock_movements`), `stock_balances` (`FOR UPDATE`), kirim/chiqim, inventarizatsiya, chiqindi.
- Vaznli o‘rtacha tannarx (WAC). Test: 20 kg × 100 000 + 30 kg × 110 000 = 106 000 UZS/kg.
- Minimal qoldiq ogohlantirishlari.

## Faza 3 — Retseptlar va ishlab chiqarish ⬜

- Retsept va versiyalar (o‘zgarmas snapshot), nusxalash, faollashtirish, tarix.
- Ishlab chiqarish partiyasi: draft → confirmed → completed / cancelled.
- Haqiqiy xomashyo sarfi, chiqish, chiqindi, tannarx; minusga tushmaslik (admin nazorati ostida istisno).

## Faza 4 — POS, sotuv, qaytarish ⬜

- Tez POS (qidiruv, miqdor, chegirma, savat), chek, sotuv tarixi.
- Naqd / karta / aralash to‘lov.
- Tasdiqlashda: stok tekshiruvi (`FOR UPDATE`), tarixiy `unit_cost` muzlatish, stok va pul yozuvlari.
- Qisman/to‘liq qaytarish, bekor qilish (sabab bilan), teskari yozuvlar.

## Faza 5 — Kassa, xarajatlar, moliya ⬜

- Smena: ochish, naqd/karta, xarajat, kirim/chiqim, yopish, farq hisobi.
- Formula: `Kutilayotgan = Ochilish + Naqd kirim − Naqd xarajat − Naqd chiqim`.
- Xarajat kategoriyalari, biriktirma, takroriy yuborishdan himoya, tasdiqlash holati.
- `financial_transactions` jurnali.

## Faza 6 — Hisobotlar va eksport ⬜

- 15 ta hisobot (kunlik/haftalik/oylik, mahsulot, ishlab chiqarish, sarf, inventar, chiqindi, xarid, xarajat, kassa, yalpi/sof foyda, xodim faoliyati).
- Filtrlar: sana, mahsulot, xodim. Chop etish ko‘rinishi.
- Excel (XLSX, ZIP/XML orqali — kutubxonasiz) va PDF eksport.
- Telegram kunlik hisobot (`cron/daily_reports.php`), kanalga yuborish.

## Faza 7 — Telegram integratsiya to‘liq ⬜

- Bot webhook (`bot/webhook.php`), `secret_token` tekshiruvi.
- Ogohlantirishlar: kam qoldiq, ishlab chiqarish, kassa yopilishi, inventar farqi.
- Mini App’da barcha modullar (shared backend).

## Faza 8 — Xavfsizlik auditi, performans, deployment ⬜

- Xavfsizlik auditi (OWASP ASVS yo‘nalishi bo‘yicha), `SECURITY.md` yangilanadi.
- Yuklamali testlar, indekslar, so‘rovlarni profilaslash.
- Backup/restore (`cron/database_backup.php`), shifrlangan saqlash.
- cPanel bo‘yicha to‘liq qo‘llanma (`docs/DEPLOYMENT.md`) — cron, webhook, backup.

## Sifat mezonlari (har faza uchun)

- Har bir moliyaviy/inventar amali tranzaksiyada, audit yozuvi bilan.
- Har bir yangi endpoint uchun: ruxsat tekshiruvi, validatsiya, 403/404/409/422 testlari.
- Frontend tugmalari faqat ishlaydigan funksiyalarga ulangan (bo‘sh tugma yo‘q).
- Mock ma’lumot production’da yo‘q; dashboard qiymatlari DB’dan.
