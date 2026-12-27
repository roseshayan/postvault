<?php
/**
 * Uninstall handler for PostVault.
 *
 * Removes options, cron hooks, database tables, and optionally backup archives
 * depending on the user's "Delete data on uninstall" setting.
 *
 * @package PostVault
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

$settings = get_option('postvault_settings', []);
$delete_data = is_array($settings) && !empty($settings['delete_data_on_uninstall']);

wp_clear_scheduled_hook('postvault_scheduled_backup');
wp_clear_scheduled_hook('postvault_cron_tick');
wp_clear_scheduled_hook('postvault_cleanup_temp');

if (!$delete_data) {
    return;
}

global $wpdb;

$tables = [
    $wpdb->prefix . 'postvault_jobs',
    $wpdb->prefix . 'postvault_media_map',
    $wpdb->prefix . 'postvault_logs',
    $wpdb->prefix . 'postvault_schedules',
];

foreach ($tables as $table) {
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->query("DROP TABLE IF EXISTS `{$table}`");
}

$option_keys = [
    'postvault_settings',
    'postvault_db_version',
    'postvault_license',
    'postvault_storage_token',
    'postvault_last_preset',
];

foreach ($option_keys as $key) {
    delete_option($key);
}

$delete_dir = static function (string $dir) use (&$delete_dir): void {
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir);
    if (!is_array($items)) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path) && !is_link($path)) {
            $delete_dir($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
};

$uploads = wp_upload_dir(null, false);
if (!empty($uploads['basedir'])) {
    $backup_dir = trailingslashit($uploads['basedir']) . 'postvault-backups';
    $delete_dir($backup_dir);
}
