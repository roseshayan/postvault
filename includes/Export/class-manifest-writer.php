<?php
/**
 * Builds manifest.json with export metadata and SHA-256 checksums for every packaged file.
 *
 * @package PostVault\Export
 */

namespace PostVault\Export;

use PostVault\Security;

defined('ABSPATH') || exit;

final class ManifestWriter
{
    /**
     * Write manifest.json enumerating every file inside job_dir (excluding _staging and manifest.json itself).
     *
     * @param array<string,mixed> $options
     * @param array<string,mixed> $summary
     * @return array<string,mixed>
     */
    public function write(string $job_dir, string $job_uuid, array $options, array $summary): array
    {
        $files = [];
        $base = Security::normalize_slash(rtrim($job_dir, "\\/")) . '/';

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($job_dir, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $full = Security::normalize_slash($file->getPathname());
            if (strpos($full, $base) !== 0) {
                continue;
            }
            $rel = substr($full, strlen($base));
            if (
                strpos($rel, '_staging/') === 0
                || strpos($rel, '.tmp-') === 0
                || in_array($rel, ['manifest.json', '.htaccess', 'web.config', 'index.php'], true)
            ) {
                continue;
            }
            $files[$rel] = [
                'size'   => (int) $file->getSize(),
                'sha256' => (string) hash_file('sha256', $full),
            ];
        }

        ksort($files);

        $manifest = [
            'format'           => 'postvault-package',
            'schema_version'   => '1.0.0',
            'plugin_version'   => POSTVAULT_VERSION,
            'job_uuid'         => $job_uuid,
            'created_at_gmt'   => gmdate('c'),
            'site'             => [
                'name'       => function_exists('get_bloginfo') ? (string) get_bloginfo('name') : '',
                'url'        => function_exists('home_url') ? (string) home_url('/') : '',
                'wp_version' => function_exists('get_bloginfo') ? (string) get_bloginfo('version') : '',
                'php_version'=> PHP_VERSION,
                'charset'    => function_exists('get_bloginfo') ? (string) get_bloginfo('charset') : 'UTF-8',
                'is_rtl'     => function_exists('is_rtl') ? is_rtl() : true,
            ],
            'options'          => $options,
            'summary'          => $summary,
            'file_count'       => count($files),
            'checksum_algo'    => 'sha256',
            'files'            => $files,
        ];

        file_put_contents(
            $job_dir . '/manifest.json',
            (string) wp_json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );

        return $manifest;
    }
}
