# Somsa xona

Somsa sexi uchun ishlab chiqarish paneli: masalliqlar ombori, somsa turlari va retsept, 5 ta tandir (taymer bilan), hisobot va CSV eksport.

## Rollar
- **Admin** — hamma narsani o‘zgartiradi (ombor, retsept, tandir, sozlamalar).
- **Kuzatuvchi** — faqat ko‘radi (tandirlar, ombor, hisobot). Parolni admin "Sozlama" bo‘limida beradi yoki o‘chiradi.

Birinchi kirishda admin paroli o‘rnatiladi (kamida 6 belgi).

## Tuzilma
```
index.php          kirish nuqtasi, sahifa qobig‘i
app/bootstrap.php  sozlamalar, baza sxemasi, yordamchilar
app/api.php        API (rollar tekshiruvi bilan)
assets/app.js      frontend
assets/app.css     uslub
data/              SQLite baza (git'ga kirmaydi)
```

## O‘rnatish
1. Fayllarni veb-serverga joylang (PHP 7.4+, `pdo_sqlite`, `fileinfo` kerak emas).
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
