<?php
/**
 * Modular Zhaket Guard license adapter skeleton.
 * Ready to connect to Zhaket's official validation API or custom filter hook.
 *
 * @package PostVault\License
 */

namespace PostVault\License;

defined('ABSPATH') || exit;

final class ZhaketAdapter implements LicenseProvider
{
    public function id(): string
    {
        return 'zhaket';
    }

    public function label(): string
    {
        return __('Zhaket Guard License API', 'postvault');
    }

    public function status(): array
    {
        $saved = get_option('postvault_license', []);
        $valid = is_array($saved) && !empty($saved['valid']) && ($saved['provider'] ?? '') === 'zhaket';
        return [
            'valid'      => $valid,
            'status'     => $valid ? 'active' : 'inactive',
            'message'    => $valid
                ? __('Zhaket license is active.', 'postvault')
                : __('Configure your Zhaket Guard token/endpoint and license key to activate.', 'postvault'),
            'domain'     => (string) wp_parse_url(home_url(), PHP_URL_HOST),
            'expires_at' => is_array($saved) ? ($saved['expires_at'] ?? null) : null,
        ];
    }

    public function activate(string $key, string $api_url = ''): array
    {
        $key = trim($key);
        $domain = (string) wp_parse_url(home_url(), PHP_URL_HOST);

        if ($key === '') {
            return [
                'valid'      => false,
                'status'     => 'invalid',
                'message'    => __('Please enter a valid Zhaket license token.', 'postvault'),
                'domain'     => $domain,
                'expires_at' => null,
            ];
        }

        $hooked = apply_filters('postvault_zhaket_verify', null, $key, $domain, $api_url);
        if (is_array($hooked)) {
            update_option('postvault_license', [
                'provider'   => 'zhaket',
                'key'        => $key,
                'api_url'    => $api_url,
                'valid'      => !empty($hooked['valid']),
                'expires_at' => $hooked['expires_at'] ?? null,
                'checked_at' => gmdate('c'),
            ], false);
            return array_merge($this->status(), $hooked);
        }

        if ($api_url === '' || !wp_http_validate_url($api_url)) {
            return [
                'valid'      => false,
                'status'     => 'unconfigured',
                'message'    => __('Attach your Zhaket Guard API URL or hook into "postvault_zhaket_verify".', 'postvault'),
                'domain'     => $domain,
                'expires_at' => null,
            ];
        }

        $res = wp_remote_post($api_url, [
            'timeout' => 12,
            'body'    => [
                'action'        => 'validate',
                'product_token' => $key,
                'domain'        => $domain,
                'version'       => POSTVAULT_VERSION,
            ],
        ]);

        if (is_wp_error($res)) {
            return [
                'valid'      => false,
                'status'     => 'error',
                'message'    => $res->get_error_message(),
                'domain'     => $domain,
                'expires_at' => null,
            ];
        }

        $body = json_decode((string) wp_remote_retrieve_body($res), true);
        $ok = is_array($body) && (!empty($body['valid']) || ($body['result']['status'] ?? '') === 'successful');
        $expires = is_array($body) && !empty($body['expires_at']) ? (string) $body['expires_at'] : null;

        update_option('postvault_license', [
            'provider'   => 'zhaket',
            'key'        => $key,
            'api_url'    => $api_url,
            'valid'      => $ok,
            'expires_at' => $expires,
            'checked_at' => gmdate('c'),
        ], false);

        return [
            'valid'      => $ok,
            'status'     => $ok ? 'active' : 'invalid',
            'message'    => $ok ? __('Zhaket license activated.', 'postvault') : __('Zhaket license validation failed.', 'postvault'),
            'domain'     => $domain,
            'expires_at' => $expires,
        ];
    }

    public function deactivate(): array
    {
        delete_option('postvault_license');
        return [
            'valid'   => false,
            'status'  => 'inactive',
            'message' => __('Zhaket license cleared from this site.', 'postvault'),
        ];
    }
}
