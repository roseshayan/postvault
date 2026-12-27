<?php
/**
 * License manager selecting active provider (Unrestricted / Rightchin / Zhaket).
 *
 * @package PostVault\License
 */

namespace PostVault\License;

defined('ABSPATH') || exit;

final class LicenseManager
{
    /** @var array<string,LicenseProvider> */
    private $providers = [];

    public function __construct()
    {
        $this->providers = [
            'unrestricted' => new NullProvider(),
            'rightchin'    => new RightchinAdapter(),
            'zhaket'       => new ZhaketAdapter(),
        ];
    }

    /**
     * @return array<string,LicenseProvider>
     */
    public function providers(): array
    {
        return $this->providers;
    }

    public function active_provider(): LicenseProvider
    {
        $settings = get_option('postvault_settings', []);
        $key = is_array($settings) && !empty($settings['license_provider'])
            ? (string) $settings['license_provider']
            : POSTVAULT_LICENSE_MODE;

        return $this->providers[$key] ?? $this->providers['unrestricted'];
    }

    /**
     * @return array{provider:string,provider_label:string,valid:bool,status:string,message:string,domain:string,expires_at:?string}
     */
    public function status(): array
    {
        $provider = $this->active_provider();
        $st = $provider->status();
        $st['provider'] = $provider->id();
        $st['provider_label'] = $provider->label();
        return $st;
    }
}
