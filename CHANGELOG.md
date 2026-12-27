# Changelog

## 1.0.0 (2026-12-27)
- Initial commercial release of **PostVault (پُست‌والت)**.
- Added chunked resumable export queue (`scan`, `extract_posts`, `copy_media`, `finalize_exports`, `package_zip`).
- Added smart media extraction (featured, inline `img`, lazy attributes, `srcset`, `<picture>`, `[gallery]`, Gutenberg blocks, WooCommerce galleries, ACF image/gallery, CSS `background-image`, optional linked files, SSRF-protected external fetcher).
- Added URL rewriting engine with `date`, `flat`, and `slug` layouts plus SHA-256 deduplication and collision correction pass.
- Added multi-format exporters: JSON (with JSON Schema + optional chunking & per-post files), SQL (`utf8mb4`), CSV (UTF-8 BOM + formula-injection protection), HTML, Markdown (YAML frontmatter), WXR 1.2 XML.
- Added standalone zero-dependency `ImporterKit` (`PostVaultImporter.php`, `import-cli.php`, `example-custom-site.php`).
- Added Dry-Run preview & broken media audit with sample JSON inspection.
- Added WP-Cron automated backup schedules with retention policies and email alerts.
- Added hardened backup storage, Zip Slip guards, nonce/capability verification, and authenticated streaming downloads.
- Added modular marketplace license adapters (`unrestricted`, `rightchin`, `zhaket`).
- Bundled offline `Vazirmatn` Persian font and scoped `RemixIcon` font icon subset (zero external CDNs, zero emojis).
- Added full `fa_IR` Persian translations (`.po`, `.mo`, `.l10n.php`) and pure-PHP Jalali date formatter.
