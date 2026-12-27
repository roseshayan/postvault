<?php
/**
 * Modular license provider contract for marketplace integrations (Rightchin / Zhaket).
 *
 * @package PostVault\License
 */

namespace PostVault\License;

defined('ABSPATH') || exit;

interface LicenseProvider
{
    public function id(): string;

    public function label(): string;

    /**
     * @return array{valid:bool,status:string,message:string,domain:string,expires_at:?string}
     */
    public function status(): array;

    /**
     * @return array{valid:bool,status:string,message:string,domain:string,expires_at:?string}
     */
    public function activate(string $key, string $api_url = ''): array;

    /**
     * @return array{valid:bool,status:string,message:string}
     */
    public function deactivate(): array;
}
