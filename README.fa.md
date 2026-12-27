# پُست‌والت (PostVault) — راهنمای کامل فارسی

افزونه تجاری وردپرس برای بکاپ‌گیری دقیق مقالات، استخراج کامل تصاویر شاخص و تصاویر داخل محتوا و آماده‌سازی بسته مهاجرت استاندارد برای سایت‌های **PHP اختصاصی**.

- نویسنده: **شایان نماینده** — [devshayan.ir](https://devshayan.ir)
- صفحه معرفی محصول: [postvault.devshayan.ir](https://postvault.devshayan.ir) | [GitHub Pages](https://roseshayan.github.io/postvault/)
- مخزن گیت‌هاب: [github.com/roseshayan/postvault](https://github.com/roseshayan/postvault)
- نسخه: `1.0.0` | پیش‌نیاز: `WordPress 5.8+` و `PHP 7.4 تا 8.5`

## چرا پُست‌والت ساخته شد؟

هنگام مهاجرت از وردپرس به یک سایت اختصاصی PHP، خروجی XML پیش‌فرض وردپرس معمولاً چند مشکل جدی ایجاد می‌کند: آدرس تصاویر همچنان به دامنه قبلی اشاره دارد، ساختار پوشه‌بندی تصاویر به‌هم می‌ریزد، روی هاست‌های اشتراکی خطای Timeout رخ می‌دهد و برنامه‌نویس ناچار می‌شود اسکریپت‌های پیچیده و شکننده برای استخراج متن و متادیتا بنویسد.

**پُست‌والت** این فرآیند را به یک بسته ZIP قابل اعتبارسنجی تبدیل می‌کند که داخل آن تمام داده‌ها در فرمت‌های استاندارد (`JSON`, `SQL`, `CSV`, `HTML`, `Markdown`, `WXR`) به‌همراه پوشه تمیز `media/` و یک کیت مستقل PHP (`importer/`) قرار می‌گیرد.

## امکانات اصلی

1. **محدوده داده کاملاً قابل انتخاب**
   - نوشته‌ها (`post`)، برگه‌ها (`page`) و کشف خودکار انواع پست سفارشی (`Custom Post Types`)
   - فیلتر بر اساس وضعیت انتشار، بازه تاریخ، دسته‌بندی، نویسنده و کلیدواژه
   - دسته‌بندی‌ها، برچسب‌ها و طبقه‌بندی‌های سفارشی به‌همراه ساختار درختی (`parent_id`)
   - اطلاعات عمومی نویسندگان (بدون افشای هش رمز عبور، با گزینه اختیاری ایمیل)
   - دیدگاه‌ها به‌همراه ساختار پاسخ‌های تودرتو
   - متادیتای سئو یکپارچه‌شده برای **Yoast SEO** و **Rank Math**
   - فیلدهای اختصاصی **ACF** و متادیتای سفارشی نوشته (با حذف خودکار کلیدهای قفل و موقت داخلی)

2. **استخراج و بازنویسی هوشمند تصاویر**
   - تصویر شاخص، تصاویر داخل متن (`src`, `data-src`, `data-lazy-src`, `data-original`)
   - نسخه‌های واکنش‌گرای `srcset` و تگ `<picture>`
   - شورت‌کد `[gallery]` و بلوک‌های گوتنبرگ (`core/image`, `core/gallery`, `core/cover`, `core/media-text`)
   - گالری محصولات ووکامرس و فیلدهای تصویری ACF
   - تصاویر پس‌زمینه CSS (`background-image: url(...)`)
   - گزینه اختیاری دانلود تصاویر خارجی با محافظت کامل در برابر حملات `SSRF`
   - حذف تصاویر تکراری با هش `SHA-256` و به‌روزرسانی خودکار لینک‌ها در محتوای خروجی
   - انتخاب ساختار پوشه: `media/YYYY/MM/`، مسطح `media/` یا `media/{post-slug}/`

3. **موتور صف دسته‌ای ضد Timeout و ممیزی Dry-Run**
   - اجرای مرحله‌ای در ۵ فاز با قابلیت `توقف موقت`، `ادامه` و `لغو`
   - گزارش دقیق `Dry-Run` قبل از شروع: تعداد مقالات، تعداد رسانه‌های یکتا، تخمین حجم، لیست تصاویر مفقود و نمایش نمونه JSON

4. **کیت ایمپورت مستقل PHP**
   - فایل `importer/PostVaultImporter.php` بدون نیاز به وردپرس و Composer
   - قابلیت بررسی سلامت فایل‌ها (`verifyIntegrity`) با `SHA-256`
   - کپی ساختاریافته تصاویر به پوشه عمومی سایت جدید (`copyMediaTo`)
   - ایمپورت مستقیم به MySQL/MariaDB و SQLite با PDO (`importIntoPdo`) یا پیمایش تک‌تک مقالات (`eachPost`) برای ثبت در جدول اختصاصی خودتان

5. **زمان‌بندی، امنیت و بومی‌سازی**
   - زمان‌بندی خودکار با `WP-Cron`، سیاست نگهداری آرشیوهای قدیمی و اعلان ایمیلی
   - محافظت از پوشه ذخیره‌سازی با `.htaccess`، `web.config` و `index.php` و دانلود جریانی امن با nonce و بررسی دسترسی
   - فونت آفلاین **Vazirmatn** (۵ وزن) و فونت آیکون ایزوله **RemixIcon** بدون هیچ درخواست به CDN خارجی
   - ترجمه کامل فارسی (۳۳۴+ رشته در `.po` / `.mo` / `.l10n.php`) همراه با تاریخ شمسی و امکان سوییچ به انگلیسی LTR

## نصب و راه‌اندازی

1. فایل `postvault-1.0.0.zip` را از مسیر **پیشخوان وردپرس -> افزونه‌ها -> افزودن -> بارگذاری افزونه** نصب و فعال کنید.
2. از منوی **پُست‌والت** وارد داشبورد شوید و در بخش **سلامت و آمادگی سرور** وضعیت `ZipArchive`، `DOM`، `mbstring` و دسترسی نوشتن پوشه بکاپ را بررسی کنید.
3. وارد تب **خروجی جدید** شوید، محدوده مقالات، فرمت‌ها و الگوی آدرس تصاویر را تنظیم کنید و ابتدا دکمه **پیش‌نمایش و ممیزی (Dry-Run)** را بزنید.
4. پس از اطمینان از لیست تصاویر و خروجی نمونه، روی **شروع ساخت بسته بکاپ** کلیک کنید و در پایان بسته ZIP را از تب **آرشیو بکاپ‌ها** دانلود کنید.

## نمونه استفاده در سایت PHP اختصاصی

```bash
php importer/import-cli.php \
  --source=postvault-backup.zip \
  --db-dsn="mysql:host=127.0.0.1;dbname=my_site;charset=utf8mb4" \
  --db-user=root \
  --db-pass="" \
  --media-dest=/var/www/my_site/public/media \
  --media-url="https://example.com/media/"
```

```php
require_once __DIR__ . '/importer/PostVaultImporter.php';

$importer = new PostVaultImporter(__DIR__ . '/postvault-backup.zip');
$integrity = $importer->verifyIntegrity();
if (!$integrity['ok']) {
    throw new RuntimeException('خطا در بررسی سلامت بسته بکاپ');
}

$importer->copyMediaTo('/var/www/my_site/public/uploads/blog');
$oldBase = $importer->getManifest()['options']['rewrite_media_base'] ?? '/media/';

$importer->eachPost(function (array $post) use ($pdo, $oldBase): void {
    $html = PostVaultImporter::rewriteMediaBase(
        $post['content_rewritten'],
        $oldBase,
        '/uploads/blog/'
    );
    $stmt = $pdo->prepare(
        'INSERT INTO articles (title, slug, body_html, cover_image, seo_title, published_at)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $post['title'],
        $post['slug'],
        $html,
        $post['featured_image']['rewritten_url'] ?? null,
        $post['seo']['title'] ?? '',
        $post['date_gmt'],
    ]);
});
```

## دستورات توسعه و تست

```bash
php tests/test-unit.php
php tests/test-wp-integration.php /path/to/wp-load.php
php scripts/compile-translations.php
php scripts/build-release.php
```
