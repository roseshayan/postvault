<?php
/**
 * Unrestricted local/development license provider (default when no marketplace API is attached).
 *
 * @package PostVault\License
 */

namespace PostVault\License;

defined('ABSPATH') || exit;

final class NullProvider implements LicenseProvider
{
    public function id(): string
    {
        return 'unrestricted';
    }

    public function label(): string
    {
        return __('Development / Unrestricted Mode', 'postvault');
    }

    public function status(): array
    {
        return [
            'valid'      => true,
            'status'     => 'active',
            'message'    => __('Running in unrestricted mode. Switch provider to Rightchin or Zhaket when publishing to a marketplace.', 'postvault'),
            'domain'     => (string) wp_parse_url(home_url(), PHP_URL_HOST),
            'expires_at' => null,
        ];
    }

    public function activate(string $key, string $api_url = ''): array
    {
        return $this->status();
    }

    public function deactivate(): array
    {
        return [
            'valid'   => true,
            'status'  => 'active',
            'message' => __('Unrestricted mode does not require license deactivation.', 'postvault'),
        ];
    }
}
