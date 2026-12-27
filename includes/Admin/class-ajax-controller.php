<?php
/**
 * Authenticated, nonce-verified AJAX controller for PostVault admin operations.
 *
 * @package PostVault\Admin
 */

namespace PostVault\Admin;

use PostVault\Installer;
use PostVault\Plugin;
use PostVault\Security;

defined('ABSPATH') || exit;

final class AjaxController
{
    /** @var Plugin */
    private $plugin;

    public function __construct(Plugin $plugin)
    {
        $this->plugin = $plugin;
    }

    public function register_hooks(): void
    {
        $actions = [
            'dry_run',
            'start_job',
            'tick_job',
            'pause_job',
            'resume_job',
            'cancel_job',
            'verify_archive',
            'read_report',
            'delete_archive',
            'save_schedule',
            'delete_schedule',
            'run_schedule_now',
            'clear_logs',
            'filter_logs',
            'save_settings',
            'activate_license',
            'deactivate_license',
            'cleanup_tmp',
        ];

        foreach ($actions as $action) {
            add_action('wp_ajax_postvault_' . $action, [$this, 'handle_' . $action]);
        }
    }

    public function handle_dry_run(): void
    {
        Security::verify_ajax();
        $raw = $this->read_options_payload();
        $options = Security::sanitize_export_options($raw);
        $report = $this->plugin->dry_run()->analyze($options, 200);
        wp_send_json_success($report);
    }

    public function handle_start_job(): void
    {
        Security::verify_ajax();
        $raw = $this->read_options_payload();
        $options = Security::sanitize_export_options($raw);
        $job = $this->plugin->runner()->start_job($options, 'manual');
        $progress = $this->plugin->runner()->format_progress($job);
        wp_send_json_success($progress);
    }

    public function handle_tick_job(): void
    {
        Security::verify_ajax();
        $job_id = isset($_POST['job_id']) ? absint($_POST['job_id']) : 0;
        if ($job_id <= 0) {
            wp_send_json_error(['message' => __('Invalid job ID.', 'postvault')], 400);
        }
        $progress = $this->plugin->runner()->tick($job_id);
        if (!empty($progress['error'])) {
            wp_send_json_error($progress, 404);
        }
        wp_send_json_success($progress);
    }

    public function handle_pause_job(): void
    {
        Security::verify_ajax();
        $job_id = isset($_POST['job_id']) ? absint($_POST['job_id']) : 0;
        $this->plugin->runner()->pause_job($job_id);
        $job = $this->plugin->db()->get_job($job_id);
        wp_send_json_success($job ? $this->plugin->runner()->format_progress($job) : ['status' => 'paused']);
    }

    public function handle_resume_job(): void
    {
        Security::verify_ajax();
        $job_id = isset($_POST['job_id']) ? absint($_POST['job_id']) : 0;
        $this->plugin->runner()->resume_job($job_id);
        $job = $this->plugin->db()->get_job($job_id);
        wp_send_json_success($job ? $this->plugin->runner()->format_progress($job) : ['status' => 'running']);
    }

    public function handle_cancel_job(): void
    {
        Security::verify_ajax();
        $job_id = isset($_POST['job_id']) ? absint($_POST['job_id']) : 0;
        $this->plugin->runner()->cancel_job($job_id);
        wp_send_json_success(['status' => 'cancelled']);
    }

    public function handle_verify_archive(): void
    {
        Security::verify_ajax();
        $job_id = isset($_POST['job_id']) ? absint($_POST['job_id']) : 0;
        $result = $this->plugin->archives()->verify($job_id);
        wp_send_json_success($result);
    }

    public function handle_read_report(): void
    {
        Security::verify_ajax();
        $job_id = isset($_POST['job_id']) ? absint($_POST['job_id']) : 0;
        $report = $this->plugin->archives()->read_report($job_id);
        if ($report === null) {
            wp_send_json_error(['message' => __('Report not found inside archive.', 'postvault')], 404);
        }
        wp_send_json_success($report);
    }

    public function handle_delete_archive(): void
    {
        Security::verify_ajax();
        $job_id = isset($_POST['job_id']) ? absint($_POST['job_id']) : 0;
        $ok = $this->plugin->archives()->delete($job_id);
        if (!$ok) {
            wp_send_json_error(['message' => __('Archive could not be deleted.', 'postvault')], 400);
        }
        wp_send_json_success(['deleted' => true]);
    }

    public function handle_save_schedule(): void
    {
        Security::verify_ajax();
        $options_raw = $this->read_options_payload();
        $options = Security::sanitize_export_options($options_raw);

        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        $name = isset($_POST['name']) ? sanitize_text_field((string) wp_unslash($_POST['name'])) : __('Automated Backup', 'postvault');
        $recurrence = isset($_POST['recurrence']) ? sanitize_key((string) $_POST['recurrence']) : 'daily';
        $is_active = !empty($_POST['is_active']);
        $keep = isset($_POST['retention_keep']) ? absint($_POST['retention_keep']) : 5;
        $days = isset($_POST['retention_days']) ? absint($_POST['retention_days']) : 30;
        $email = isset($_POST['notify_email']) ? sanitize_email((string) wp_unslash($_POST['notify_email'])) : '';

        $saved_id = $this->plugin->db()->save_schedule([
            'id'             => $id,
            'name'           => $name,
            'recurrence'     => $recurrence,
            'is_active'      => $is_active,
            'retention_keep' => $keep,
            'retention_days' => $days,
            'notify_email'   => $email,
            'options'        => $options,
        ]);

        $this->plugin->scheduler()->sync_schedule($saved_id);
        $this->plugin->logger()->info(sprintf(__('Saved schedule #%d (%s).', 'postvault'), $saved_id, $name));
        wp_send_json_success(['schedule' => $this->plugin->db()->get_schedule($saved_id)]);
    }

    public function handle_delete_schedule(): void
    {
        Security::verify_ajax();
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        wp_clear_scheduled_hook(\PostVault\Cron\Scheduler::HOOK_SCHEDULED, [$id]);
        $ok = $this->plugin->db()->delete_schedule($id);
        wp_send_json_success(['deleted' => $ok]);
    }

    public function handle_run_schedule_now(): void
    {
        Security::verify_ajax();
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        $job_id = $this->plugin->scheduler()->trigger_now($id);
        if ($job_id <= 0) {
            wp_send_json_error(['message' => __('Schedule not found.', 'postvault')], 404);
        }
        wp_send_json_success(['job_id' => $job_id]);
    }

    public function handle_filter_logs(): void
    {
        Security::verify_ajax();
        $level = isset($_POST['level']) ? sanitize_key((string) $_POST['level']) : '';
        $search = isset($_POST['search']) ? sanitize_text_field((string) wp_unslash($_POST['search'])) : '';
        $job_id = isset($_POST['job_id']) ? absint($_POST['job_id']) : 0;
        $logs = $this->plugin->db()->list_logs([
            'level'  => $level,
            'search' => $search,
            'job_id' => $job_id,
            'limit'  => 200,
        ]);
        wp_send_json_success(['logs' => $logs]);
    }

    public function handle_clear_logs(): void
    {
        Security::verify_ajax();
        $days = isset($_POST['older_than_days']) ? absint($_POST['older_than_days']) : 0;
        $removed = $this->plugin->db()->clear_logs($days);
        wp_send_json_success(['removed' => $removed]);
    }

    public function handle_save_settings(): void
    {
        Security::verify_ajax();
        $current = wp_parse_args((array) get_option('postvault_settings', []), Installer::default_settings());

        $locale = isset($_POST['ui_locale']) ? sanitize_key((string) $_POST['ui_locale']) : 'auto';
        if (!in_array($locale, ['auto', 'fa_IR', 'en_US'], true)) {
            $locale = 'auto';
        }
        $available_providers = array_keys($this->plugin->license()->providers());
        $default_provider = in_array(POSTVAULT_LICENSE_MODE, $available_providers, true)
            ? POSTVAULT_LICENSE_MODE
            : ($available_providers[0] ?? 'unrestricted');
        $provider = isset($_POST['license_provider']) ? sanitize_key((string) $_POST['license_provider']) : $default_provider;
        if (!in_array($provider, $available_providers, true)) {
            $provider = $default_provider;
        }

        $updated = [
            'ui_locale'                => $locale,
            'use_jalali_dates'         => !empty($_POST['use_jalali_dates']),
            'default_batch_size'       => max(5, min(200, isset($_POST['default_batch_size']) ? absint($_POST['default_batch_size']) : 25)),
            'default_media_batch_size' => max(5, min(100, isset($_POST['default_media_batch_size']) ? absint($_POST['default_media_batch_size']) : 20)),
            'auto_cleanup_tmp_hours'   => max(1, min(720, isset($_POST['auto_cleanup_tmp_hours']) ? absint($_POST['auto_cleanup_tmp_hours']) : 24)),
            'retention_keep_default'   => max(1, min(200, isset($_POST['retention_keep_default']) ? absint($_POST['retention_keep_default']) : 10)),
            'delete_data_on_uninstall' => !empty($_POST['delete_data_on_uninstall']),
            'license_provider'         => $provider,
            'license_key'              => isset($_POST['license_key']) ? sanitize_text_field((string) wp_unslash($_POST['license_key'])) : (string) $current['license_key'],
            'license_api_url'          => isset($_POST['license_api_url']) ? esc_url_raw((string) wp_unslash($_POST['license_api_url'])) : (string) $current['license_api_url'],
            'white_label_name'         => isset($_POST['white_label_name']) ? sanitize_text_field((string) wp_unslash($_POST['white_label_name'])) : '',
        ];

        update_option('postvault_settings', $updated);
        $this->plugin->logger()->info(__('Updated plugin settings.', 'postvault'));
        wp_send_json_success(['settings' => $updated]);
    }

    public function handle_activate_license(): void
    {
        Security::verify_ajax();
        $available_providers = array_keys($this->plugin->license()->providers());
        $default_provider = in_array(POSTVAULT_LICENSE_MODE, $available_providers, true)
            ? POSTVAULT_LICENSE_MODE
            : ($available_providers[0] ?? 'unrestricted');
        $provider_key = isset($_POST['license_provider']) ? sanitize_key((string) $_POST['license_provider']) : $default_provider;
        $license_key = isset($_POST['license_key']) ? sanitize_text_field((string) wp_unslash($_POST['license_key'])) : '';
        $api_url = isset($_POST['license_api_url']) ? esc_url_raw((string) wp_unslash($_POST['license_api_url'])) : '';

        $settings = wp_parse_args((array) get_option('postvault_settings', []), Installer::default_settings());
        $settings['license_provider'] = in_array($provider_key, $available_providers, true) ? $provider_key : $default_provider;
        $settings['license_key'] = $license_key;
        $settings['license_api_url'] = $api_url;
        update_option('postvault_settings', $settings);

        $res = $this->plugin->license()->active_provider()->activate($license_key, $api_url);
        $res['provider'] = $this->plugin->license()->active_provider()->id();
        $res['provider_label'] = $this->plugin->license()->active_provider()->label();
        wp_send_json_success($res);
    }

    public function handle_deactivate_license(): void
    {
        Security::verify_ajax();
        $res = $this->plugin->license()->active_provider()->deactivate();
        wp_send_json_success($res);
    }

    public function handle_cleanup_tmp(): void
    {
        Security::verify_ajax();
        $removed = $this->plugin->storage()->cleanup_stale_tmp(0);
        $this->plugin->logger()->info(sprintf(__('Manual temp cleanup removed %d directory(s).', 'postvault'), $removed));
        wp_send_json_success(['removed' => $removed]);
    }

    /**
     * @return array<string,mixed>
     */
    private function read_options_payload(): array
    {
        if (isset($_POST['options']) && is_string($_POST['options'])) {
            $decoded = json_decode((string) wp_unslash($_POST['options']), true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return [];
    }
}
