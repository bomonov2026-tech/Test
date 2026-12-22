# SOMSA HISOB — cPanel'ga o'rnatish (qadam-baqadam)

Domen: **myxvest.ru**. Talablar: PHP 8.2+, MySQL 8 (yoki MariaDB 10.6+), HTTPS (SSL), extensionlar: `pdo_mysql`, `gd`, `curl`, `zip`, `mbstring`, `json`, `openssl`.

## 1. Papkalar tuzilmasi

Hosting'da:

```
/home/USER/
├── somsa-hisob/          <- kod (public tashqarisida)
│   ├── app/
│   ├── bin/
│   ├── config/           <- config.php shu yerda
│   ├── database/
│   ├── docs/
│   └── storage/          <- loglar, vaqtinchalik fayllar
└── public_html/          <- faqat ochiq fayllar (domen ildizi)
    ├── index.php
    ├── .htaccess
    ├── views/ ...        (yo'q bo'lsa ham bo'ladi)
    └── assets/
```

Ya'ni `somsa-hisob/` papkasining **ichidagi** `public_html/` tarkibini (`index.php`, `.htaccess`, `assets/`) domen papkasi `public_html/` ga, qolgan hamma narsani esa `/home/USER/somsa-hisob/` ga yuklang.

> Muhim: `config/`, `app/`, `database/`, `storage/` hech qachon `public_html` ichida bo'lmasin.

## 2. MySQL bazasi

cPanel → **MySQL® Databases**:

1. Yangi baza yarating, masalan `USER_somsa`.
2. Yangi foydalanuvchi yarating, kuchli parol bilan (generator yordamida).
3. Foydalanuvchini bazaga qo'shing va **ALL PRIVILEGES** bering.

Bazaning to'liq nomi (`cpuser_somsa`) va foydalanuvchi nomini yozib qo'ying.

## 3. Konfiguratsiya

`somsa-hisob/config/config.example.php` faylidan nusxa oling va nomini `config.php` qiling. Qiymatlarni to'ldiring:

| Bo'lim | Kalit | Nima yozish |
|---|---|---|
| `app.key` | `openssl rand -hex 32` natijasi (cPanel Terminal yoki kompyuterda) | 64 belgili tasodifiy qator. Kodlar shu kalit bilan himoyalanadi. Bir marta belgilab, o'zgartirmang. |
| `app.url` | `https://myxvest.ru` | Ilova manzili |
| `db.name` / `db.user` / `db.pass` | 2-qadamdagi ma'lumotlar | |
| `telegram.bot_token` | @BotFather'dan olingan token | **Faqat server tomonida.** |
| `telegram.channel_id` | Kanal `@username` yoki `-100xxxxxxxxxx` ID | |

`config.php` ni `public_html` ga **qo'ymang**. Fayl ruxsatini `600` yoki `640` qiling.

## 4. Jadvallarni yaratish

cPanel → **Terminal** (yoki SSH):

```bash
cd ~/somsa-hisob
php -v                          # 8.2 yoki yuqori bo'lishi kerak
php bin/doctor.php              # tekshiruv: extensionlar, kalit, token, papkalar, baza
php bin/migrate.php             # jadvallar va boshlang'ich ma'lumotlar (14 masalliq, 10 mahsulot)
```

Terminal bo'lmasa, `bin/migrate.php` ni cPanel → **Cron Jobs** orqali bir marta ishga tushirish mumkin, lekin Terminal afzal.

`storage/` papkasi yozish uchun ochiq bo'lishi kerak:

```bash
chmod -R 775 ~/somsa-hisob/storage
```

## 5. Birinchi hisobchi (admin)

```bash
php bin/create_admin.php --name="Ism Familiya"
```

Skript **bir martalik kirish kodi**ni chiqaradi (masalan `ABCD-EFGH-JKLM`). Uni xavfsiz joyga yozing. Kod Telegram akkauntiga bog'lanmagan, shuning uchun birinchi kirishda Mini App ichida shu kodni kiritasiz; kod ishlatilgandan keyin Telegram ID shu hisobga bog'lanadi.

Keyingi hisobchi va kuzatuvchilarni tizim ichidan **Admin → Foydalanuvchilar** orqali yaratasiz. Kuzatuvchi (viewer) faqat ko'radi, o'zgartira olmaydi.

Admin bo'lmasa `php bin/create_admin.php` takroran admin yaratmaydi.

## 6. Telegram botni sozlash

1. @BotFather → `/mybots` → botingizni tanlang → **Bot Settings → Menu Button → Configure menu button** → URL: `https://myxvest.ru/`. Shunda bot ichidan Mini App ochiladi.
2. Botni kanalingizga **admin** qiling. Kamida "Post messages" huquqi bo'lsin.
3. Kanal ID ni `config.php` dagi `channel_id` ga yozing.

## 7. HTTPS (SSL)

cPanel → **SSL/TLS Status** yoki **Let's Encrypt** orqali `myxvest.ru` uchun sertifikat o'rnating. Ilova HTTP ni avtomatik HTTPS ga yo'naltiradi (production rejimda).

## 8. Tekshirish

```bash
php ~/somsa-hisob/bin/doctor.php
```

Barcha qatorlar `OK` bo'lishi kerak. Keyin:

1. Telegram botda Mini App'ni oching → kirish kodini kiriting → Bosh sahifa ochilishini tekshiring.
2. Ombor → masalliq xaridi qo'shing → qoldiq o'zgarishini ko'ring.
3. Retsept yarating → Ishlab chiqarish → partiya qo'shing → Ombordan masalliq sarflanishini tekshiring.
4. Sotuv qo'shing → Hisobotlar → Kunlik → **Kanalga yuborish** (faqat admin).

Telegram ga yuborish xatosi bo'lsa, UI da aniq xabar chiqadi, va `storage/logs/` dagi loglarda token ko'rsatilmaydi.

## 9. Muammolar

| Belgi | Yechim |
|---|---|
| `Sozlama xatosi: config/config.php topilmadi` | `config.example.php` dan nusxa oling va nomini `config.php` qiling |
| Sahifa 500 xatosi | `storage/logs/app-SANA.log` ni ko'ring; `php bin/doctor.php` ishga tushiring |
| `Telegram ichida oching` | Ilovani faqat bot ichidagi Mini App orqali oching |
| `stale_init_data` | Botdan qayta oching (ma'lumot 24 soatdan eski) |
| Kanalga yuborilmadi (`telegram_failed`) | Bot kanalda adminmi va `channel_id` to'g'rimi tekshiring; hosting Telegram API ga chiqish ruxsati bormi |

## 10. Yangilash

Yangi versiya chiqsa: fayllarni yuklang (`config.php` ga tegmang), so'ng `php bin/migrate.php` ni qayta ishga tushiring. Migratsiya faqat yangi fayllarni bajaradi va ma'lumotni o'chirmaydi.

## 11. Xavfsizlik eslatmalari

- Bot tokeni va DB paroli faqat `config.php` da. Frontend ularni ko'rmaydi.
- `config.php` va `storage/` ochiq URL orqali ochilmasligini `.htaccess` ta'minlaydi; qo'shimcha tekshiring: `https://myxvest.ru/config/config.php` 404 bo'lishi kerak.
- Har bir muhim amal (sotuv, ishlab chiqarish, narx, foydalanuvchi, Telegram yuborish) audit logga yoziladi.
