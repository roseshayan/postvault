<?php
/**
 * Protected storage manager for PostVault archives, temporary workspaces, and logs.
 *
 * @package PostVault
 */

namespace PostVault;

defined('ABSPATH') || exit;

final class Storage
{
    /**
     * Return base PostVault storage directory inside wp-content/uploads.
     */
    public function base_dir(): string
    {
        $uploads = wp_upload_dir(null, false);
        $base = !empty($uploads['basedir']) ? $uploads['basedir'] : WP_CONTENT_DIR . '/uploads';
        return Security::normalize_slash(rtrim($base, "\\/")) . '/postvault-backups';
    }

    /**
     * Return completed archive directory.
     */
    public function archives_dir(): string
    {
        return $this->base_dir() . '/archives';
    }

    /**
     * Return temporary job workspace root directory.
     */
    public function tmp_dir(): string
    {
        return $this->base_dir() . '/tmp';
    }

    /**
     * Return temporary workspace directory for a specific job UUID.
     */
    public function job_dir(string $job_uuid): string
    {
        $safe_id = preg_replace('/[^a-zA-Z0-9_-]/', '', $job_uuid);
        return $this->tmp_dir() . '/' . $safe_id;
    }

    /**
     * Return a secret random token used in archive filenames to prevent guessing.
     */
    public function storage_token(): string
    {
        $token = get_option('postvault_storage_token', '');
        if (!is_string($token) || strlen($token) < 16) {
            try {
                $token = bin2hex(random_bytes(16));
            } catch (\Throwable $e) {
                $token = wp_generate_password(24, false, false);
            }
            update_option('postvault_storage_token', $token, false);
        }
        return $token;
    }

    /**
     * Create and harden all required storage directories.
     */
    public function ensure_directories(): bool
    {
        $dirs = [
            $this->base_dir(),
            $this->archives_dir(),
            $this->tmp_dir(),
        ];

        foreach ($dirs as $dir) {
            if (!wp_mkdir_p($dir)) {
                return false;
            }
            $this->harden_directory($dir);
        }

        return true;
    }

    /**
     * Place deny-all .htaccess, web.config, and index.php in a directory.
     */
    public function harden_directory(string $dir): void
    {
        $dir = rtrim($dir, "\\/");
        if (!is_dir($dir)) {
            return;
        }

        $htaccess = $dir . '/.htaccess';
        if (!is_file($htaccess)) {
            $rules = implode("\n", [
                '# PostVault security protection - deny direct HTTP access',
                'Options -Indexes',
                '<IfModule mod_authz_core.c>',
                '    Require all denied',
                '</IfModule>',
                '<IfModule !mod_authz_core.c>',
                '    Order deny,allow',
                '    Deny from all',
                '</IfModule>',
                '',
            ]);
            @file_put_contents($htaccess, $rules);
        }

        $web_config = $dir . '/web.config';
        if (!is_file($web_config)) {
            $xml = implode("\n", [
                '<?xml version="1.0" encoding="UTF-8"?>',
                '<configuration>',
                '  <system.webServer>',
                '    <authorization>',
                '      <deny users="*" />',
                '    </authorization>',
                '  </system.webServer>',
                '</configuration>',
                '',
            ]);
            @file_put_contents($web_config, $xml);
        }

        $index = $dir . '/index.php';
        if (!is_file($index)) {
            @file_put_contents($index, "<?php\n// Silence is golden.\n");
        }
    }

    /**
     * Build a safe, unguessable ZIP archive filename.
     */
    public function build_archive_filename(string $job_uuid): string
    {
        $site_slug = sanitize_title((string) wp_parse_url(home_url(), PHP_URL_HOST));
        if ($site_slug === '') {
            $site_slug = 'site';
        }
        $date = gmdate('Ymd-His');
        $short_hash = substr(hash_hmac('sha256', $job_uuid . $date, $this->storage_token()), 0, 10);
        return Security::sanitize_filename("postvault-{$site_slug}-{$date}-{$short_hash}.zip");
    }

    /**
     * Resolve and verify an archive file path strictly inside archives_dir().
     */
    public function resolve_archive_path(string $filename): ?string
    {
        $safe = basename($filename);
        if ($safe === '' || $safe === '.' || $safe === '..' || strtolower(pathinfo($safe, PATHINFO_EXTENSION)) !== 'zip') {
            return null;
        }
        $path = $this->archives_dir() . '/' . $safe;
        if (!Security::is_path_within($path, $this->archives_dir())) {
            return null;
        }
        return $path;
    }

    /**
     * Recursively delete a directory strictly within PostVault's storage root.
     */
    public function delete_directory(string $dir): bool
    {
        if (!is_dir($dir)) {
            return true;
        }
        if (!Security::is_path_within($dir, $this->base_dir())) {
            return false;
        }

        $items = @scandir($dir);
        if (!is_array($items)) {
            return false;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path) && !is_link($path)) {
                $this->delete_directory($path);
            } else {
                @unlink($path);
            }
        }

        return @rmdir($dir);
    }

    /**
     * Stream a local file safely to the browser in 64KB chunks.
     */
    public function stream_download(string $full_path, string $download_name, string $mime = 'application/zip'): void
    {
        if (!is_file($full_path) || !is_readable($full_path)) {
            wp_die(esc_html__('Requested file not found or unreadable.', 'postvault'), 404);
        }

        $size = (int) filesize($full_path);
        $safe_name = Security::sanitize_filename($download_name, 'postvault-backup.zip');

        while (ob_get_level() > 0) {
            @ob_end_clean();
        }

        nocache_headers();
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="' . $safe_name . '"');
        header('Content-Transfer-Encoding: binary');
        header('Content-Length: ' . $size);
        header('X-Content-Type-Options: nosniff');
        header('X-Robots-Tag: noindex, nofollow');

        $handle = @fopen($full_path, 'rb');
        if ($handle === false) {
            wp_die(esc_html__('Could not open archive stream.', 'postvault'), 500);
        }

        @set_time_limit(0);
        while (!feof($handle)) {
            $chunk = fread($handle, 65536);
            if ($chunk === false) {
                break;
            }
            echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            flush();
        }
        fclose($handle);
        exit;
    }

    /**
     * Calculate total bytes used inside a directory.
     */
    public function directory_size(string $dir): int
    {
        if ($dir === '' || !is_dir($dir) || !is_readable($dir)) {
            return 0;
        }
        $bytes = 0;
        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $bytes += (int) @$file->getSize();
                }
            }
        } catch (\Throwable $e) {
            return 0;
        }
        return $bytes;
    }

    /**
     * Clean stale temporary directories older than given hours (default 24h).
     */
    public function cleanup_stale_tmp(int $max_age_hours = 24): int
    {
        $tmp = $this->tmp_dir();
        if (!is_dir($tmp)) {
            return 0;
        }
        $cutoff = time() - ($max_age_hours * 3600);
        $removed = 0;
        $items = @scandir($tmp);
        if (!is_array($items)) {
            return 0;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..' || $item === '.htaccess' || $item === 'web.config' || $item === 'index.php') {
                continue;
            }
            $path = $tmp . '/' . $item;
            if (is_dir($path) && (int) @filemtime($path) < $cutoff) {
                if ($this->delete_directory($path)) {
                    $removed++;
                }
            }
        }
        return $removed;
    }
}
