<?php
/**
 * Admin menu registration, asset enqueueing (strictly scoped to PostVault screen),
 * and view rendering.
 *
 * @package PostVault\Admin
 */

namespace PostVault\Admin;

use PostVault\I18n;
use PostVault\Plugin;
use PostVault\Security;

defined('ABSPATH') || exit;

final class AdminMenu
{
    public const PAGE_SLUG = 'postvault';

    /** @var Plugin */
    private $plugin;

    /** @var string */
    private $hook_suffix = '';

    public function __construct(Plugin $plugin)
    {
        $this->plugin = $plugin;
    }

    public function register_hooks(): void
    {
        add_action('admin_menu', [$this, 'add_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    public function add_menu(): void
    {
        $settings = get_option('postvault_settings', []);
        $brand = is_array($settings) && !empty($settings['white_label_name'])
            ? (string) $settings['white_label_name']
            : __('PostVault', 'postvault');

        $svg_icon = 'data:image/svg+xml;base64,' . base64_encode(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none">'
            . '<path d="M4 5.5A2.5 2.5 0 0 1 6.5 3h7L20 9.5v9A2.5 2.5 0 0 1 17.5 21h-11A2.5 2.5 0 0 1 4 18.5v-13Z" stroke="#a7f3d0" stroke-width="1.8" stroke-linejoin="round"/>'
            . '<path d="M13 3v6h6" stroke="#a7f3d0" stroke-width="1.8" stroke-linejoin="round"/>'
            . '<path d="M12 17v-5m0 0-2.5 2.5M12 12l2.5 2.5" stroke="#a7f3d0" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>'
            . '</svg>'
        );

        $this->hook_suffix = (string) add_menu_page(
            $brand,
            $brand,
            Security::capability(),
            self::PAGE_SLUG,
            [$this, 'render_page'],
            $svg_icon,
            58
        );
    }

    public function enqueue_assets(string $hook): void
    {
        if ($hook !== $this->hook_suffix) {
            return;
        }

        $ver = POSTVAULT_VERSION;

        wp_enqueue_style(
            'postvault-icons',
            POSTVAULT_URL . 'assets/css/icons-scoped.css',
            [],
            $ver
        );

        wp_enqueue_style(
            'postvault-admin',
            POSTVAULT_URL . 'assets/css/admin.css',
            ['postvault-icons'],
            $ver
        );

        wp_enqueue_script(
            'postvault-admin',
            POSTVAULT_URL . 'assets/js/admin.js',
            [],
            $ver,
            true
        );

        $download_url = admin_url('admin-post.php');
        $settings = get_option('postvault_settings', []);
        $is_rtl = I18n::is_rtl();

        wp_localize_script('postvault-admin', 'PostVaultConfig', [
            'ajaxUrl'      => admin_url('admin-ajax.php'),
            'downloadUrl'  => $download_url,
            'nonce'        => wp_create_nonce(Security::NONCE_ACTION),
            'downloadNonce'=> wp_create_nonce(Security::NONCE_DOWNLOAD_ACTION),
            'isRtl'        => $is_rtl,
            'locale'       => I18n::active_locale(),
            'version'      => POSTVAULT_VERSION,
            'defaultBatch' => is_array($settings) ? (int) ($settings['default_batch_size'] ?? 25) : 25,
            'i18n'         => [
                'confirmDeleteArchive' => __('Delete this backup archive permanently?', 'postvault'),
                'confirmDeleteSchedule'=> __('Delete this scheduled backup profile?', 'postvault'),
                'confirmClearLogs'     => __('Clear selected log entries?', 'postvault'),
                'runningDryRun'        => __('Scanning content and auditing media...', 'postvault'),
                'dryRunComplete'       => __('Dry-run audit completed.', 'postvault'),
                'startingExport'       => __('Initializing export job...', 'postvault'),
                'jobPaused'            => __('Job paused.', 'postvault'),
                'jobResumed'           => __('Job resumed.', 'postvault'),
                'jobCancelled'         => __('Job cancelled.', 'postvault'),
                'jobCompleted'         => __('Backup archive is ready for download.', 'postvault'),
                'jobFailed'            => __('Export failed. Check logs for details.', 'postvault'),
                'copied'               => __('Copied to clipboard.', 'postvault'),
                'verifying'            => __('Verifying SHA-256 checksums...', 'postvault'),
                'verifyOk'             => __('Integrity verified: all files match SHA-256 checksums.', 'postvault'),
                'verifyFail'           => __('Integrity check failed!', 'postvault'),
                'saved'                => __('Settings saved successfully.', 'postvault'),
                'errorGeneric'         => __('Request failed. Please try again.', 'postvault'),
                'download'             => __('Download', 'postvault'),
                'noArchives'           => __('No backup archives found yet.', 'postvault'),
                'noIssues'             => __('No missing media issues detected.', 'postvault'),
                'sampledNotice'        => __('Preview sampled first batch of matching items for speed.', 'postvault'),
            ],
        ]);
    }

    public function render_page(): void
    {
        if (!Security::can_manage()) {
            wp_die(esc_html__('You do not have permission to access this page.', 'postvault'));
        }

        try {
            $active_tab = isset($_GET['tab']) ? sanitize_key((string) $_GET['tab']) : 'dashboard';
            $allowed_tabs = ['dashboard', 'export', 'archives', 'schedules', 'logs', 'importer', 'settings'];
            if (!in_array($active_tab, $allowed_tabs, true)) {
                $active_tab = 'dashboard';
            }

            $plugin = $this->plugin;
            $plugin->storage()->ensure_directories();
            $is_rtl = I18n::is_rtl();
            $raw_settings = get_option('postvault_settings', []);
            $settings = wp_parse_args(
                is_array($raw_settings) ? $raw_settings : [],
                \PostVault\Installer::default_settings()
            );
            $stats = $plugin->db()->get_dashboard_stats();
            $diagnostics = $plugin->diagnostics()->run();
            $post_types = $plugin->diagnostics()->available_post_types();
            $categories = $plugin->diagnostics()->available_categories();
            $authors = $plugin->diagnostics()->available_authors();
            $archives = $plugin->archives()->list_archives('', 50);
            $schedules = $plugin->db()->list_schedules();
            $logs = $plugin->db()->list_logs(['limit' => 100]);
            $license = $plugin->license()->status();
            $active_jobs = $plugin->db()->list_jobs(['status' => 'paused', 'mode' => 'export', 'limit' => 5]);
            $running_jobs = $plugin->db()->list_jobs(['status' => 'running', 'mode' => 'export', 'limit' => 5]);
            $resumable_jobs = array_merge($running_jobs, $active_jobs);

            $brand_name = !empty($settings['white_label_name']) ? (string) $settings['white_label_name'] : __('PostVault', 'postvault');
            $storage_usage = $plugin->storage()->directory_size($plugin->storage()->archives_dir());

            include POSTVAULT_DIR . 'templates/admin/layout.php';
        } catch (\Throwable $e) {
            error_log(sprintf('[PostVault] Admin render error: %s in %s:%d', $e->getMessage(), $e->getFile(), $e->getLine()));
            echo '<div class="wrap"><div class="notice notice-error"><p><strong>PostVault Error:</strong> '
                . esc_html($e->getMessage())
                . ' <br><code>'
                . esc_html(basename($e->getFile()) . ':' . $e->getLine())
                . '</code></p></div></div>';
        }
    }
}
