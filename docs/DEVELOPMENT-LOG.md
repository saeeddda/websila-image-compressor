# Development Log

تاریخچه توسعه افزونه Websila Image Compressor — خلاصه‌شده از جلسه طراحی و پیاده‌سازی.

---

## ۱۴ تیر ۱۴۰۵ — ایجاد اولیه پروژه

### منبع

پیاده‌سازی بر اساس فایل `REQUIREMENTS.md` در ریشه پروژه.

### کارهای انجام‌شده

1. **ساختار افزونه** — ایجاد فایل اصلی، کلاس‌های core، پنل ادمین و assets
2. **Pipeline پردازش تصویر** — اعتبارسنجی → Resize → حذف EXIF → Compression → WebP → AVIF → Thumbnailها
3. **صفحه تنظیمات** — Resize، Compression، WebP/AVIF، EXIF، حذف فایل اصلی، اعتبارسنجی آپلود، Batch size
4. **داشبورد** — گزارشات آماری + پردازش گروهی با progress bar (AJAX)
5. **README.md** — راهنمای نصب و استفاده
6. **.gitignore** — فایل‌های OS، IDE، vendor، node_modules، env

### ساختار فایل‌ها

```
websila-image-compressor/
├── websila-image-compressor.php
├── uninstall.php
├── includes/
│   ├── class-plugin.php
│   ├── class-settings.php
│   ├── class-statistics.php
│   ├── class-validator.php
│   ├── class-image-processor.php
│   ├── class-upload-handler.php
│   └── class-batch-optimizer.php
└── admin/
    ├── class-admin.php
    ├── views/
    │   ├── dashboard-page.php
    │   └── settings-page.php
    ├── css/admin.css
    └── js/admin.js
```

### Hookهای وردپرس

| Hook | کلاس | کار |
|------|------|-----|
| `wp_handle_upload_prefilter` | `WSIC_Upload_Handler` | اعتبارسنجی قبل از آپلود |
| `wp_handle_upload` | `WSIC_Upload_Handler` | پردازش فایل اصلی |
| `wp_generate_attachment_metadata` | `WSIC_Upload_Handler` | پردازش تمام Thumbnailها |
| `wp_ajax_wsic_*` | `WSIC_Batch_Optimizer` | پردازش گروهی |

### تنظیمات پیش‌فرض

- حداکثر حجم آپلود: 15 MB
- حداکثر ابعاد: 5000×5000 px
- Resize: فعال، حداکثر عرض 1920px
- کیفیت JPEG/WebP: 82 | AVIF: 65
- WebP/AVIF: فعال (در صورت پشتیبانی سرور)
- حذف EXIF: فعال
- حذف فایل اصلی: غیرفعال
- Batch size: 10

### موارد خارج از scope (طبق REQUIREMENTS.md)

- تبدیل PNG بدون Transparency به JPEG
- واترمارک، تشخیص تکراری
- Queue / WP-Cron / Background Processing
- S3، CDN، API

---

## ۱۴ تیر ۱۴۰۵ — رفع باگ پردازش گروهی

### مشکل

```
PHP Fatal error: Call to undefined function wp_filetype_and_ext()
```

هنگام اجرای **پردازش گروهی** در `class-validator.php` خط 94.

### علت

استفاده از تابع ناموجود `wp_filetype_and_ext()` — این تابع در هسته وردپرس وجود ندارد.

### راه‌حل

جایگزینی با `wp_check_filetype_and_ext()` که MIME Type را از روی محتوای واقعی فایل (نه فقط پسوند) بررسی می‌کند.

**فایل:** `includes/class-validator.php`

```php
// قبل (اشتباه)
$filetype = wp_check_filetype( $filename );
wp_filetype_and_ext( $file_path, $filename );

// بعد (صحیح)
$filetype = wp_check_filetype_and_ext( $file_path, $filename );
```

---

## تصمیم‌های فنی

### جلوگیری از پردازش تکراری فایل اصلی

در `WSIC_Upload_Handler` از `$pending_paths` (static) استفاده شد تا مسیرهای پردازش‌شده در hook آپلود به hook metadata منتقل شوند، بدون پردازش دوباره فایل اصلی.

### پردازش Thumbnail

حلقه روی `$metadata['sizes']` — **همه** سایزهای ثبت‌شده وردپرس (شامل سایزهای قالب و ووکامرس) پردازش می‌شوند.

### AVIF

- اول Imagick با فرمت AVIF امتحان می‌شود
- در صورت شکست، WordPress Image Editor
- اگر سرور پشتیبانی نکند، مرحله بدون خطا رد می‌شود

### WebP/AVIF در frontend

در نسخه‌های بعدی پیاده‌سازی شد: سرو فرمت مدرن از طریق تنظیمات + تگ `<picture>` با Fallback. جزئیات در `FEATURES.md`.

---

## بررسی syntax

تمام فایل‌های PHP با `php -l` بدون خطا بررسی شدند.

---

## ۳ مرداد ۱۴۰۵ — مستند ویژگی‌ها و مقایسه

### کارها

1. **`docs/FEATURES.md`** — فهرست کامل ویژگی‌های افزونه + مقایسه با Imagify، Smush، ShortPixel و EWWW Image Optimizer
2. انتقال فایل از ریشه پروژه به `docs/`
3. **`docs/FAQ.md`** — هم‌راستاسازی با قابلیت‌های فعلی (سرو frontend، فرمت جایگزین انحصاری، Media Library، لاگ، Image Editor، حذف WebP/AVIF)
4. به‌روزرسانی این لاگ توسعه

### نکته نام‌گذاری در مقایسه

«Imagick» اکستنشن PHP است؛ در جدول مقایسه افزونه **Imagify** به‌عنوان رقیب ابری شناخته‌شده آمده است. انتخاب موتور Imagick/GD همچنان از تنظیمات افزونه در دسترس است.

---

## ۲۵ تیر ۱۴۰۵ — صف پردازش و زمان‌بندی

### کارها

1. **`WSIC_Queue`** — جدول اختصاصی صف، claim/process، تلاش مجدد، اولویت، pause/resume
2. **زمان‌بندی WP-Cron** — ساعت مشخص + روزهای هفته + ادامه تکه‌تکه تا خالی شدن صف
3. **حالت defer آپلود** — وقتی صف فعال است، آپلود فقط اعتبارسنجی می‌شود و به صف می‌رود
4. **صفحه ادمین «صف پردازش»** — کنترل کامل دستی + لیست آیتم‌ها
5. **تنظیمات صف** در صفحه تنظیمات
6. به‌روزرسانی `README.md`، `FEATURES.md`، `FAQ.md` و این لاگ

### تنظیمات جدید

- `queue_enabled`
- `queue_schedule_enabled`
- `queue_schedule_time`
- `queue_schedule_days`
- `queue_batch_size`
- `queue_max_retries`
- `queue_auto_continue`

### نکات فنی

- هنگام پردازش از صف/batch، فلگ `with_immediate_processing` جلوی enqueue دوباره در `wp_generate_attachment_metadata` را می‌گیرد.
- رویدادهای cron در deactivation پاک می‌شوند؛ جدول و داده در uninstall حذف می‌شوند.

---

## ۳ مرداد ۱۴۰۵ — داشبورد جامع

### کارها

1. **گسترش داشبورد** — کارت‌های کتابخانه رسانه، صف پردازش، پیکربندی فعال، وضعیت سرور (با WP-Cron) و لاگ‌ها
2. **تفکیک آمار** — «تصاویر بهینه‌شده» (attachment) در برابر «فایل‌های پردازش‌شده» (اصلی + thumbnail)
3. **شمارنده‌های جدید** — `count_processed` / `count_total_images` در Batch و `count_attachments_with_format` در Format Cleaner
4. به‌روزرسانی `README.md`، `FEATURES.md`، `FAQ.md` و این لاگ

### فایل‌های اصلی

- `admin/views/dashboard-page.php`
- `admin/class-admin.php`
- `admin/css/admin.css`
- `includes/class-batch-optimizer.php`
- `includes/class-format-cleaner.php`

---

## کارهای پیشنهادی آینده

- [x] سرو WebP/AVIF در frontend (فیلتر / `<picture>`)
- [x] سیستم لاگ روزانه با سطح و retention
- [x] یکپارچگی Media Library (ستون، متاباکس، bulk)
- [x] مستند ویژگی‌ها و مقایسه (`FEATURES.md`)
- [x] صف پردازش و زمان‌بندی (WP-Cron)
- [x] داشبورد جامع (آمار کتابخانه، صف، پیکربندی، لاگ)
- [ ] Regenerate thumbnails برای سایزهای جدید قالب
- [ ] لاگ خطاهای پردازش در batch (نمایش جزئیات تصاویر ناموفق در UI)
- [ ] فایل POT برای ترجمه
