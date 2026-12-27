# PostVault Architecture Overview

## Layered Structure

- `postvault.php`: Bootstrap, PHP version guard, autoloader registration, activation/deactivation hooks, `POSTVAULT_LICENSE_MODE`.
- `includes/class-autoloader.php`: PSR-4-style loader mapping `PostVault\*` classes to `class-*.php` / `interface-*.php`.
- `includes/class-database.php`: Prepared-query repository over four custom tables created via `dbDelta`:
  - `{$prefix}postvault_jobs`
  - `{$prefix}postvault_media_map`
  - `{$prefix}postvault_logs`
  - `{$prefix}postvault_schedules`
- `includes/class-storage.php`: Hardened archive & temp directory management (`.htaccess`, `web.config`, `index.php`), canonical path containment checks, chunked authenticated download streamer.
- `includes/class-security.php`: Capability checks (`postvault_capability` filter), nonce verification, Zip Slip sanitization, SSRF host/IP validator (per-hop redirect safe), CSV formula neutralization, export option sanitizer.
- `includes/class-media-extractor.php`: Multi-source media discovery (featured, DOM `<img>`, lazy attributes, `srcset`, `<picture>`, galleries, Gutenberg blocks, WC gallery, ACF fields, CSS `url()`, linked files) with local-disk resolution.
- `includes/class-media-fetcher.php`: Fast local copy + optional SSRF-safe HTTP download, SHA-256 binary deduplication, mime allowlist, dimensions detection.
- `includes/Export/*`: Writers for JSON, SQL, CSV, HTML, Markdown, WXR, HTML/JSON Report, SHA-256 Manifest, and incremental batched ZipArchive packager.
- `includes/Jobs/*`: Resumable 5-phase state machine (`JobRunner`), non-destructive auditor (`DryRun`), archive & retention manager (`ArchiveManager`).
- `includes/Cron/class-scheduler.php`: WP-Cron profiles, chunked background ticking, retention pruning, temp cleanup, email alerts.
- `includes/License/*`: Clean adapter pattern (`LicenseProvider`) supporting `unrestricted`, `rightchin`, and `zhaket` modes via API endpoint or WordPress filter hooks (`postvault_rightchin_verify`, `postvault_zhaket_verify`).
- `includes/ImporterKit/*`: Zero-dependency standalone PHP SDK embedded into every export ZIP.

## Security Guarantees

- No obfuscated code, `eval()`, `exec()`, or hidden remote endpoints.
- Direct file access blocked in every plugin file (`defined('ABSPATH') || exit;`).
- All admin endpoints enforce capability + nonce verification.
- Zero external CDN dependencies (Vazirmatn font and RemixIcon subset are bundled locally).
- CSS icon rules are strictly scoped under `.postvault-wrap`.
