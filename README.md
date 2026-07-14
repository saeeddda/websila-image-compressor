# Websila Image Compressor

افزونه اختصاصی وردپرس برای بهینه‌سازی خودکار تصاویر قبل از ثبت در Media Library.

## ویژگی‌ها

- **اعتبارسنجی آپلود** — بررسی MIME Type، فرمت، حجم و ابعاد تصویر
- **Resize** — کاهش ابعاد تصاویر بزرگ با حفظ نسبت (پیش‌فرض: حداکثر عرض 1920px)
- **حذف EXIF** — حذف GPS، اطلاعات دوربین و سایر Metadata
- **Compression** — فشرده‌سازی JPEG، WebP و AVIF با کیفیت قابل تنظیم
- **تولید WebP و AVIF** — ایجاد نسخه‌های مدرن در کنار فایل اصلی
- **بهینه‌سازی Thumbnail** — پردازش تمام سایزهای وردپرس، قالب و ووکامرس
- **پردازش گروهی** — بهینه‌سازی تصاویر موجود در Media Library با progress bar
- **گزارشات** — نمایش آمار فشرده‌سازی و فضای ذخیره‌شده

## پیش‌نیازها

| مورد | نسخه |
|------|------|
| WordPress | 6.0+ |
| PHP | 7.4+ |
| GD یا Imagick | حداقل یکی |

برای تولید **WebP** نیاز به پشتیبانی `imagewebp` (GD) یا Imagick است.  
برای تولید **AVIF** نیاز به Imagick با پشتیبانی AVIF یا `imageavif` (PHP 8.1+) است.

## نصب

1. پوشه `websila-image-compressor` را در `wp-content/plugins/` قرار دهید.
2. از **Plugins → Installed Plugins** افزونه را فعال کنید.
3. منوی **Image Compressor** در پنل ادمین ظاهر می‌شود.

## ساختار پروژه

```
websila-image-compressor/
├── websila-image-compressor.php   # فایل اصلی افزونه
├── uninstall.php
├── includes/
│   ├── class-plugin.php           # Bootstrap
│   ├── class-settings.php         # تنظیمات
│   ├── class-statistics.php       # آمار و گزارشات
│   ├── class-validator.php        # اعتبارسنجی فایل
│   ├── class-image-processor.php  # پipeline پردازش
│   ├── class-upload-handler.php   # Hookهای آپلود
│   └── class-batch-optimizer.php  # پردازش گروهی
└── admin/
    ├── class-admin.php
    ├── views/
    │   ├── dashboard-page.php
    │   └── settings-page.php
    ├── css/admin.css
    └── js/admin.js
```

## فرآیند پردازش

```
آپلود → اعتبارسنجی → Resize → حذف EXIF → Compression → WebP → AVIF → Thumbnailها → Media Library
```

## تنظیمات پیش‌فرض

| تنظیم | مقدار |
|-------|-------|
| حداکثر حجم آپلود | 15 MB |
| حداکثر ابعاد آپلود | 5000×5000 px |
| حداکثر عرض Resize | 1920 px |
| کیفیت JPEG | 82 |
| کیفیت WebP | 82 |
| کیفیت AVIF | 65 |
| فرمت‌های مجاز | JPG, JPEG, PNG, WebP |
| حذف فایل اصلی | غیرفعال |
| تعداد Batch | 10 |

تمام مقادیر از **Image Compressor → تنظیمات** قابل تغییر هستند.

## استفاده

### تصاویر جدید

پس از فعال‌سازی، هر تصویر آپلودشده به‌صورت خودکار پردازش می‌شود.

### تصاویر موجود

1. به **Image Compressor → داشبورد** بروید.
2. روی **شروع پردازش گروهی** کلیک کنید.
3. پیشرفت پردازش در progress bar نمایش داده می‌شود.

## مجوز

GPL-2.0-or-later

## توسعه‌دهنده

[Websila](https://websila.ir)
