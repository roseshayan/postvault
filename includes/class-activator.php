<?php
/**
 * Activation handler for PostVault.
 *
 * @package PostVault
 */

namespace PostVault;

defined('ABSPATH') || exit;

final class Activator
{
    public static function activate(): void
    {
        Installer::install_tables();
        Installer::ensure_default_options();
        update_option('postvault_db_version', POSTVAULT_DB_VERSION);

        $storage = new Storage();
        $storage->ensure_directories();
        $storage->storage_token();

        if (!wp_next_scheduled('postvault_cleanup_temp')) {
            wp_schedule_event(time() + 3600, 'daily', 'postvault_cleanup_temp');
        }
    }
}
