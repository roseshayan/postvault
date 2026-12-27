<?php
/**
 * Lightweight PSR-4-style autoloader for PostVault.
 *
 * @package PostVault
 */

namespace PostVault;

defined('ABSPATH') || exit;

final class Autoloader
{
    /**
     * Register the SPL autoloader callback.
     */
    public static function register(): void
    {
        spl_autoload_register([self::class, 'load']);
    }

    /**
     * Map a namespaced PostVault class or interface to its file path.
     *
     * Examples:
     *   PostVault\Plugin                  -> includes/class-plugin.php
     *   PostVault\Export\JsonWriter       -> includes/Export/class-json-writer.php
     *   PostVault\License\LicenseProvider -> includes/License/interface-license-provider.php
     */
    public static function load(string $class): void
    {
        $prefix = __NAMESPACE__ . '\\';
        if (strpos($class, $prefix) !== 0) {
            return;
        }

        $relative = substr($class, strlen($prefix));
        if ($relative === '' || $relative === false) {
            return;
        }

        $parts = explode('\\', $relative);
        $name  = array_pop($parts);
        $kebab = self::to_kebab($name);
        $dir   = POSTVAULT_DIR . 'includes/' . ($parts ? implode('/', $parts) . '/' : '');

        $candidates = [
            $dir . 'class-' . $kebab . '.php',
            $dir . 'interface-' . $kebab . '.php',
            $dir . 'trait-' . $kebab . '.php',
        ];

        foreach ($candidates as $file) {
            if (is_file($file)) {
                require_once $file;
                return;
            }
        }
    }

    /**
     * Convert PascalCase / CamelCase identifier to kebab-case.
     */
    private static function to_kebab(string $name): string
    {
        $converted = preg_replace('/([a-z0-9])([A-Z])/', '$1-$2', $name);
        $converted = preg_replace('/([A-Z]+)([A-Z][a-z])/', '$1-$2', (string) $converted);
        return strtolower(str_replace('_', '-', (string) $converted));
    }
}
