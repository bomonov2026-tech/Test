# Somsa xona

Somsa sexi uchun ishlab chiqarish paneli: masalliqlar ombori, somsa turlari va retsept, 5 ta tandir (taymer bilan), hisobot va CSV eksport.

## Rollar
- **Admin** — hamma narsani o‘zgartiradi (ombor, retsept, tandir, sozlamalar).
- **Kuzatuvchi** — faqat ko‘radi (tandirlar, ombor, hisobot). Parolni admin "Sozlama" bo‘limida beradi yoki o‘chiradi.

Birinchi kirishda admin paroli o‘rnatiladi (kamida 6 belgi).

## Tuzilma
```
index.php   butun ilova: backend (PHP), frontend (HTML/CSS/JS) — bitta fayl
data/      SQLite baza (avtomatik yaratiladi, git'ga kirmaydi)
```

## O‘rnatish
1. `index.php` ni veb-serverga joylang (PHP 7.4+, `pdo_sqlite`).
2. Sahifani oching — birinchi sozlash oynasi chiqadi.
3. **Muhim:** `data/` papkasi veb orqali ochilmasligi kerak.
   - Apache: `data/.htaccess` avtomatik yaratiladi.
   - Nginx: quyidagini qo‘shing:
     ```nginx
     location ^~ /somsa-app/data/ { deny all; }
     ```

## Tekshirish
- Admin kiradi → masalliq kiritadi, retsept to‘ldiradi, tandirga somsa joylaydi.
- Kuzatuvchi paroli bilan kiradi → o‘zgartira olmaydi (API ham 403 qaytaradi).

## Telegram guruhga kunlik hisobot
1. Telegram'da bot yarating (@BotFather) va uni guruhga qo‘shing.
2. Serverda bot tokenini muhit o‘zgaruvchisi sifatida bering (kodga yozmang), masalan Apache'da `SetEnv TELEGRAM_BOT_TOKEN ...` yoki PHP-FPM pool'da `env[TELEGRAM_BOT_TOKEN] = ...`.
3. Sozlama bo‘limida guruh ID sini kiriting (masalan `-1001234567890`) va "Hozir yuborish" bilan tekshiring.
4. Har kuni avtomatik yuborish uchun cron qo‘shing (23:55, Toshkent vaqti bilan server vaqti mos bo‘lsin):
   ```
   55 23 * * * php /yo‘l/somsa-app/index.php daily-report
   ```
   Bir kunda hisobot ikki marta yuborilmaydi.

## Telegram Web App bot
1. Sayt HTTPS orqali ochilishi kerak (masalan `https://sizning-domen.uz/somsa-app/index.php`).
2. `TELEGRAM_BOT_TOKEN` muhit o‘zgaruvchisi o‘rnatilgan bo‘lsin.
3. Admin sifatida kiring → **Sozlama** → **🤖 Botni ulash (Web App)**. Bu webhook va bot menyusini sayt manziliga ulaydi.
4. Botga Telegram'da `/start` yozing — "🥟 Somsa xonani ochish" tugmasi chiqadi. Tugma ilovani Telegram ichida ochadi (kirish paroli bilan).

Webhook so‘rovlari maxsus sir bilan tekshiriladi; boshqalar yuborgan so‘rovlar rad etiladi.
