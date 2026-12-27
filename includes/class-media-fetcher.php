<?php
/**
 * Copies local media files and optionally fetches external images (with SSRF protection),
 * deduplicates identical binaries via SHA-256, and records dimensions/mime/status.
 *
 * @package PostVault
 */

namespace PostVault;

defined('ABSPATH') || exit;

final class MediaFetcher
{
    /** @var string[] */
    private const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'image/avif',
        'image/svg+xml',
        'image/bmp',
        'image/x-icon',
        'image/vnd.microsoft.icon',
        'application/pdf',
    ];

    /** @var Database */
    private $db;

    /** @var Logger */
    private $logger;

    public function __construct(Database $db, Logger $logger)
    {
        $this->db = $db;
        $this->logger = $logger;
    }

    /**
     * Process a single queued media registry record into the job workspace.
     *
     * @param array<string,mixed> $item
     * @param array<string,mixed> $options
     */
    public function fetch_into_workspace(int $job_id, array $item, string $job_dir, array $options): string
    {
        $media_id = (int) $item['id'];
        $source_url = (string) $item['source_url'];
        $local_path = (string) $item['local_source_path'];
        $is_external = !empty($item['is_external']);
        $archive_rel = Security::sanitize_archive_path((string) $item['archive_rel_path']);

        if ($archive_rel === '') {
            $ext = strtolower(pathinfo((string) parse_url($source_url, PHP_URL_PATH), PATHINFO_EXTENSION)) ?: 'bin';
            $archive_rel = 'media/' . substr(hash('sha256', $source_url), 0, 12) . '.' . $ext;
        }

        // Local file fast path (zero HTTP overhead).
        if ($local_path !== '' && is_file($local_path) && is_readable($local_path)) {
            return $this->store_from_local($job_id, $media_id, $local_path, $job_dir, $archive_rel, $options, $source_url);
        }

        // External image download (only when explicitly enabled + SSRF checked).
        if ($is_external) {
            if (empty($options['download_external'])) {
                $this->db->update_media_item($media_id, [
                    'status'       => 'skipped',
                    'error_reason' => 'External image downloading disabled',
                ]);
                return 'skipped';
            }

            return $this->store_from_remote($job_id, $media_id, $source_url, $job_dir, $archive_rel, $options);
        }

        // Local URL expected on disk, but file is missing.
        $this->db->update_media_item($media_id, [
            'status'       => 'missing',
            'error_reason' => 'Local file not found on disk',
        ]);
        $this->logger->warning(
            sprintf(__('Missing local media file: %s', 'postvault'), $source_url),
            $job_id,
            ['media_id' => $media_id]
        );
        return 'missing';
    }

    /**
     * @param array<string,mixed> $options
     */
    private function store_from_local(
        int $job_id,
        int $media_id,
        string $local_path,
        string $job_dir,
        string $archive_rel,
        array $options,
        string $source_url
    ): string {
        $sha256 = @hash_file('sha256', $local_path);
        if (!$sha256) {
            $this->db->update_media_item($media_id, [
                'status'       => 'missing',
                'error_reason' => 'Failed to read local file',
            ]);
            return 'missing';
        }

        // Binary deduplication: reuse previously copied identical image.
        $duplicate = $this->db->find_media_by_sha256($job_id, $sha256);
        if ($duplicate !== null && (int) $duplicate['id'] !== $media_id) {
            $this->db->update_media_item($media_id, [
                'status'           => 'deduped',
                'sha256'           => $sha256,
                'archive_rel_path' => (string) $duplicate['archive_rel_path'],
                'rewritten_url'    => (string) $duplicate['rewritten_url'],
                'mime_type'        => (string) $duplicate['mime_type'],
                'file_size'        => (int) $duplicate['file_size'],
                'width'            => (int) $duplicate['width'],
                'height'           => (int) $duplicate['height'],
            ]);
            return 'deduped';
        }

        $target_rel = $this->resolve_unique_rel_path($job_dir, $archive_rel, $source_url);
        $dest = $job_dir . '/' . $target_rel;
        if (!wp_mkdir_p(dirname($dest))) {
            $this->db->update_media_item($media_id, [
                'status'       => 'missing',
                'error_reason' => 'Could not create target media folder',
            ]);
            return 'missing';
        }

        if (!@copy($local_path, $dest)) {
            $this->db->update_media_item($media_id, [
                'status'       => 'missing',
                'error_reason' => 'Failed to copy local file',
            ]);
            return 'missing';
        }

        $meta = $this->inspect_file($dest);
        $rewritten = $this->build_rewritten_url($target_rel, $options);

        $this->db->update_media_item($media_id, [
            'status'           => 'copied',
            'archive_rel_path' => $target_rel,
            'rewritten_url'    => $rewritten,
            'sha256'           => $sha256,
            'mime_type'        => $meta['mime'],
            'file_size'        => $meta['size'],
            'width'            => $meta['width'],
            'height'           => $meta['height'],
            'error_reason'     => '',
        ]);

        return 'copied';
    }

    /**
     * Download remote media safely with per-hop SSRF validation.
     *
     * @param array<string,mixed> $options
     */
    private function store_from_remote(
        int $job_id,
        int $media_id,
        string $url,
        string $job_dir,
        string $archive_rel,
        array $options
    ): string {
        $max_bytes = max(1, (int) ($options['max_remote_mb'] ?? 15)) * 1024 * 1024;
        $current_url = $url;
        $response = null;

        // Follow up to 3 redirects while validating every hop against SSRF.
        for ($hop = 0; $hop <= 3; $hop++) {
            $check = Security::validate_remote_url($current_url);
            if (empty($check['ok'])) {
                $this->db->update_media_item($media_id, [
                    'status'       => 'skipped',
                    'error_reason' => 'Blocked: ' . $check['reason'],
                ]);
                $this->logger->warning(
                    sprintf(__('Blocked external media URL (%s): %s', 'postvault'), $check['reason'], $current_url),
                    $job_id
                );
                return 'skipped';
            }

            $response = wp_remote_get($current_url, [
                'timeout'             => 15,
                'redirection'         => 0,
                'limit_response_size' => $max_bytes,
                'sslverify'           => true,
                'user-agent'          => 'PostVault/' . POSTVAULT_VERSION . ' (+WordPress Backup)',
            ]);

            if (is_wp_error($response)) {
                $this->db->update_media_item($media_id, [
                    'status'       => 'missing',
                    'error_reason' => $response->get_error_message(),
                ]);
                return 'missing';
            }

            $code = (int) wp_remote_retrieve_response_code($response);
            if (in_array($code, [301, 302, 303, 307, 308], true)) {
                $location = (string) wp_remote_retrieve_header($response, 'location');
                if ($location === '') {
                    break;
                }
                $current_url = $location;
                continue;
            }
            break;
        }

        if (!is_array($response)) {
            $this->db->update_media_item($media_id, ['status' => 'missing', 'error_reason' => 'No HTTP response']);
            return 'missing';
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code < 200 || $code >= 300) {
            $this->db->update_media_item($media_id, [
                'status'       => 'missing',
                'error_reason' => 'HTTP ' . $code,
            ]);
            return 'missing';
        }

        $body = (string) wp_remote_retrieve_body($response);
        if ($body === '') {
            $this->db->update_media_item($media_id, ['status' => 'missing', 'error_reason' => 'Empty response body']);
            return 'missing';
        }

        $tmp_file = $job_dir . '/.tmp-' . $media_id . '-' . wp_generate_password(8, false, false);
        if (!wp_mkdir_p($job_dir) || @file_put_contents($tmp_file, $body) === false) {
            $this->db->update_media_item($media_id, ['status' => 'missing', 'error_reason' => 'Temp write failed']);
            return 'missing';
        }

        $meta = $this->inspect_file($tmp_file);
        if ($meta['mime'] !== '' && !in_array($meta['mime'], self::ALLOWED_MIMES, true)) {
            @unlink($tmp_file);
            $this->db->update_media_item($media_id, [
                'status'       => 'skipped',
                'error_reason' => 'Disallowed MIME type: ' . $meta['mime'],
            ]);
            return 'skipped';
        }

        $sha256 = (string) hash_file('sha256', $tmp_file);
        $duplicate = $this->db->find_media_by_sha256($job_id, $sha256);
        if ($duplicate !== null && (int) $duplicate['id'] !== $media_id) {
            @unlink($tmp_file);
            $this->db->update_media_item($media_id, [
                'status'           => 'deduped',
                'sha256'           => $sha256,
                'archive_rel_path' => (string) $duplicate['archive_rel_path'],
                'rewritten_url'    => (string) $duplicate['rewritten_url'],
                'mime_type'        => (string) $duplicate['mime_type'],
                'file_size'        => (int) $duplicate['file_size'],
                'width'            => (int) $duplicate['width'],
                'height'           => (int) $duplicate['height'],
            ]);
            return 'deduped';
        }

        $target_rel = $this->resolve_unique_rel_path($job_dir, $archive_rel, $url);
        $dest = $job_dir . '/' . $target_rel;
        wp_mkdir_p(dirname($dest));
        if (!@rename($tmp_file, $dest)) {
            @copy($tmp_file, $dest);
            @unlink($tmp_file);
        }

        $this->db->update_media_item($media_id, [
            'status'           => 'copied',
            'archive_rel_path' => $target_rel,
            'rewritten_url'    => $this->build_rewritten_url($target_rel, $options),
            'sha256'           => $sha256,
            'mime_type'        => $meta['mime'],
            'file_size'        => $meta['size'],
            'width'            => $meta['width'],
            'height'           => $meta['height'],
            'error_reason'     => '',
        ]);

        return 'copied';
    }

    /**
     * Prevent filename collisions when different images share the same basename.
     */
    private function resolve_unique_rel_path(string $job_dir, string $archive_rel, string $source_url): string
    {
        $dest = $job_dir . '/' . $archive_rel;
        if (!is_file($dest)) {
            return $archive_rel;
        }
        $info = pathinfo($archive_rel);
        $dir = isset($info['dirname']) && $info['dirname'] !== '.' ? $info['dirname'] . '/' : '';
        $name = (string) ($info['filename'] ?? 'media');
        $ext = isset($info['extension']) && $info['extension'] !== '' ? '.' . $info['extension'] : '';
        $short = substr(hash('sha256', $source_url), 0, 8);
        return $dir . $name . '-' . $short . $ext;
    }

    /**
     * @param array<string,mixed> $options
     */
    private function build_rewritten_url(string $archive_rel, array $options): string
    {
        $sub = preg_replace('#^media/#', '', $archive_rel);
        $base = (string) ($options['rewrite_media_base'] ?? '/media/');
        return rtrim($base, '/') . '/' . ltrim((string) $sub, '/');
    }

    /**
     * Inspect mime type, byte size, and image dimensions.
     *
     * @return array{mime:string,size:int,width:int,height:int}
     */
    private function inspect_file(string $file_path): array
    {
        $size = (int) (@filesize($file_path) ?: 0);
        $mime = '';
        $width = 0;
        $height = 0;

        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detected = @finfo_file($finfo, $file_path);
                if (is_string($detected)) {
                    $mime = $detected;
                }
                if (PHP_VERSION_ID < 80100) {
                    @finfo_close($finfo);
                }
            }
        } elseif (function_exists('mime_content_type')) {
            $detected = @mime_content_type($file_path);
            if (is_string($detected)) {
                $mime = $detected;
            }
        }

        if (strpos($mime, 'image/') === 0 && $mime !== 'image/svg+xml' && function_exists('getimagesize')) {
            $dims = @getimagesize($file_path);
            if (is_array($dims)) {
                $width = (int) ($dims[0] ?? 0);
                $height = (int) ($dims[1] ?? 0);
            }
        }

        return [
            'mime'   => $mime,
            'size'   => $size,
            'width'  => $width,
            'height' => $height,
        ];
    }
}
