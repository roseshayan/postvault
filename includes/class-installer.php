<?php
/**
 * Database schema installer & version migrator.
 *
 * @package PostVault
 */

namespace PostVault;

defined('ABSPATH') || exit;

final class Installer
{
    /**
     * Ensure database tables and default options are installed/up-to-date.
     */
    public static function maybe_upgrade(): void
    {
        $installed = (string) get_option('postvault_db_version', '');
        if ($installed === POSTVAULT_DB_VERSION) {
            return;
        }
        self::install_tables();
        self::ensure_default_options();
        update_option('postvault_db_version', POSTVAULT_DB_VERSION);
    }

    /**
     * Create or update PostVault custom tables via dbDelta.
     */
    public static function install_tables(): void
    {
        global $wpdb;

        if (!function_exists('dbDelta')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        $charset_collate = $wpdb->get_charset_collate();
        $jobs = $wpdb->prefix . 'postvault_jobs';
        $media = $wpdb->prefix . 'postvault_media_map';
        $logs = $wpdb->prefix . 'postvault_logs';
        $schedules = $wpdb->prefix . 'postvault_schedules';

        $sql_jobs = "CREATE TABLE {$jobs} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            job_uuid varchar(64) NOT NULL,
            label varchar(191) NOT NULL DEFAULT '',
            mode varchar(20) NOT NULL DEFAULT 'export',
            status varchar(20) NOT NULL DEFAULT 'pending',
            phase varchar(32) NOT NULL DEFAULT 'scan',
            trigger_source varchar(20) NOT NULL DEFAULT 'manual',
            options_json longtext NOT NULL,
            state_json longtext NOT NULL,
            summary_json longtext NOT NULL,
            total_posts int(11) unsigned NOT NULL DEFAULT 0,
            processed_posts int(11) unsigned NOT NULL DEFAULT 0,
            total_media int(11) unsigned NOT NULL DEFAULT 0,
            processed_media int(11) unsigned NOT NULL DEFAULT 0,
            missing_media int(11) unsigned NOT NULL DEFAULT 0,
            archive_filename varchar(255) NOT NULL DEFAULT '',
            archive_size bigint(20) unsigned NOT NULL DEFAULT 0,
            archive_sha256 char(64) NOT NULL DEFAULT '',
            error_message text NOT NULL,
            created_by bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            completed_at datetime DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY job_uuid (job_uuid),
            KEY status_mode (status, mode),
            KEY created_at (created_at)
        ) {$charset_collate};";

        $sql_media = "CREATE TABLE {$media} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            job_id bigint(20) unsigned NOT NULL,
            url_hash char(64) NOT NULL,
            source_url text NOT NULL,
            local_source_path text NOT NULL,
            attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
            is_external tinyint(1) unsigned NOT NULL DEFAULT 0,
            archive_rel_path varchar(500) NOT NULL DEFAULT '',
            rewritten_url varchar(500) NOT NULL DEFAULT '',
            mime_type varchar(100) NOT NULL DEFAULT '',
            file_size bigint(20) unsigned NOT NULL DEFAULT 0,
            width int(11) unsigned NOT NULL DEFAULT 0,
            height int(11) unsigned NOT NULL DEFAULT 0,
            sha256 char(64) NOT NULL DEFAULT '',
            alt_text varchar(500) NOT NULL DEFAULT '',
            caption text NOT NULL,
            title varchar(500) NOT NULL DEFAULT '',
            roles_json text NOT NULL,
            referenced_by_json longtext NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            error_reason varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY  (id),
            UNIQUE KEY job_url (job_id, url_hash),
            KEY job_status (job_id, status),
            KEY job_sha (job_id, sha256)
        ) {$charset_collate};";

        $sql_logs = "CREATE TABLE {$logs} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            job_id bigint(20) unsigned NOT NULL DEFAULT 0,
            level varchar(20) NOT NULL DEFAULT 'info',
            message text NOT NULL,
            context_json text NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY job_id (job_id),
            KEY level (level),
            KEY created_at (created_at)
        ) {$charset_collate};";

        $sql_schedules = "CREATE TABLE {$schedules} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(191) NOT NULL DEFAULT '',
            recurrence varchar(40) NOT NULL DEFAULT 'daily',
            is_active tinyint(1) unsigned NOT NULL DEFAULT 1,
            retention_keep int(11) unsigned NOT NULL DEFAULT 5,
            retention_days int(11) unsigned NOT NULL DEFAULT 30,
            notify_email varchar(191) NOT NULL DEFAULT '',
            options_json longtext NOT NULL,
            last_run_at datetime DEFAULT NULL,
            last_job_id bigint(20) unsigned NOT NULL DEFAULT 0,
            next_run_at datetime DEFAULT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY is_active (is_active)
        ) {$charset_collate};";

        dbDelta($sql_jobs);
        dbDelta($sql_media);
        dbDelta($sql_logs);
        dbDelta($sql_schedules);
    }

    /**
     * Populate default plugin settings if not already set.
     */
    public static function ensure_default_options(): void
    {
        if (get_option('postvault_settings') === false) {
            update_option('postvault_settings', self::default_settings());
        }
    }

    /**
     * Default plugin-wide settings.
     *
     * @return array<string,mixed>
     */
    public static function default_settings(): array
    {
        return [
            'ui_locale'                => 'auto',
            'use_jalali_dates'         => true,
            'default_batch_size'       => 25,
            'default_media_batch_size' => 20,
            'auto_cleanup_tmp_hours'   => 24,
            'retention_keep_default'   => 10,
            'delete_data_on_uninstall' => false,
            'license_provider'         => POSTVAULT_LICENSE_MODE,
            'license_key'              => '',
            'license_api_url'          => '',
            'white_label_name'         => '',
        ];
    }
}
