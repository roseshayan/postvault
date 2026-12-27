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
        if (class_exists(NullProvider::class)) {
            $this->providers['unrestricted'] = new NullProvider();
        }
        if (class_exists(RightchinAdapter::class)) {
            $this->providers['rightchin'] = new RightchinAdapter();
        }
        if (class_exists(ZhaketAdapter::class)) {
            $this->providers['zhaket'] = new ZhaketAdapter();
        }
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

        if (isset($this->providers[$key])) {
            return $this->providers[$key];
        }
        if (isset($this->providers[POSTVAULT_LICENSE_MODE])) {
            return $this->providers[POSTVAULT_LICENSE_MODE];
        }
        $first = reset($this->providers);
        if ($first instanceof LicenseProvider) {
            return $first;
        }
        throw new \RuntimeException('No PostVault license provider is registered in this build.');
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
