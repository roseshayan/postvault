<?php
/**
 * Internationalization and per-plugin locale switching helper.
 *
 * @package PostVault
 */

namespace PostVault;

defined('ABSPATH') || exit;

final class I18n
{
    /**
     * Load plugin textdomain respecting user preference (auto / fa_IR / en_US).
     */
    public static function load_textdomain(): void
    {
        $locale = self::active_locale();

        if (function_exists('determine_locale')) {
            $wp_locale = determine_locale();
        } else {
            $wp_locale = get_locale();
        }

        // Load exact requested plugin locale file if user overrides WP locale on PostVault screens.
        if ($locale !== $wp_locale && self::is_postvault_request()) {
            $mo_file = POSTVAULT_DIR . 'languages/postvault-' . $locale . '.mo';

            unload_textdomain('postvault');
            if (is_file($mo_file) && function_exists('load_textdomain')) {
                $wp_ver = isset($GLOBALS['wp_version']) ? (string) $GLOBALS['wp_version'] : '0';
                if (version_compare($wp_ver, '6.5', '>=')) {
                    load_textdomain('postvault', $mo_file, $locale);
                } else {
                    load_textdomain('postvault', $mo_file);
                }
            }
            return;
        }

        load_plugin_textdomain(
            'postvault',
            false,
            dirname(POSTVAULT_BASENAME) . '/languages/'
        );
    }

    /**
     * Resolve effective locale for PostVault UI.
     */
    public static function active_locale(): string
    {
        $settings = get_option('postvault_settings', []);
        $pref = is_array($settings) && isset($settings['ui_locale']) ? (string) $settings['ui_locale'] : 'auto';

        if (in_array($pref, ['fa_IR', 'en_US'], true)) {
            return $pref;
        }

        $wp_locale = function_exists('determine_locale') ? determine_locale() : get_locale();
        return strpos((string) $wp_locale, 'fa') === 0 ? 'fa_IR' : 'en_US';
    }

    /**
     * Whether PostVault UI should render right-to-left.
     */
    public static function is_rtl(): bool
    {
        $locale = self::active_locale();
        if (strpos($locale, 'fa') === 0 || strpos($locale, 'ar') === 0) {
            return true;
        }
        $settings = get_option('postvault_settings', []);
        $pref = is_array($settings) && isset($settings['ui_locale']) ? (string) $settings['ui_locale'] : 'auto';
        if ($pref === 'en_US') {
            return false;
        }
        return function_exists('is_rtl') && is_rtl();
    }

    /**
     * Determine whether the current request belongs to PostVault admin or AJAX.
     */
    public static function is_postvault_request(): bool
    {
        if (isset($_GET['page']) && sanitize_key((string) $_GET['page']) === 'postvault') {
            return true;
        }
        if (defined('DOING_AJAX') && DOING_AJAX && isset($_REQUEST['action'])) {
            $action = sanitize_key((string) $_REQUEST['action']);
            return strpos($action, 'postvault_') === 0;
        }
        return false;
    }

    /**
     * Format date based on user setting (Jalali vs Gregorian).
     */
    public static function format_date($datetime, bool $with_time = true): string
    {
        $settings = get_option('postvault_settings', []);
        $use_jalali = isset($settings['use_jalali_dates'])
            ? !empty($settings['use_jalali_dates'])
            : self::is_rtl();

        if ($use_jalali) {
            return Jalali::format($datetime, $with_time, self::is_rtl());
        }

        if ($datetime === null || $datetime === '' || $datetime === '0000-00-00 00:00:00') {
            return '-';
        }
        $ts = is_numeric($datetime) ? (int) $datetime : strtotime((string) $datetime);
        if (!$ts) {
            return (string) $datetime;
        }
        $fmt = $with_time ? 'Y-m-d H:i' : 'Y-m-d';
        return function_exists('wp_date') ? wp_date($fmt, $ts) : gmdate($fmt, $ts);
    }
}
