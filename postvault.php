<?php
/**
 * Plugin Name:       PostVault - Content Backup & PHP Migration
 * Plugin URI:        https://postvault.devshayan.ir
 * Description:       Commercial WordPress content backup and migration engine that exports posts, pages, custom post types, taxonomies, comments, SEO metadata, ACF fields, featured images, and in-content media into structured JSON, SQL, CSV, HTML, Markdown, and WXR packages with a standalone PHP importer kit.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Shayan Namayandeh
 * Author URI:        https://devshayan.ir
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       postvault
 * Domain Path:       /languages
 *
 * @package PostVault
 */

defined('ABSPATH') || exit;

if (defined('POSTVAULT_VERSION')) {
    return;
}

define('POSTVAULT_VERSION', '1.0.0');
define('POSTVAULT_DB_VERSION', '1.0.0');
define('POSTVAULT_FILE', __FILE__);
define('POSTVAULT_BASENAME', plugin_basename(__FILE__));
define('POSTVAULT_DIR', wp_normalize_path(plugin_dir_path(__FILE__)));
define('POSTVAULT_URL', plugin_dir_url(__FILE__));
define('POSTVAULT_MIN_PHP', '7.4');
define('POSTVAULT_MIN_WP', '5.8');

if (!defined('POSTVAULT_MARKETPLACE')) {
    // Build target: 'dev', 'zhaket', or 'rightchin'. Rewritten automatically by scripts/build-release.php.
    define('POSTVAULT_MARKETPLACE', 'dev');
}

if (!defined('POSTVAULT_LICENSE_MODE')) {
    // Options: 'unrestricted' (default local/dev), 'rightchin', 'zhaket'.
    define('POSTVAULT_LICENSE_MODE', 'unrestricted');
}

/**
 * Display admin notice when PHP version is below the minimum requirement.
 */
function postvault_php_version_notice(): void
{
    $message = sprintf(
        /* translators: 1: Required PHP version, 2: Current PHP version */
        esc_html__('PostVault requires PHP %1$s or higher. Your server is running PHP %2$s.', 'postvault'),
        POSTVAULT_MIN_PHP,
        PHP_VERSION
    );
    echo '<div class="notice notice-error"><p><strong>PostVault:</strong> ' . $message . '</p></div>';
}

if (version_compare(PHP_VERSION, POSTVAULT_MIN_PHP, '<')) {
    add_action('admin_notices', 'postvault_php_version_notice');
    return;
}

require_once POSTVAULT_DIR . 'includes/class-autoloader.php';

\PostVault\Autoloader::register();

register_activation_hook(__FILE__, [\PostVault\Activator::class, 'activate']);
register_deactivation_hook(__FILE__, [\PostVault\Deactivator::class, 'deactivate']);

/**
 * Return the singleton plugin instance.
 */
function postvault(): \PostVault\Plugin
{
    return \PostVault\Plugin::instance();
}

add_action('plugins_loaded', static function (): void {
    postvault()->boot();
}, 10);
