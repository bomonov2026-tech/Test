# SOMSA HISOB

Somsa ishlab chiqarish va buxgalteriya tizimi. Telegram Mini App (Web App) sifatida ishlaydi. Stack: PHP 8.2+, MySQL 8, vanilla JS (SPA), Telegram Bot API.

## Imkoniyatlar

- **Ombor** — 14 ta standart masalliq; xarid (o'rtacha tannarx bilan), sarf, tuzatish (inventarizatsiya), harakatlar tarixi.
- **Retseptlar** — har bir o'zgarish yangi versiya; eski ishlab chiqarish eski retseptda qoladi. Tannarx avtomatik hisoblanadi.
- **Ishlab chiqarish** — partiya, masalliq avtomatik sarflanadi, brak va yo'qotish (%) hisobga olinadi. Bekor qilish (sotilmagan bo'lsa) masalliqni qaytaradi.
- **Sotuv** — faqat ombordagi miqdordan; tannarx snapshot bilan saqlanadi; bekor qilish mumkin.
- **Xarajatlar** — oylik maosh, gaz, elektr, transport, boshqa.
- **Hisobotlar** — kunlik / haftalik / oylik. Excel (XLSX), CSV, PDF eksport. Telegram kanalga 1080×1350 PNG rasm — faqat admin tugmani bosganda; qayta yuborish tasdiqni talab qiladi.
- **Rollar** — Admin (hisobchi): hamma narsa. Kuzatuvchi (viewer): faqat ko'rish, server tomonida cheklangan.
- **Xavfsizlik** — Telegram `initData` HMAC tekshiruvi, bir martalik kirish kodlari (hashlangan), rate limit, CSRF, sessiya qayta yaratish, audit log, HTTPS.

## Tezkor ishga tushirish (mahalliy)

```bash
cp config/config.example.php config/config.php   # qiymatlarni to'ldiring
php bin/doctor.php
php bin/migrate.php
php bin/create_admin.php --name="Ism Familiya"
php -S 127.0.0.1:8080 tests/dev-router.php   # mahalliy sinov uchun; productionda public_html ni web server ga ulang
```

Production o'rnatish: [docs/CPANEL_UZ.md](docs/CPANEL_UZ.md).

## Testlar

```bash
# Test bazasi (nomi _test bilan tugashi shart) va config kerak
SOMSA_CONFIG=/path/to/config.test.php BOT_TOKEN=<test-token> bash tests/run_http_smoke.sh
```

`tests/http_smoke.php` — 80 ta end-to-end tekshiruv: auth, rollar, ombor/retsept/ishlab chiqarish/sotuv hisobi, hisobotlar, eksport, Telegram xato yo'li. Telegram API ga haqiqiy yuborish tarmoq cheklovi bo'lgan muhitda tekshirilmaydi.

`tests/reset_db.php` — faqat `*_test` nomli bazani tozalaydi va migratsiyalarni qayta ishga tushiradi.

## Tuzilma

```
app/            PHP kod (Core, Auth, Services, Controllers, views, resources/fonts)
bin/            CLI: migrate, create_admin, doctor
config/         config.example.php (config.php gitga kirmaydi)
database/       migrations/001_init_schema.sql
public_html/    domen ildizi: index.php, .htaccess, assets (CSS, JS, icon)
tests/          HTTP smoke test va yordamchi skriptlar
docs/           CPANEL_UZ.md — cPanel o'rnatish qo'llanmasi
storage/        logs, tmp (ochiq emas)
```

## Muhim qoidalar

- Bot tokeni, DB paroli, `app.key` faqat `config/config.php` da. Ularni gitga qo'shmang.
- Qiymatlar (retsept miqdorlari, narxlar, boshlang'ich qoldiq) tizimda hech qachon o'ylab topilmaydi — hammasi hisobchi tomonidan kiritiladi. Boshlang'ich ma'lumot: masalliqlar va mahsulotlar ro'yxati, qoldiq 0.

## Yagona fayl (dist/somsa.php)

Butun tizim bitta PHP faylda: `dist/somsa.php`. Uni `public_html/index.php` nomi bilan yuklang, sozlamalarni fayl boshidagi SOZLAMALAR bo'limida to'ldiring, so'ng:

```bash
php index.php doctor
php index.php migrate
php index.php admin --name="Ism Familiya"
```

Fayl manba fayllardan `php tools/build-single.php` buyrug'i bilan qayta yig'iladi. Qo'lda tahrirlamang.
