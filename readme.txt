=== PostVault - Content Backup & PHP Migration ===
Contributors: postvaultstudio
Tags: backup, export, migration, php, json, sql, markdown, media, rtl, jalali
Requires at least: 5.8
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Commercial WordPress content backup and custom PHP migration suite with smart media extraction, multi-format export bundles, and a standalone PHP Importer SDK.

== Description ==

PostVault extracts your WordPress articles, pages, custom post types, taxonomies, safe author profiles, threaded comments, Yoast SEO / Rank Math metadata, ACF custom fields, featured images, and in-content images into clean, verified ZIP archives ready for custom PHP websites.

* Multi-format exports: JSON, SQL (utf8mb4), CSV (UTF-8 BOM), HTML, Markdown, WXR XML.
* Smart media engine: featured images, inline img, lazy attributes, srcset, galleries, Gutenberg blocks, WooCommerce galleries, CSS background-image, optional linked PDFs/media, and SSRF-safe external downloader.
* SHA-256 deduplication and manifest integrity verification.
* Standalone zero-dependency PHP Importer SDK (PDO MySQL/SQLite + CLI).
* Resumable chunked AJAX export queue with Pause, Resume, Cancel, and Dry-Run preview.
* Automated WP-Cron scheduling with retention pruning.
* 100% offline bundled Vazirmatn font and RemixIcon font icons (no emojis, no external CDNs).
* Full RTL Persian (`fa_IR`) with Jalali dates and LTR English (`en_US`) support.

== Changelog ==

= 1.0.0 =
* Initial commercial release.
