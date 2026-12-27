<?php
/**
 * WP-Cron scheduler for automated backups, chunked background continuation,
 * retention pruning, temp cleanup, and email alerts.
 *
 * @package PostVault\Cron
 */

namespace PostVault\Cron;

use PostVault\Database;
use PostVault\Jobs\ArchiveManager;
use PostVault\Jobs\JobRunner;
use PostVault\Logger;
use PostVault\Storage;

defined('ABSPATH') || exit;

final class Scheduler
{
    public const HOOK_SCHEDULED = 'postvault_scheduled_backup';
    public const HOOK_TICK      = 'postvault_cron_tick';
    public const HOOK_CLEANUP   = 'postvault_cleanup_temp';

    /** @var Database */
    private $db;

    /** @var JobRunner */
    private $runner;

    /** @var ArchiveManager */
    private $archives;

    /** @var Storage */
    private $storage;

    /** @var Logger */
    private $logger;

    public function __construct(
        Database $db,
        JobRunner $runner,
        ArchiveManager $archives,
        Storage $storage,
        Logger $logger
    ) {
        $this->db = $db;
        $this->runner = $runner;
        $this->archives = $archives;
        $this->storage = $storage;
        $this->logger = $logger;
    }

    public function register_hooks(): void
    {
        add_filter('cron_schedules', [$this, 'add_intervals']);
        add_action(self::HOOK_SCHEDULED, [$this, 'handle_scheduled_backup'], 10, 1);
        add_action(self::HOOK_TICK, [$this, 'handle_cron_tick'], 10, 2);
        add_action(self::HOOK_CLEANUP, [$this, 'handle_cleanup']);
    }

    /**
     * Register custom WP-Cron intervals (weekly, monthly).
     *
     * @param array<string,mixed> $schedules
     * @return array<string,mixed>
     */
    public function add_intervals(array $schedules): array
    {
        if (!isset($schedules['postvault_weekly'])) {
            $schedules['postvault_weekly'] = [
                'interval' => 7 * DAY_IN_SECONDS,
                'display'  => __('Once Weekly (PostVault)', 'postvault'),
            ];
        }
        if (!isset($schedules['postvault_monthly'])) {
            $schedules['postvault_monthly'] = [
                'interval' => 30 * DAY_IN_SECONDS,
                'display'  => __('Once Monthly (PostVault)', 'postvault'),
            ];
        }
        return $schedules;
    }

    /**
     * Sync WP-Cron event for a schedule ID.
     */
    public function sync_schedule(int $schedule_id): void
    {
        wp_clear_scheduled_hook(self::HOOK_SCHEDULED, [$schedule_id]);
        $schedule = $this->db->get_schedule($schedule_id);
        if (!$schedule || empty($schedule['is_active'])) {
            return;
        }

        $recurrence = (string) $schedule['recurrence'];
        $allowed = ['hourly', 'twicedaily', 'daily', 'postvault_weekly', 'postvault_monthly'];
        if (!in_array($recurrence, $allowed, true)) {
            $recurrence = 'daily';
        }

        $first_run = time() + 60;
        wp_schedule_event($first_run, $recurrence, self::HOOK_SCHEDULED, [$schedule_id]);
        $next_ts = wp_next_scheduled(self::HOOK_SCHEDULED, [$schedule_id]);
        if ($next_ts) {
            $this->db->update_schedule_run($schedule_id, (int) $schedule['last_job_id'], gmdate('Y-m-d H:i:s', $next_ts));
        }
    }

    /**
     * Trigger a scheduled backup job immediately and enqueue background tick.
     */
    public function trigger_now(int $schedule_id): int
    {
        $schedule = $this->db->get_schedule($schedule_id);
        if (!$schedule) {
            return 0;
        }

        $options = (array) $schedule['options'];
        $options['label'] = (string) $schedule['name'] . ' (' . gmdate('Y-m-d H:i') . ')';

        $job = $this->runner->start_job($options, 'cron');
        $job_id = (int) $job['id'];
        $next_ts = wp_next_scheduled(self::HOOK_SCHEDULED, [$schedule_id]);
        $this->db->update_schedule_run($schedule_id, $job_id, $next_ts ? gmdate('Y-m-d H:i:s', $next_ts) : null);

        wp_schedule_single_event(time() + 5, self::HOOK_TICK, [$job_id, $schedule_id]);
        if (function_exists('spawn_cron')) {
            spawn_cron();
        }

        return $job_id;
    }

    public function handle_scheduled_backup(int $schedule_id): void
    {
        $this->trigger_now($schedule_id);
    }

    /**
     * Execute several chunks per cron wakeup until done or approaching timeout.
     */
    public function handle_cron_tick(int $job_id, int $schedule_id = 0): void
    {
        $start = microtime(true);
        $result = ['done' => false];

        for ($i = 0; $i < 10; $i++) {
            $result = $this->runner->tick($job_id);
            if (!empty($result['done']) || !empty($result['error'])) {
                break;
            }
            if ((microtime(true) - $start) > 20.0) {
                break;
            }
        }

        if (empty($result['done']) && empty($result['error'])) {
            wp_schedule_single_event(time() + 10, self::HOOK_TICK, [$job_id, $schedule_id]);
            return;
        }

        if ($schedule_id > 0) {
            $schedule = $this->db->get_schedule($schedule_id);
            if ($schedule) {
                $pruned = $this->archives->apply_retention((int) $schedule['retention_keep'], (int) $schedule['retention_days']);
                if ($pruned > 0) {
                    $this->logger->info(sprintf(__('Retention policy pruned %d old backup archive(s).', 'postvault'), $pruned), $job_id);
                }
                if (!empty($schedule['notify_email'])) {
                    $this->send_notification((string) $schedule['notify_email'], (string) $schedule['name'], $result);
                }
            }
        }
    }

    public function handle_cleanup(): void
    {
        $settings = get_option('postvault_settings', []);
        $hours = is_array($settings) && isset($settings['auto_cleanup_tmp_hours']) ? (int) $settings['auto_cleanup_tmp_hours'] : 24;
        $removed = $this->storage->cleanup_stale_tmp(max(1, $hours));
        if ($removed > 0) {
            $this->logger->info(sprintf(__('Cleaned up %d stale temporary workspace(s).', 'postvault'), $removed));
        }
    }

    /**
     * @param array<string,mixed> $result
     */
    private function send_notification(string $email, string $schedule_name, array $result): void
    {
        if (!is_email($email)) {
            return;
        }
        $status = (string) ($result['status'] ?? 'unknown');
        $subject = sprintf('[PostVault] %s — %s', $schedule_name, strtoupper($status));
        $body = sprintf(
            "Schedule: %s\nStatus: %s\nPosts: %d\nMedia: %d\nMissing Media: %d\nArchive: %s\n",
            $schedule_name,
            $status,
            (int) ($result['processed_posts'] ?? 0),
            (int) ($result['processed_media'] ?? 0),
            (int) ($result['missing_media'] ?? 0),
            (string) ($result['archive_filename'] ?? '-')
        );
        wp_mail($email, $subject, $body);
    }
}
