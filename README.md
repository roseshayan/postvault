# PostVault (پُست‌والت)

**Commercial WordPress Content Backup & Custom PHP Migration Plugin**  
افزونه تجاری بکاپ‌گیری حرفه‌ای مقالات و مهاجرت از وردپرس به سایت PHP اختصاصی

- Author / نویسنده: **شایان نماینده (Shayan Namayandeh)** — [devshayan.ir](https://devshayan.ir)
- Product Page / صفحه معرفی: [postvault.devshayan.ir](https://postvault.devshayan.ir) | [GitHub Pages](https://roseshayan.github.io/postvault/)
- Repository: [github.com/roseshayan/postvault](https://github.com/roseshayan/postvault)
- Version: `1.0.0` | Requires: `WordPress 5.8+`, `PHP 7.4 - 8.5` | License: `GPL-2.0-or-later`

[راهنمای کامل فارسی (README.fa.md)](README.fa.md) | [Persian Section Below](#فارسی) | [English Section](#english)

---

## English

PostVault extracts WordPress articles, pages, and custom post types—along with featured images, inline images, responsive `srcset` sets, galleries, Gutenberg blocks, WooCommerce product galleries, ACF media, inline CSS background images, taxonomies, safe author profiles, threaded comments, and SEO metadata (Yoast SEO and Rank Math)—into a single verified ZIP archive ready to import into any custom PHP application.

### Why PostVault

Standard WordPress XML exports break image links, omit directory organization, stall on shared hosting timeouts, and leave custom PHP developers writing fragile regex parsers. PostVault replaces that workflow with a deterministic, chunked export engine and a standalone zero-dependency PHP importer SDK.

### Key Capabilities

- **Multi-Source Media Discovery**: Featured thumbnails, `<img>` (`src`, `data-src`, `data-lazy-src`, `data-original`), `<picture>` / `srcset`, `[gallery]` shortcodes, Gutenberg blocks (`core/image`, `core/gallery`, `core/cover`, `core/media-text`), WooCommerce `_product_image_gallery`, ACF image/gallery fields, inline CSS `background-image: url(...)`, and optional linked files (PDF/images).
- **Smart URL Rewriting & Folder Layouts**: Rewrites image URLs inside HTML, `srcset`, CSS, and Markdown to a custom base URL or `{{MEDIA_BASE}}/` placeholder. Supports `media/YYYY/MM/`, flat `media/`, and `media/{post-slug}/` layouts.
- **SHA-256 Deduplication & Integrity**: Identical local or remote binaries are copied once via SHA-256 hashing; every exported post reference is updated to the canonical path. A root `manifest.json` stores SHA-256 checksums for every packaged file.
- **Multi-Format Export Bundles** (pick any combination):
  - `JSON` (`posts.json` or chunked `posts-part-NNN.json` + `index.json`, optional per-post files, `media_map.json`, `authors.json`, `taxonomies.json`, `comments.json`, `schema.json`)
  - `SQL` (`schema.sql` + `data.sql`, InnoDB `utf8mb4_unicode_ci`)
  - `CSV` (`posts.csv`, `media.csv`, `taxonomies.csv`, `comments.csv`, UTF-8 BOM with spreadsheet formula neutralization)
  - `HTML` (clean standalone semantic article documents)
  - `Markdown` (with YAML frontmatter via built-in DOM converter)
  - `WXR XML` (WordPress eXtended RSS 1.2)
- **Zero-Dependency PHP Importer SDK** (`importer/` inside every archive):
  - `PostVaultImporter.php` — verifies SHA-256 integrity, copies media, iterates articles, and imports directly into MySQL/MariaDB or SQLite via PDO.
  - `import-cli.php` — ready CLI importer with `--dry-run`, `--limit`, and `--offset`.
  - `example-custom-site.php` — starter mapping for existing custom PHP schemas.
- **Resumable Batch Queue & Dry-Run Audit**: Five-stage AJAX state machine (`scan` -> `extract_posts` -> `copy_media` -> `finalize_exports` -> `package_zip`) with Pause, Resume, Cancel, and non-destructive Dry-Run missing-image audit.
- **Automated WP-Cron Schedules**: Recurring backups (hourly, twice daily, daily, weekly, monthly) with keep-last-N / max-age retention pruning and email alerts.
- **Offline Assets & RTL Localization**: Ships with bundled `Vazirmatn` font (5 weights) and a scoped 61-icon `RemixIcon` CSS subset (4.4 KB). Zero external CDN calls, zero emojis. Complete `fa_IR` RTL translation with Jalali dates and `en_US` LTR UI.
- **Security Hardening**: Nonce + capability enforcement, protected backup storage (`.htaccess`, `web.config`, `index.php`), chunked authenticated downloads, Zip Slip guards, per-hop SSRF validation on external downloads, and modular license adapters for Rightchin and Zhaket.

### Quick Start: Importing into Custom PHP

```php
require_once __DIR__ . '/importer/PostVaultImporter.php';

$importer = new PostVaultImporter(__DIR__ . '/postvault-backup.zip');
$check = $importer->verifyIntegrity();
if (!$check['ok']) {
    throw new RuntimeException('Backup integrity check failed.');
}

$importer->copyMediaTo('/var/www/site/public/uploads/blog');

$oldBase = $importer->getManifest()['options']['rewrite_media_base'] ?? '/media/';
$importer->eachPost(function (array $post) use ($pdo, $oldBase): void {
    $html = PostVaultImporter::rewriteMediaBase(
        $post['content_rewritten'],
        $oldBase,
        '/uploads/blog/'
    );
    $stmt = $pdo->prepare(
        'INSERT INTO articles (title, slug, body_html, cover_url, published_at) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $post['title'],
        $post['slug'],
        $html,
        $post['featured_image']['rewritten_url'] ?? null,
        $post['date_gmt'],
    ]);
});
```

Or run the CLI importer:

```bash
php importer/import-cli.php \
  --source=postvault-backup.zip \
  --db-dsn="mysql:host=127.0.0.1;dbname=my_site;charset=utf8mb4" \
  --db-user=root \
  --db-pass="" \
  --media-dest=/var/www/site/public/media \
  --media-url="https://example.com/media/"
```

### Package Structure

```text
postvault-backup.zip
├── manifest.json          # Metadata + SHA-256 checksums for every file
├── report.html            # Human-readable summary and missing media report
├── report.json            # Machine-readable audit report
├── json/                  # posts.json, media_map.json, authors.json, taxonomies.json, comments.json, schema.json
├── sql/                   # schema.sql, data.sql (utf8mb4 InnoDB)
├── csv/                   # Excel-safe UTF-8 BOM spreadsheets
├── html/                  # Standalone HTML files per post type
├── markdown/              # Markdown files with YAML frontmatter
├── wxr/                   # Optional WordPress eXtended RSS XML
├── media/                 # Extracted images organized by YYYY/MM, flat, or post slug
└── importer/              # Standalone PHP Importer SDK & CLI tool
```

### Development & Verification

```bash
# Run standalone unit tests (44 assertions)
php tests/test-unit.php

# Run live WordPress integration tests (40 assertions)
php tests/test-wp-integration.php /path/to/wp-load.php

# Recompile .po translations into .mo and WP 6.5+ .l10n.php
php scripts/compile-translations.php

# Build isolated marketplace ZIPs (dist/postvault-zhaket-1.0.0.zip & dist/postvault-rightchin-1.0.0.zip)
php scripts/build-release.php
php scripts/build-release.php --target=zhaket
php scripts/build-release.php --target=rightchin
```

---

## فارسی

**پُست‌والت (PostVault)** یک افزونه تجاری وردپرس برای بکاپ‌گیری ساختاریافته از مقالات، برگه‌ها و انواع پست سفارشی به‌همراه استخراج کامل تصاویر شاخص و تصاویر داخل محتواست. خروجی این افزونه به‌طور اختصاصی برای مهاجرت راحت و مطمئن از وردپرس به وب‌سایت‌های نوشته‌شده با **PHP اختصاصی** طراحی شده است.

### قابلیت‌های کلیدی

- **استخراج کامل رسانه‌ها**: تصویر شاخص، تصاویر داخل محتوا و صفت‌های lazy-load، نسخه‌های `srcset` و تگ `<picture>`، شورت‌کد `[gallery]`، بلوک‌های گوتنبرگ، گالری ووکامرس، فیلدهای تصویری ACF، تصاویر پس‌زمینه CSS و فایل‌های لینک‌شده (PDF/تصویر).
- **بازنویسی هوشمند آدرس تصاویر**: جایگزینی لینک‌های قدیمی داخل HTML، `srcset`، CSS و Markdown با آدرس پایه جدید یا متغیر `{{MEDIA_BASE}}/` و انتخاب الگوی پوشه‌بندی (`YYYY/MM`، مسطح یا نامک مقاله).
- **حذف فایل‌های تکراری و اعتبارسنجی SHA-256**: تصاویر دارای محتوای یکسان تنها یک بار کپی می‌شوند، آدرس تمام مقالات ارجاع‌دهنده اصلاح می‌شود و هش `SHA-256` تک‌تک فایل‌ها داخل `manifest.json` ثبت می‌گردد.
- **خروجی چندفرمتی کامل**: انتخاب همزمان یا جداگانه از میان `JSON`، `SQL (utf8mb4)`، `CSV (UTF-8 BOM)`، `HTML`، `Markdown (YAML)` و `WXR XML`.
- **کیت مستقل ایمپورت PHP**: قرارگیری اسکریپت‌های `PostVaultImporter.php` و `import-cli.php` داخل هر بسته بکاپ بدون نیاز به وردپرس و Composer.
- **پردازش دسته‌ای ضد Timeout و پیش‌نمایش Dry-Run**: اجرای مرحله‌ای با AJAX همراه با توقف، ادامه و لغو؛ بررسی دقیق تصاویر مفقود و مشاهده نمونه JSON قبل از ساخت ZIP.
- **بکاپ زمان‌بندی‌شده (WP-Cron)**: اجرای دوره‌ای با سیاست نگهداری آرشیوها و اعلان ایمیلی.
- **بومی‌سازی کامل و کاملاً آفلاین**: فونت **Vazirmatn** (۵ وزن) و ۶۱ آیکون ایزوله از **RemixIcon** به‌صورت محلی داخل افزونه قرار دارند (بدون CDN خارجی و بدون ایموجی)، با پشتیبانی کامل از زبان فارسی RTL، تاریخ شمسی و زبان انگلیسی LTR.
- **آماده عرضه در راستچین و ژاکت**: کدنویسی تمیز شی‌گرا، لایه ماژولار لایسنس (`unrestricted` / `rightchin` / `zhaket`) و ذخیره‌سازی محافظت‌شده فایل‌های بکاپ.

برای مطالعه راهنمای مفصل فارسی، فایل [README.fa.md](README.fa.md) را ببینید.

### سازنده و پشتیبانی

توسعه‌یافته توسط **شایان نماینده** — وب‌سایت: [devshayan.ir](https://devshayan.ir)  
گیت‌هاب: [github.com/roseshayan/postvault](https://github.com/roseshayan/postvault)

### مجوز انتشار

تحت مجوز `GPL-2.0-or-later`. فونت Vazirmatn تحت مجوز `SIL OFL 1.1` و فونت آیکون RemixIcon تحت مجوز `Apache 2.0` توزیع شده‌اند.
