# PostVault (پُست‌والت)

Commercial WordPress Content Backup & Custom PHP Migration Plugin (v1.0.0) — built for Iranian marketplaces (Rightchin / Zhaket) and custom PHP migrations.

## Highlights

- **Smart Content & Media Extraction**: Backs up posts, pages, and auto-discovered custom post types along with featured images, inline `<img>` tags (`src`, `data-src`, `data-lazy-src`, `data-original`), `srcset` / `<picture>`, `[gallery]` shortcodes, Gutenberg blocks (`core/image`, `core/gallery`, `core/cover`, `core/media-text`), WooCommerce product galleries, ACF image/gallery fields, inline CSS `background-image: url(...)`, and optional linked files (PDF/images).
- **URL Rewriting & Folder Layouts**: Rewrites image URLs in HTML, `srcset`, CSS, and Markdown to a custom base URL or `{{MEDIA_BASE}}/` placeholder, organizing media by `YYYY/MM`, flat, or `{post-slug}/`.
- **Multi-Format Migration Bundle**: Exports any combination of `JSON` (with JSON Schema + optional chunking & per-post files), `SQL` (`utf8mb4` InnoDB schema + data), `CSV` (UTF-8 BOM Excel-safe with formula-injection protection), `HTML`, `Markdown` (YAML frontmatter), and `WXR` XML.
- **Standalone PHP Importer SDK**: Bundled inside every archive under `importer/` (`PostVaultImporter.php`, `import-cli.php`, `example-custom-site.php`) with zero WordPress or Composer dependencies.
- **Resumable Batch Engine**: Chunked AJAX queue (`scan` -> `extract_posts` -> `copy_media` -> `finalize_exports` -> `package_zip`) with pause, resume, cancel, SHA-256 binary deduplication, and integrity verification.
- **Dry-Run Auditor**: Preview matching counts, estimated archive size, missing/broken local images, external image URLs, and a sample JSON payload before creating any ZIP.
- **WP-Cron Schedules & Retention**: Automated recurring backups, keep-last-N / max-age pruning, temp cleanup, and email alerts.
- **Marketplace Ready**: Bundled `Vazirmatn` font & scoped `RemixIcon` subset (zero external CDNs, zero emojis), complete `fa_IR` RTL and `en_US` LTR localization, Jalali date support, hardened protected storage (`.htaccess`, `web.config`, `index.php`), and modular license adapters for Rightchin and Zhaket.

## Local Development & Scripts

```bash
# Run standalone unit tests
php tests/test-unit.php

# Compile .po translations into .mo and .l10n.php
php scripts/compile-translations.php

# Build clean marketplace release ZIP (dist/postvault-1.0.0.zip)
php scripts/build-release.php
```
