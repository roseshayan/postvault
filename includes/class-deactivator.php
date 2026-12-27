<?php
/**
 * Deactivation handler for PostVault.
 *
 * @package PostVault
 */

namespace PostVault;

defined('ABSPATH') || exit;

final class Deactivator
{
    public static function deactivate(): void
    {
        wp_clear_scheduled_hook('postvault_scheduled_backup');
        wp_clear_scheduled_hook('postvault_cron_tick');
        wp_clear_scheduled_hook('postvault_cleanup_temp');
    }
}
