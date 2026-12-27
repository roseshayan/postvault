<?php
/**
 * Authenticated chunked download controller for backup ZIP archives and missing-media CSV reports.
 *
 * @package PostVault\Admin
 */

namespace PostVault\Admin;

use PostVault\Plugin;
use PostVault\Security;

defined('ABSPATH') || exit;

final class DownloadController
{
    /** @var Plugin */
    private $plugin;

    public function __construct(Plugin $plugin)
    {
        $this->plugin = $plugin;
    }

    public function register_hooks(): void
    {
        add_action('admin_post_postvault_download', [$this, 'handle_download']);
        add_action('admin_post_postvault_export_missing_csv', [$this, 'handle_missing_csv']);
    }

    public function handle_download(): void
    {
        if (!Security::can_manage()) {
            wp_die(esc_html__('Permission denied.', 'postvault'), 403);
        }
        check_admin_referer(Security::NONCE_DOWNLOAD_ACTION);

        $job_id = isset($_GET['job_id']) ? absint($_GET['job_id']) : 0;
        $job = $this->plugin->db()->get_job($job_id);
        if (!$job || empty($job['archive_filename'])) {
            wp_die(esc_html__('Backup archive not found.', 'postvault'), 404);
        }

        $path = $this->plugin->storage()->resolve_archive_path((string) $job['archive_filename']);
        if ($path === null || !is_file($path)) {
            wp_die(esc_html__('Archive file missing on server.', 'postvault'), 404);
        }

        $this->plugin->storage()->stream_download($path, (string) $job['archive_filename'], 'application/zip');
    }

    public function handle_missing_csv(): void
    {
        if (!Security::can_manage()) {
            wp_die(esc_html__('Permission denied.', 'postvault'), 403);
        }
        check_admin_referer(Security::NONCE_DOWNLOAD_ACTION);

        $job_id = isset($_GET['job_id']) ? absint($_GET['job_id']) : 0;
        $rows = $this->plugin->db()->get_all_media($job_id, 'missing');
        $skipped = $this->plugin->db()->get_all_media($job_id, 'skipped');
        $all = array_merge($rows, $skipped);

        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        nocache_headers();
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="postvault-missing-media-' . $job_id . '.csv"');
        header('X-Content-Type-Options: nosniff');

        $out = fopen('php://output', 'wb');
        if ($out) {
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['status', 'source_url', 'error_reason', 'referenced_by_post_ids'], ',', '"', '\\');
            foreach ($all as $m) {
                fputcsv($out, array_map([Security::class, 'safe_csv_cell'], [
                    (string) $m['status'],
                    (string) $m['source_url'],
                    (string) $m['error_reason'],
                    implode(', ', (array) ($m['referenced_by'] ?? [])),
                ]), ',', '"', '\\');
            }
            fclose($out);
        }
        exit;
    }
}
