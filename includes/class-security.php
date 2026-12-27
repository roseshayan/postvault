<?php
/**
 * Security utilities: capability checks, path traversal/Zip-Slip guards,
 * SSRF validation, CSV neutralization, and export option sanitization.
 *
 * @package PostVault
 */

namespace PostVault;

defined('ABSPATH') || exit;

final class Security
{
    public const NONCE_ACTION = 'postvault_admin_action';
    public const NONCE_DOWNLOAD_ACTION = 'postvault_download_action';

    /**
     * Required capability to access PostVault screens and actions.
     */
    public static function capability(): string
    {
        $cap = function_exists('apply_filters')
            ? apply_filters('postvault_capability', 'manage_options')
            : 'manage_options';

        return is_string($cap) && $cap !== '' ? $cap : 'manage_options';
    }

    /**
     * Check whether current user is allowed to manage PostVault.
     */
    public static function can_manage(): bool
    {
        return current_user_can(self::capability());
    }

    /**
     * Enforce admin AJAX authorization (capability + nonce).
     */
    public static function verify_ajax(string $nonce_field = 'nonce'): void
    {
        if (!self::can_manage()) {
            wp_send_json_error([
                'message' => __('You do not have permission to perform this action.', 'postvault'),
                'code'    => 'forbidden',
            ], 403);
        }

        if (!check_ajax_referer(self::NONCE_ACTION, $nonce_field, false)) {
            wp_send_json_error([
                'message' => __('Security token expired or invalid. Please reload the page.', 'postvault'),
                'code'    => 'invalid_nonce',
            ], 403);
        }
    }

    /**
     * Verify that a target path resides strictly inside a base directory.
     */
    public static function is_path_within(string $target, string $base_dir): bool
    {
        $real_base = realpath($base_dir);
        if ($real_base === false) {
            return false;
        }

        $normalized_base = self::normalize_slash(rtrim($real_base, "\\/")) . '/';
        $real_target = realpath($target);

        if ($real_target !== false) {
            $normalized_target = self::normalize_slash($real_target);
            return strpos($normalized_target, $normalized_base) === 0
                || rtrim($normalized_target, '/') . '/' === $normalized_base;
        }

        // For non-existent destination paths, validate parent and reject traversal tokens.
        $clean = self::normalize_slash($target);
        if (strpos($clean, "\0") !== false || preg_match('#(^|/)\.\.(/|$)#', $clean)) {
            return false;
        }

        return strpos($clean, $normalized_base) === 0;
    }

    /**
     * Sanitize a relative archive entry path to prevent Zip Slip attacks.
     */
    public static function sanitize_archive_path(string $relative_path): string
    {
        $path = str_replace(["\0", '\\'], ['', '/'], $relative_path);
        $path = preg_replace('#^[a-zA-Z]:#', '', $path);
        $path = ltrim((string) $path, '/');

        $segments = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                continue;
            }
            $part = preg_replace('/[\x00-\x1F\x7F:*?"<>|]/', '-', $part);
            $part = trim((string) $part, " .");
            if ($part !== '') {
                $segments[] = $part;
            }
        }

        return implode('/', $segments);
    }

    /**
     * Sanitize a filename safely while preserving extension and readability.
     */
    public static function sanitize_filename(string $filename, string $fallback = 'file'): string
    {
        $filename = str_replace(["\0", '\\', '/'], '', $filename);
        $filename = preg_replace('/[\x00-\x1F\x7F:*?"<>|]+/', '-', $filename);
        $filename = preg_replace('/\s+/', '-', trim((string) $filename));
        $filename = trim((string) $filename, '.-_');

        if ($filename === '' || $filename === '.' || $filename === '..') {
            return $fallback;
        }

        // Avoid executable double extensions in exported media folders.
        $dangerous = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'htaccess', 'htpasswd', 'sh', 'cgi', 'pl', 'exe', 'bat'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if ($ext !== '' && in_array($ext, $dangerous, true)) {
            $filename .= '.txt';
        }

        if (strlen($filename) > 160) {
            $base = pathinfo($filename, PATHINFO_FILENAME);
            $suffix = $ext !== '' ? '.' . $ext : '';
            $filename = substr($base, 0, max(1, 160 - strlen($suffix))) . $suffix;
        }

        return $filename;
    }

    /**
     * Validate a remote URL against SSRF vectors before fetching external media.
     */
    public static function validate_remote_url(string $url): array
    {
        $url = trim($url);
        if ($url === '' || strpos($url, "\0") !== false) {
            return ['ok' => false, 'reason' => 'Empty or malformed URL'];
        }

        $parts = wp_parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return ['ok' => false, 'reason' => 'Invalid URL structure'];
        }

        $scheme = strtolower($parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return ['ok' => false, 'reason' => 'Unsupported URL scheme: ' . $scheme];
        }

        if (!empty($parts['user']) || !empty($parts['pass'])) {
            return ['ok' => false, 'reason' => 'Embedded URL credentials are not allowed'];
        }

        $host = strtolower(trim($parts['host'], '[]'));
        if ($host === 'localhost' || substr($host, -6) === '.local' || substr($host, -9) === '.internal') {
            return ['ok' => false, 'reason' => 'Local hostnames are blocked'];
        }

        $ips = self::resolve_host_ips($host);
        if (empty($ips)) {
            return ['ok' => false, 'reason' => 'Unable to resolve hostname'];
        }

        foreach ($ips as $ip) {
            if (!self::is_public_ip($ip)) {
                return ['ok' => false, 'reason' => 'Private or reserved IP blocked: ' . $ip];
            }
        }

        return ['ok' => true, 'reason' => '', 'host' => $host, 'ips' => $ips];
    }

    /**
     * Check whether an IPv4 or IPv6 address is globally routable (public).
     */
    public static function is_public_ip(string $ip): bool
    {
        $valid = filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        );

        if ($valid === false) {
            return false;
        }

        // Explicitly reject IPv4-mapped IPv6 loopback/private addresses.
        if (strpos($ip, '::ffff:') === 0) {
            $mapped = substr($ip, 7);
            return self::is_public_ip($mapped);
        }

        return true;
    }

    /**
     * Resolve IPv4 and IPv6 addresses for a host or return literal IP.
     *
     * @return string[]
     */
    private static function resolve_host_ips(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        $ips = [];
        $v4 = @gethostbynamel($host);
        if (is_array($v4)) {
            $ips = array_merge($ips, $v4);
        }

        if (function_exists('dns_get_record') && defined('DNS_AAAA')) {
            $records = @dns_get_record($host, DNS_AAAA);
            if (is_array($records)) {
                foreach ($records as $record) {
                    if (!empty($record['ipv6'])) {
                        $ips[] = (string) $record['ipv6'];
                    }
                }
            }
        }

        return array_values(array_unique($ips));
    }

    /**
     * Neutralize spreadsheet formula injection for CSV cells.
     */
    public static function safe_csv_cell($value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_array($value) || is_object($value)) {
            $str = (string) wp_json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            $str = (string) $value;
        }

        if ($str !== '' && strpos("=+-@\t\r", $str[0]) !== false) {
            return "'" . $str;
        }

        return $str;
    }

    /**
     * Sanitize and normalize export job configuration options.
     *
     * @param array<string,mixed> $raw
     * @return array<string,mixed>
     */
    public static function sanitize_export_options(array $raw): array
    {
        $allowed_statuses = ['publish', 'draft', 'pending', 'private', 'future'];
        $allowed_layouts  = ['date', 'flat', 'slug'];
        $allowed_formats  = ['json', 'sql', 'csv', 'html', 'markdown', 'wxr'];
        $allowed_preferred = ['original', 'referenced', 'both'];

        $post_types = [];
        if (!empty($raw['post_types']) && is_array($raw['post_types'])) {
            foreach ($raw['post_types'] as $pt) {
                $slug = sanitize_key((string) $pt);
                if ($slug !== '' && $slug !== 'attachment' && $slug !== 'revision') {
                    $post_types[] = $slug;
                }
            }
        }
        if (empty($post_types)) {
            $post_types = ['post'];
        }
        $post_types = array_values(array_unique($post_types));

        $statuses = [];
        if (!empty($raw['post_statuses']) && is_array($raw['post_statuses'])) {
            foreach ($raw['post_statuses'] as $st) {
                $st = sanitize_key((string) $st);
                if (in_array($st, $allowed_statuses, true)) {
                    $statuses[] = $st;
                }
            }
        }
        if (empty($statuses)) {
            $statuses = ['publish'];
        }

        $formats = [];
        if (!empty($raw['formats']) && is_array($raw['formats'])) {
            foreach ($raw['formats'] as $fmt) {
                $fmt = sanitize_key((string) $fmt);
                if (in_array($fmt, $allowed_formats, true)) {
                    $formats[] = $fmt;
                }
            }
        }
        if (empty($formats)) {
            $formats = ['json'];
        }

        $media_layout = isset($raw['media_layout']) ? sanitize_key((string) $raw['media_layout']) : 'date';
        if (!in_array($media_layout, $allowed_layouts, true)) {
            $media_layout = 'date';
        }

        $media_preferred = isset($raw['media_variant_mode']) ? sanitize_key((string) $raw['media_variant_mode']) : 'referenced';
        if (!in_array($media_preferred, $allowed_preferred, true)) {
            $media_preferred = 'referenced';
        }

        $rewrite_base = isset($raw['rewrite_media_base']) ? trim((string) $raw['rewrite_media_base']) : '/media/';
        $rewrite_base = str_replace(["\0", "\r", "\n"], '', $rewrite_base);
        if ($rewrite_base === '') {
            $rewrite_base = '/media/';
        }
        if (strpos($rewrite_base, '{{MEDIA_BASE}}') === false) {
            $rewrite_base = rtrim($rewrite_base, '/') . '/';
        }

        $categories = [];
        if (!empty($raw['category_ids']) && is_array($raw['category_ids'])) {
            $categories = array_values(array_filter(array_map('absint', $raw['category_ids'])));
        } elseif (!empty($raw['category_ids']) && is_string($raw['category_ids'])) {
            $categories = array_values(array_filter(array_map('absint', explode(',', $raw['category_ids']))));
        }

        $authors = [];
        if (!empty($raw['author_ids']) && is_array($raw['author_ids'])) {
            $authors = array_values(array_filter(array_map('absint', $raw['author_ids'])));
        }

        $include_ids = [];
        if (!empty($raw['include_ids'])) {
            $list = is_array($raw['include_ids']) ? $raw['include_ids'] : explode(',', (string) $raw['include_ids']);
            $include_ids = array_values(array_filter(array_map('absint', $list)));
        }

        $exclude_ids = [];
        if (!empty($raw['exclude_ids'])) {
            $list = is_array($raw['exclude_ids']) ? $raw['exclude_ids'] : explode(',', (string) $raw['exclude_ids']);
            $exclude_ids = array_values(array_filter(array_map('absint', $list)));
        }

        $date_from = isset($raw['date_from']) ? sanitize_text_field((string) $raw['date_from']) : '';
        if ($date_from !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from)) {
            $date_from = '';
        }
        $date_to = isset($raw['date_to']) ? sanitize_text_field((string) $raw['date_to']) : '';
        if ($date_to !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to)) {
            $date_to = '';
        }

        $batch_size = isset($raw['batch_size']) ? absint($raw['batch_size']) : 25;
        $batch_size = max(5, min(200, $batch_size));

        $media_batch_size = isset($raw['media_batch_size']) ? absint($raw['media_batch_size']) : 20;
        $media_batch_size = max(5, min(100, $media_batch_size));

        $json_chunk_size = isset($raw['json_chunk_size']) ? absint($raw['json_chunk_size']) : 0;
        $json_chunk_size = $json_chunk_size > 0 ? max(50, min(5000, $json_chunk_size)) : 0;

        $max_remote_mb = isset($raw['max_remote_mb']) ? absint($raw['max_remote_mb']) : 15;
        $max_remote_mb = max(1, min(100, $max_remote_mb));

        $label = isset($raw['label']) ? sanitize_text_field((string) $raw['label']) : '';
        if (strlen($label) > 120) {
            $label = substr($label, 0, 120);
        }

        $comment_scope = isset($raw['comment_scope']) ? sanitize_key((string) $raw['comment_scope']) : 'approved';
        if (!in_array($comment_scope, ['approved', 'all_non_spam'], true)) {
            $comment_scope = 'approved';
        }

        return [
            'label'                  => $label,
            'post_types'             => $post_types,
            'post_statuses'          => array_values(array_unique($statuses)),
            'date_from'              => $date_from,
            'date_to'                => $date_to,
            'category_ids'           => $categories,
            'author_ids'             => $authors,
            'include_ids'            => $include_ids,
            'exclude_ids'            => $exclude_ids,
            'search'                 => isset($raw['search']) ? sanitize_text_field((string) $raw['search']) : '',
            'include_taxonomies'     => !isset($raw['include_taxonomies']) || !empty($raw['include_taxonomies']),
            'include_authors'        => !isset($raw['include_authors']) || !empty($raw['include_authors']),
            'include_author_email'   => !empty($raw['include_author_email']),
            'include_comments'       => !empty($raw['include_comments']),
            'comment_scope'          => $comment_scope,
            'include_seo'            => !isset($raw['include_seo']) || !empty($raw['include_seo']),
            'include_meta'           => !empty($raw['include_meta']),
            'include_acf'            => !empty($raw['include_acf']),
            'include_media'          => !isset($raw['include_media']) || !empty($raw['include_media']),
            'extract_featured'       => !isset($raw['extract_featured']) || !empty($raw['extract_featured']),
            'extract_content_images' => !isset($raw['extract_content_images']) || !empty($raw['extract_content_images']),
            'extract_srcset'         => !isset($raw['extract_srcset']) || !empty($raw['extract_srcset']),
            'extract_galleries'      => !isset($raw['extract_galleries']) || !empty($raw['extract_galleries']),
            'extract_css_bg'         => !isset($raw['extract_css_bg']) || !empty($raw['extract_css_bg']),
            'extract_linked_media'   => !empty($raw['extract_linked_media']),
            'download_external'      => !empty($raw['download_external']),
            'max_remote_mb'          => $max_remote_mb,
            'media_layout'           => $media_layout,
            'media_variant_mode'     => $media_preferred,
            'rewrite_urls'           => !isset($raw['rewrite_urls']) || !empty($raw['rewrite_urls']),
            'rewrite_media_base'     => $rewrite_base,
            'formats'                => array_values(array_unique($formats)),
            'include_per_post_json'  => !empty($raw['include_per_post_json']),
            'include_importer_kit'   => !isset($raw['include_importer_kit']) || !empty($raw['include_importer_kit']),
            'keep_original_content'  => !isset($raw['keep_original_content']) || !empty($raw['keep_original_content']),
            'json_chunk_size'        => $json_chunk_size,
            'batch_size'             => $batch_size,
            'media_batch_size'       => $media_batch_size,
            'sql_table_prefix'       => isset($raw['sql_table_prefix']) ? self::sanitize_sql_prefix((string) $raw['sql_table_prefix']) : 'pv_',
            'zip_compression'        => isset($raw['zip_compression']) && in_array((string) $raw['zip_compression'], ['store', 'deflate'], true) ? (string) $raw['zip_compression'] : 'deflate',
        ];
    }

    /**
     * Sanitize SQL table prefix for exported schema.sql and data.sql.
     */
    public static function sanitize_sql_prefix(string $prefix): string
    {
        $prefix = trim($prefix);
        if ($prefix === '' || strlen($prefix) > 24 || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/', $prefix)) {
            return 'pv_';
        }
        return $prefix;
    }

    /**
     * Normalize Windows backslashes to forward slashes.
     */
    public static function normalize_slash(string $path): string
    {
        return str_replace('\\', '/', $path);
    }

    /**
     * Strip sensitive internal post meta keys from exported custom fields.
     */
    public static function is_excluded_meta_key(string $key): bool
    {
        $exact = [
            '_edit_lock',
            '_edit_last',
            '_wp_old_slug',
            '_wp_old_date',
            '_encloseme',
            '_pingme',
            '_oembed_time',
            'session_tokens',
        ];
        if (in_array($key, $exact, true)) {
            return true;
        }

        if (strpos($key, '_oembed_') === 0 || strpos($key, '_transient_') === 0) {
            return true;
        }

        return false;
    }
}
