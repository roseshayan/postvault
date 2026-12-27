# PostVault PHP Import Guide (راهنمای ایمپورت در سایت PHP اختصاصی)

این بسته خروجی توسط افزونه **PostVault (پُست‌والت)** ساخته شده و کاملاً مستقل از وردپرس است.

## ساختار پوشه‌ها

- `manifest.json` — مشخصات کامل خروجی و هش SHA-256 تمام فایل‌ها برای اطمینان از سلامت بسته.
- `json/` — خروجی ساختاریافته `posts.json` (یا بخش‌بندی‌شده با `index.json`)، `media_map.json`، `authors.json`، `taxonomies.json`، `comments.json` و `schema.json`.
- `sql/` — اسکریپت `schema.sql` و `data.sql` با یونیکد `utf8mb4` آماده اجرا روی MySQL / MariaDB.
- `csv/` — فایل‌های CSV سازگار با اکسل (UTF-8 BOM) با محافظت در برابر Formula Injection.
- `html/` و `markdown/` — خروجی مستقل هر مقاله (همراه با YAML frontmatter در مارک‌داون).
- `wxr/` — فایل XML استاندارد وردپرس (در صورت فعال بودن).
- `media/` — تمام تصاویر شاخص، تصاویر داخل محتوا، گالری و فایل‌های انتخاب‌شده طبق الگوی پوشه‌بندی شما.
- `importer/` — کیت ایمپورت مستقل PHP (بدون نیاز به Composer یا وردپرس).
- `report.html` و `report.json` — گزارش کامل اجرا و لیست تصاویر مفقود یا رد شده.

## ایمپورت سریع از طریق خط فرمان (CLI)

```bash
php importer/import-cli.php \
  --source=postvault-backup.zip \
  --db-dsn="mysql:host=127.0.0.1;dbname=my_site;charset=utf8mb4" \
  --db-user=root \
  --db-pass="" \
  --media-dest=/var/www/my_site/public/media \
  --media-url="https://example.com/media/"
```

## ایمپورت اختصاصی در جدول‌های خودتان

فایل `importer/example-custom-site.php` را ببینید. کافی است متد `$importer->eachPost(...)` را صدا بزنید و هر مقاله را دقیقاً طبق ساختار جدول دیتابیس خودتان ذخیره کنید.
