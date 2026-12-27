<?php
/**
 * System diagnostics & health inspector for PostVault dashboard.
 *
 * @package PostVault
 */

namespace PostVault;

defined('ABSPATH') || exit;

final class Diagnostics
{
    /** @var Storage */
    private $storage;

    public function __construct(Storage $storage)
    {
        $this->storage = $storage;
    }

    /**
     * Collect structured server/WordPress environment checks.
     *
     * @return array<int,array<string,mixed>>
     */
    public function run(): array
    {
        $storage_dir = $this->storage->base_dir();
        $uploads_writable = is_dir($storage_dir) ? wp_is_writable($storage_dir) : wp_is_writable(dirname($storage_dir));
        $free_space = @disk_free_space(is_dir($storage_dir) ? $storage_dir : ABSPATH);
        $memory_limit = (string) ini_get('memory_limit');
        $memory_bytes = self::parse_size($memory_limit);
        $max_exec = (int) ini_get('max_execution_time');
        $cron_disabled = defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;

        return [
            [
                'key'    => 'php_version',
                'label'  => __('PHP Version', 'postvault'),
                'value'  => PHP_VERSION,
                'status' => version_compare(PHP_VERSION, POSTVAULT_MIN_PHP, '>=') ? 'ok' : 'error',
                'hint'   => __('Recommended: PHP 8.0 or higher', 'postvault'),
            ],
            [
                'key'    => 'zip_archive',
                'label'  => __('ZipArchive Extension', 'postvault'),
                'value'  => class_exists('ZipArchive') ? __('Enabled', 'postvault') : __('Missing', 'postvault'),
                'status' => class_exists('ZipArchive') ? 'ok' : 'error',
                'hint'   => __('Required to build export ZIP packages', 'postvault'),
            ],
            [
                'key'    => 'dom_xml',
                'label'  => __('DOM & XML Extensions', 'postvault'),
                'value'  => (class_exists('DOMDocument') && function_exists('xml_parser_create')) ? __('Enabled', 'postvault') : __('Missing', 'postvault'),
                'status' => (class_exists('DOMDocument') && function_exists('xml_parser_create')) ? 'ok' : 'warning',
                'hint'   => __('Used for HTML parsing and WXR XML output', 'postvault'),
            ],
            [
                'key'    => 'mbstring',
                'label'  => __('Multibyte String (mbstring)', 'postvault'),
                'value'  => extension_loaded('mbstring') ? __('Enabled', 'postvault') : __('Missing', 'postvault'),
                'status' => extension_loaded('mbstring') ? 'ok' : 'warning',
                'hint'   => __('Ensures safe UTF-8 handling for Persian content', 'postvault'),
            ],
            [
                'key'    => 'storage_writable',
                'label'  => __('Backup Storage Writable', 'postvault'),
                'value'  => $uploads_writable ? __('Writable', 'postvault') : __('Not Writable', 'postvault'),
                'status' => $uploads_writable ? 'ok' : 'error',
                'hint'   => basename($storage_dir),
            ],
            [
                'key'    => 'disk_free',
                'label'  => __('Free Disk Space', 'postvault'),
                'value'  => $free_space !== false ? Jalali::format_bytes((int) $free_space) : __('Unknown', 'postvault'),
                'status' => ($free_space === false || $free_space > 500 * 1024 * 1024) ? 'ok' : ($free_space > 100 * 1024 * 1024 ? 'warning' : 'error'),
                'hint'   => __('At least 500 MB recommended', 'postvault'),
            ],
            [
                'key'    => 'memory_limit',
                'label'  => __('PHP Memory Limit', 'postvault'),
                'value'  => $memory_limit !== '' ? $memory_limit : __('Unlimited', 'postvault'),
                'status' => ($memory_bytes <= 0 || $memory_bytes >= 128 * 1024 * 1024) ? 'ok' : 'warning',
                'hint'   => __('Chunked processing minimizes memory usage', 'postvault'),
            ],
            [
                'key'    => 'max_execution',
                'label'  => __('Max Execution Time', 'postvault'),
                'value'  => $max_exec === 0 ? __('Unlimited', 'postvault') : $max_exec . 's',
                'status' => ($max_exec === 0 || $max_exec >= 30) ? 'ok' : 'warning',
                'hint'   => __('Batch AJAX queue prevents timeouts', 'postvault'),
            ],
            [
                'key'    => 'wp_cron',
                'label'  => __('WP-Cron Scheduler', 'postvault'),
                'value'  => $cron_disabled ? __('Disabled', 'postvault') : __('Active', 'postvault'),
                'status' => $cron_disabled ? 'warning' : 'ok',
                'hint'   => $cron_disabled ? __('Configure a server cron pointing to wp-cron.php', 'postvault') : __('Ready for automated backups', 'postvault'),
            ],
        ];
    }

    /**
     * Parse php.ini shorthand size strings (e.g. "256M", "1G") into bytes.
     */
    public static function parse_size(string $val): int
    {
        $val = trim($val);
        if ($val === '' || $val === '-1') {
            return -1;
        }
        $unit = strtolower(substr($val, -1));
        $num = (float) $val;
        if ($unit === 'g') {
            return (int) ($num * 1024 * 1024 * 1024);
        }
        if ($unit === 'm') {
            return (int) ($num * 1024 * 1024);
        }
        if ($unit === 'k') {
            return (int) ($num * 1024);
        }
        return (int) $num;
    }

    /**
     * Return available post types suitable for content backup.
     *
     * @return array<int,array<string,mixed>>
     */
    public function available_post_types(): array
    {
        $types = get_post_types(['show_ui' => true], 'objects');
        $result = [];
        $excluded = ['attachment', 'revision', 'nav_menu_item', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation', 'wp_global_styles', 'wp_font_family', 'wp_font_face'];

        foreach ($types as $slug => $obj) {
            if (in_array($slug, $excluded, true)) {
                continue;
            }
            $counts = wp_count_posts($slug);
            $publish = (int) ($counts->publish ?? 0);
            $draft = (int) ($counts->draft ?? 0);
            $total = $publish + $draft + (int) ($counts->pending ?? 0) + (int) ($counts->private ?? 0) + (int) ($counts->future ?? 0);

            $result[] = [
                'slug'    => $slug,
                'label'   => $obj->labels->name ?? $slug,
                'publish' => $publish,
                'draft'   => $draft,
                'total'   => $total,
                'builtin' => in_array($slug, ['post', 'page'], true),
            ];
        }

        return $result;
    }

    /**
     * Return categories/terms across public taxonomies for filtering.
     *
     * @return array<int,array<string,mixed>>
     */
    public function available_categories(): array
    {
        if (!taxonomy_exists('category')) {
            return [];
        }
        $terms = get_terms([
            'taxonomy'   => 'category',
            'hide_empty' => false,
            'number'     => 200,
        ]);
        if (is_wp_error($terms) || !is_array($terms)) {
            return [];
        }
        $out = [];
        foreach ($terms as $term) {
            $out[] = [
                'id'    => (int) $term->term_id,
                'name'  => (string) $term->name,
                'slug'  => (string) $term->slug,
                'count' => (int) $term->count,
            ];
        }
        return $out;
    }

    /**
     * Return authors who can write posts.
     *
     * @return array<int,array<string,mixed>>
     */
    public function available_authors(): array
    {
        $users = get_users([
            'fields'  => ['ID', 'display_name', 'user_login'],
            'number'  => 100,
            'orderby' => 'display_name',
        ]);
        if (!is_array($users)) {
            return [];
        }
        $out = [];
        foreach ($users as $user) {
            $out[] = [
                'id'    => (int) $user->ID,
                'name'  => (string) ($user->display_name ?: $user->user_login),
                'login' => (string) $user->user_login,
            ];
        }
        return $out;
    }
}
