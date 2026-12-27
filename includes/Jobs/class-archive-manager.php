<?php
/**
 * Manages completed backup archives: listing, integrity verification, report reading,
 * deletion, and retention pruning.
 *
 * @package PostVault\Jobs
 */

namespace PostVault\Jobs;

use PostVault\Database;
use PostVault\Export\ZipPackager;
use PostVault\Logger;
use PostVault\Storage;

defined('ABSPATH') || exit;

final class ArchiveManager
{
    /** @var Database */
    private $db;

    /** @var Storage */
    private $storage;

    /** @var Logger */
    private $logger;

    public function __construct(Database $db, Storage $storage, Logger $logger)
    {
        $this->db = $db;
        $this->storage = $storage;
        $this->logger = $logger;
    }

    /**
     * List archives enriched with disk-existence flags.
     *
     * @return array<int,array<string,mixed>>
     */
    public function list_archives(string $search = '', int $limit = 50): array
    {
        $jobs = $this->db->list_jobs([
            'mode'        => 'export',
            'has_archive' => true,
            'search'      => $search,
            'limit'       => $limit,
        ]);

        foreach ($jobs as &$job) {
            $path = $this->storage->resolve_archive_path((string) $job['archive_filename']);
            $job['file_exists'] = $path !== null && is_file($path);
        }
        unset($job);

        return $jobs;
    }

    /**
     * Verify SHA-256 manifest checksums inside an archive ZIP.
     *
     * @return array<string,mixed>
     */
    public function verify(int $job_id): array
    {
        $job = $this->db->get_job($job_id);
        if (!$job || empty($job['archive_filename'])) {
            return ['ok' => false, 'message' => __('Archive not found.', 'postvault')];
        }
        $path = $this->storage->resolve_archive_path((string) $job['archive_filename']);
        if ($path === null || !is_file($path)) {
            return ['ok' => false, 'message' => __('Archive ZIP file is missing from disk.', 'postvault')];
        }

        $result = ZipPackager::verify_archive($path);
        if (!empty($result['ok'])) {
            $this->logger->success(sprintf(__('Integrity verified for archive #%d (%d files).', 'postvault'), $job_id, (int) ($result['verified'] ?? 0)), $job_id);
        } else {
            $this->logger->error(sprintf(__('Integrity check failed for archive #%d.', 'postvault'), $job_id), $job_id);
        }

        return $result;
    }

    /**
     * Extract report.json from an archive for viewing inside the admin modal.
     *
     * @return array<string,mixed>|null
     */
    public function read_report(int $job_id): ?array
    {
        $job = $this->db->get_job($job_id);
        if (!$job || empty($job['archive_filename'])) {
            return null;
        }
        $path = $this->storage->resolve_archive_path((string) $job['archive_filename']);
        if ($path === null || !is_file($path) || !class_exists('ZipArchive')) {
            return null;
        }
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return null;
        }
        $raw = $zip->getFromName('report.json');
        $zip->close();
        if (!is_string($raw)) {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Delete an archive ZIP and its database records safely.
     */
    public function delete(int $job_id): bool
    {
        $job = $this->db->get_job($job_id);
        if (!$job) {
            return false;
        }
        if (!empty($job['archive_filename'])) {
            $path = $this->storage->resolve_archive_path((string) $job['archive_filename']);
            if ($path !== null && is_file($path)) {
                @unlink($path);
            }
        }
        $this->storage->delete_directory($this->storage->job_dir((string) $job['job_uuid']));
        $deleted = $this->db->delete_job($job_id);
        if ($deleted) {
            $this->logger->info(sprintf(__('Deleted backup archive #%d (%s).', 'postvault'), $job_id, (string) $job['archive_filename']));
        }
        return $deleted;
    }

    /**
     * Prune completed archives beyond retention count or age limits.
     */
    public function apply_retention(int $keep_count = 10, int $max_days = 0): int
    {
        $jobs = $this->db->list_jobs([
            'mode'        => 'export',
            'status'      => 'completed',
            'has_archive' => true,
            'limit'       => 200,
        ]);

        $removed = 0;
        $cutoff = $max_days > 0 ? time() - ($max_days * 86400) : 0;

        foreach ($jobs as $index => $job) {
            $over_count = $keep_count > 0 && $index >= $keep_count;
            $created_ts = strtotime((string) $job['created_at']);
            $over_age = $cutoff > 0 && $created_ts && $created_ts < $cutoff;

            if ($over_count || $over_age) {
                if ($this->delete((int) $job['id'])) {
                    $removed++;
                }
            }
        }

        return $removed;
    }
}
