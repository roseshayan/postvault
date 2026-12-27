<?php
/**
 * Incremental batched ZipArchive packer preventing PHP timeouts and memory spikes.
 *
 * @package PostVault\Export
 */

namespace PostVault\Export;

use PostVault\Security;

defined('ABSPATH') || exit;

final class ZipPackager
{
    /**
     * Collect ordered list of relative file paths to include in the archive.
     *
     * @return string[]
     */
    public function collect_files(string $job_dir): array
    {
        $base = Security::normalize_slash(rtrim($job_dir, "\\/")) . '/';
        $list = [];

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
                || in_array($rel, ['.htaccess', 'web.config', 'index.php'], true)
            ) {
                continue;
            }
            $list[] = $rel;
        }

        sort($list);
        return $list;
    }

    /**
     * Add a slice of files to the destination ZIP archive.
     *
     * @param string[] $relative_files
     */
    public function add_batch(string $job_dir, string $zip_path, array $relative_files, bool $create = false, string $compression = 'deflate'): bool
    {
        if (!class_exists('ZipArchive')) {
            throw new \RuntimeException('PHP ZipArchive extension is not available.');
        }

        $zip = new \ZipArchive();
        $flags = $create ? (\ZipArchive::CREATE | \ZipArchive::OVERWRITE) : \ZipArchive::CREATE;
        $opened = $zip->open($zip_path, $flags);
        if ($opened !== true) {
            throw new \RuntimeException('Failed to open ZIP archive for writing (code ' . $opened . ').');
        }

        $comp_method = $compression === 'store' ? \ZipArchive::CM_STORE : \ZipArchive::CM_DEFLATE;
        $media_exts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'zip', 'pdf'];

        foreach ($relative_files as $rel) {
            $safe_rel = Security::sanitize_archive_path($rel);
            if ($safe_rel === '') {
                continue;
            }
            $full = $job_dir . '/' . $rel;
            if (!is_file($full) || !is_readable($full)) {
                continue;
            }
            $zip->addFile($full, $safe_rel);
            $ext = strtolower(pathinfo($safe_rel, PATHINFO_EXTENSION));
            if ($compression === 'store' || in_array($ext, $media_exts, true)) {
                $zip->setCompressionName($safe_rel, \ZipArchive::CM_STORE);
            } else {
                $zip->setCompressionName($safe_rel, $comp_method);
            }
        }

        return $zip->close();
    }

    /**
     * Verify every entry inside a ZIP archive against manifest.json SHA-256 checksums
     * while strictly checking against Zip Slip paths.
     *
     * @return array<string,mixed>
     */
    public static function verify_archive(string $zip_path): array
    {
        if (!class_exists('ZipArchive')) {
            return ['ok' => false, 'message' => 'ZipArchive extension missing'];
        }
        if (!is_file($zip_path)) {
            return ['ok' => false, 'message' => 'Archive file does not exist'];
        }

        $zip = new \ZipArchive();
        if ($zip->open($zip_path) !== true) {
            return ['ok' => false, 'message' => 'Archive could not be opened or is corrupted'];
        }

        // Guard against Zip Slip entry names.
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (strpos($name, "\0") !== false || preg_match('#(^|[/\\\\])\.\.([/\\\\]|$)#', $name) || preg_match('#^[a-zA-Z]:#', $name)) {
                $zip->close();
                return ['ok' => false, 'message' => 'Unsafe entry path detected inside archive: ' . $name];
            }
        }

        $manifest_raw = $zip->getFromName('manifest.json');
        if (!is_string($manifest_raw)) {
            $zip->close();
            return ['ok' => false, 'message' => 'manifest.json is missing from archive'];
        }

        $manifest = json_decode($manifest_raw, true);
        if (!is_array($manifest) || empty($manifest['files']) || !is_array($manifest['files'])) {
            $zip->close();
            return ['ok' => false, 'message' => 'manifest.json is invalid'];
        }

        $verified = 0;
        $mismatched = [];
        $missing = [];

        foreach ($manifest['files'] as $rel => $meta) {
            $stream = $zip->getStream((string) $rel);
            if (!$stream) {
                $missing[] = (string) $rel;
                continue;
            }
            $ctx = hash_init('sha256');
            while (!feof($stream)) {
                $buf = fread($stream, 65536);
                if ($buf === false) {
                    break;
                }
                hash_update($ctx, $buf);
            }
            fclose($stream);
            $actual = hash_final($ctx);
            $expected = (string) ($meta['sha256'] ?? '');
            if ($expected !== '' && !hash_equals($expected, $actual)) {
                $mismatched[] = (string) $rel;
            } else {
                $verified++;
            }
        }

        $zip->close();

        $ok = empty($missing) && empty($mismatched);
        return [
            'ok'         => $ok,
            'verified'   => $verified,
            'missing'    => $missing,
            'mismatched' => $mismatched,
            'file_count' => count($manifest['files']),
            'archive_sha256' => (string) hash_file('sha256', $zip_path),
        ];
    }
}
