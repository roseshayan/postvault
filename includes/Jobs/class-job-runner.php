<?php
/**
 * Chunked resumable state-machine runner for PostVault export jobs.
 *
 * Phases:
 *   1. scan             - Snapshot matching post IDs and initialize workspace
 *   2. extract_posts    - Extract posts, meta, SEO, ACF, terms, comments & queue media in batches
 *   3. copy_media       - Copy/download queued media files in batches with SHA-256 deduplication
 *   4. finalize_exports - Assemble JSON/SQL/CSV/HTML/Markdown/WXR, report, importer kit, manifest
 *   5. package_zip      - Incrementally add exported files to ZIP archive
 *   6. completed        - Clean temp folder, update archive metadata, send notifications
 *
 * @package PostVault\Jobs
 */

namespace PostVault\Jobs;

use PostVault\Database;
use PostVault\Export\ExportManager;
use PostVault\Export\ZipPackager;
use PostVault\Logger;
use PostVault\PostExtractor;
use PostVault\MediaFetcher;
use PostVault\Storage;

defined('ABSPATH') || exit;

final class JobRunner
{
    /** @var Database */
    private $db;

    /** @var Storage */
    private $storage;

    /** @var Logger */
    private $logger;

    /** @var PostExtractor */
    private $post_extractor;

    /** @var MediaFetcher */
    private $media_fetcher;

    /** @var ExportManager */
    private $export_manager;

    /** @var ZipPackager */
    private $zip_packager;

    public function __construct(
        Database $db,
        Storage $storage,
        Logger $logger,
        PostExtractor $post_extractor,
        MediaFetcher $media_fetcher,
        ExportManager $export_manager
    ) {
        $this->db = $db;
        $this->storage = $storage;
        $this->logger = $logger;
        $this->post_extractor = $post_extractor;
        $this->media_fetcher = $media_fetcher;
        $this->export_manager = $export_manager;
        $this->zip_packager = new ZipPackager();
    }

    /**
     * Create a new export job in the database and return its job row.
     *
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    public function start_job(array $options, string $trigger_source = 'manual'): array
    {
        $this->storage->ensure_directories();
        $uuid = wp_generate_uuid4();
        $label = (string) ($options['label'] ?? '');
        if ($label === '') {
            $label = __('Backup', 'postvault') . ' ' . gmdate('Y-m-d H:i');
        }

        $job_id = $this->db->create_job([
            'job_uuid'       => $uuid,
            'label'          => $label,
            'mode'           => 'export',
            'status'         => 'running',
            'phase'          => 'scan',
            'trigger_source' => $trigger_source,
            'options'        => $options,
            'state'          => [
                'started_at'         => microtime(true),
                'post_ids'           => [],
                'post_offset'        => 0,
                'zip_files'          => [],
                'zip_offset'         => 0,
                'media_initial_urls' => [],
            ],
        ]);

        $this->logger->info(sprintf(__('Started export job #%d (%s)', 'postvault'), $job_id, $label), $job_id);
        return (array) $this->db->get_job($job_id);
    }

    /**
     * Advance a job by one chunked step. Returns updated status payload for UI/Cron.
     *
     * @return array<string,mixed>
     */
    public function tick(int $job_id): array
    {
        $job = $this->db->get_job($job_id);
        if (!$job) {
            return ['error' => true, 'message' => __('Job not found.', 'postvault')];
        }

        if (in_array((string) $job['status'], ['completed', 'failed', 'cancelled', 'paused'], true)) {
            return $this->format_progress($job);
        }

        $job_dir = $this->storage->job_dir((string) $job['job_uuid']);
        wp_mkdir_p($job_dir);
        $this->storage->harden_directory($job_dir);

        $phase = (string) $job['phase'];
        $options = (array) $job['options'];
        $state = (array) $job['state'];

        try {
            if ($phase === 'scan') {
                $job = $this->phase_scan($job, $options, $state);
            } elseif ($phase === 'extract_posts') {
                $job = $this->phase_extract_posts($job, $job_dir, $options, $state);
            } elseif ($phase === 'copy_media') {
                $job = $this->phase_copy_media($job, $job_dir, $options, $state);
            } elseif ($phase === 'finalize_exports') {
                $job = $this->phase_finalize($job, $job_dir, $state);
            } elseif ($phase === 'package_zip') {
                $job = $this->phase_package_zip($job, $job_dir, $options, $state);
            }
        } catch (\Throwable $e) {
            $this->db->update_job($job_id, [
                'status'        => 'failed',
                'error_message' => $e->getMessage(),
            ]);
            $this->logger->error(sprintf(__('Job #%d failed: %s', 'postvault'), $job_id, $e->getMessage()), $job_id);
            $job = (array) $this->db->get_job($job_id);
        }

        return $this->format_progress($job);
    }

    /**
     * Query matching post IDs matching configured filters.
     *
     * @param array<string,mixed> $options
     * @return int[]
     */
    public static function query_matching_post_ids(array $options): array
    {
        $args = [
            'post_type'      => (array) ($options['post_types'] ?? ['post']),
            'post_status'    => (array) ($options['post_statuses'] ?? ['publish']),
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'orderby'        => 'ID',
            'order'          => 'ASC',
            'no_found_rows'  => true,
            'cache_results'  => false,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ];

        if (!empty($options['date_from']) || !empty($options['date_to'])) {
            $date_q = ['inclusive' => true];
            if (!empty($options['date_from'])) {
                $date_q['after'] = (string) $options['date_from'] . ' 00:00:00';
            }
            if (!empty($options['date_to'])) {
                $date_q['before'] = (string) $options['date_to'] . ' 23:59:59';
            }
            $args['date_query'] = [$date_q];
        }

        if (!empty($options['category_ids'])) {
            $args['category__in'] = array_map('absint', (array) $options['category_ids']);
        }
        if (!empty($options['author_ids'])) {
            $args['author__in'] = array_map('absint', (array) $options['author_ids']);
        }
        if (!empty($options['include_ids'])) {
            $args['post__in'] = array_map('absint', (array) $options['include_ids']);
        }
        if (!empty($options['exclude_ids'])) {
            $args['post__not_in'] = array_map('absint', (array) $options['exclude_ids']);
        }
        if (!empty($options['search'])) {
            $args['s'] = (string) $options['search'];
        }

        $query = new \WP_Query($args);
        return array_values(array_map('intval', is_array($query->posts) ? $query->posts : []));
    }

    /**
     * @param array<string,mixed> $job
     * @param array<string,mixed> $options
     * @param array<string,mixed> $state
     * @return array<string,mixed>
     */
    private function phase_scan(array $job, array $options, array $state): array
    {
        $job_id = (int) $job['id'];
        $ids = self::query_matching_post_ids($options);

        $state['post_ids'] = $ids;
        $state['post_offset'] = 0;

        $next_phase = empty($ids) ? 'finalize_exports' : 'extract_posts';
        $this->db->update_job($job_id, [
            'status'      => 'running',
            'phase'       => $next_phase,
            'total_posts' => count($ids),
            'state'       => $state,
        ]);

        $this->logger->info(sprintf(__('Scan complete: %d matching items queued.', 'postvault'), count($ids)), $job_id);
        return (array) $this->db->get_job($job_id);
    }

    /**
     * @param array<string,mixed> $job
     * @param array<string,mixed> $options
     * @param array<string,mixed> $state
     * @return array<string,mixed>
     */
    private function phase_extract_posts(array $job, string $job_dir, array $options, array $state): array
    {
        $job_id = (int) $job['id'];
        $ids = (array) ($state['post_ids'] ?? []);
        $offset = (int) ($state['post_offset'] ?? 0);
        $batch_size = max(5, min(200, (int) ($options['batch_size'] ?? 25)));
        $slice = array_slice($ids, $offset, $batch_size);

        $extracted = [];
        $initial_urls = (array) ($state['media_initial_urls'] ?? []);

        foreach ($slice as $post_id) {
            $post = get_post((int) $post_id);
            if (!$post instanceof \WP_Post) {
                continue;
            }
            $record = $this->post_extractor->extract($post, $options, $this->db, $job_id);
            $extracted[] = $record;

            // Track initial rewritten URL per media_id so dedupe/rename corrections can patch exports.
            foreach ((array) ($record['media'] ?? []) as $ref) {
                $mid = (string) (int) ($ref['media_id'] ?? 0);
                if ($mid !== '0' && !isset($initial_urls[$mid])) {
                    $initial_urls[$mid] = (string) ($ref['rewritten_url'] ?? '');
                }
            }
        }

        if (!empty($extracted)) {
            $this->export_manager->stage_posts($job_dir, $extracted);
        }

        $new_offset = $offset + count($slice);
        $media_counts = $this->db->get_media_counts($job_id);
        $state['post_offset'] = $new_offset;
        $state['media_initial_urls'] = $initial_urls;

        $done = $new_offset >= count($ids);
        $next_phase = $done ? (!empty($options['include_media']) && $media_counts['total'] > 0 ? 'copy_media' : 'finalize_exports') : 'extract_posts';

        $this->db->update_job($job_id, [
            'phase'           => $next_phase,
            'processed_posts' => min(count($ids), $new_offset),
            'total_media'     => $media_counts['total'],
            'state'           => $state,
        ]);

        if ($done) {
            $this->logger->info(
                sprintf(__('Extracted %d posts and queued %d unique media items.', 'postvault'), count($ids), $media_counts['total']),
                $job_id
            );
        }

        return (array) $this->db->get_job($job_id);
    }

    /**
     * @param array<string,mixed> $job
     * @param array<string,mixed> $options
     * @param array<string,mixed> $state
     * @return array<string,mixed>
     */
    private function phase_copy_media(array $job, string $job_dir, array $options, array $state): array
    {
        $job_id = (int) $job['id'];
        $limit = max(5, min(100, (int) ($options['media_batch_size'] ?? 20)));
        $pending = $this->db->get_pending_media($job_id, $limit);

        foreach ($pending as $item) {
            $this->media_fetcher->fetch_into_workspace($job_id, $item, $job_dir, $options);
        }

        $counts = $this->db->get_media_counts($job_id);
        $processed = $counts['copied'] + $counts['deduped'] + $counts['missing'] + $counts['skipped'];
        $next_phase = $counts['pending'] === 0 ? 'finalize_exports' : 'copy_media';

        $this->db->update_job($job_id, [
            'phase'           => $next_phase,
            'total_media'     => $counts['total'],
            'processed_media' => $processed,
            'missing_media'   => $counts['missing'],
            'state'           => $state,
        ]);

        if ($next_phase === 'finalize_exports') {
            $this->logger->info(
                sprintf(
                    __('Media complete: %d copied, %d deduped, %d missing, %d skipped.', 'postvault'),
                    $counts['copied'],
                    $counts['deduped'],
                    $counts['missing'],
                    $counts['skipped']
                ),
                $job_id
            );
        }

        return (array) $this->db->get_job($job_id);
    }

    /**
     * @param array<string,mixed> $job
     * @param array<string,mixed> $state
     * @return array<string,mixed>
     */
    private function phase_finalize(array $job, string $job_dir, array $state): array
    {
        $job_id = (int) $job['id'];
        $summary = $this->export_manager->finalize_all($job, $job_dir);
        $zip_files = $this->zip_packager->collect_files($job_dir);
        $archive_name = $this->storage->build_archive_filename((string) $job['job_uuid']);

        $state['zip_files'] = $zip_files;
        $state['zip_offset'] = 0;

        $this->db->update_job($job_id, [
            'phase'            => 'package_zip',
            'archive_filename' => $archive_name,
            'summary'          => $summary,
            'state'            => $state,
        ]);

        $this->logger->info(sprintf(__('Finalized export files (%d files ready to zip).', 'postvault'), count($zip_files)), $job_id);
        return (array) $this->db->get_job($job_id);
    }

    /**
     * @param array<string,mixed> $job
     * @param array<string,mixed> $options
     * @param array<string,mixed> $state
     * @return array<string,mixed>
     */
    private function phase_package_zip(array $job, string $job_dir, array $options, array $state): array
    {
        $job_id = (int) $job['id'];
        $files = (array) ($state['zip_files'] ?? []);
        $offset = (int) ($state['zip_offset'] ?? 0);
        $slice = array_slice($files, $offset, 80);
        $archive_name = (string) $job['archive_filename'];
        $zip_path = $this->storage->archives_dir() . '/' . $archive_name;

        $this->zip_packager->add_batch(
            $job_dir,
            $zip_path,
            $slice,
            $offset === 0,
            (string) ($options['zip_compression'] ?? 'deflate')
        );

        $new_offset = $offset + count($slice);
        $state['zip_offset'] = $new_offset;

        if ($new_offset >= count($files)) {
            $zip_size = is_file($zip_path) ? (int) filesize($zip_path) : 0;
            $zip_sha = is_file($zip_path) ? (string) hash_file('sha256', $zip_path) : '';

            // Free temp workspace now that archive is complete.
            $this->storage->delete_directory($job_dir);

            $summary = (array) $job['summary'];
            $summary['archive_size'] = $zip_size;
            $summary['archive_sha256'] = $zip_sha;
            $summary['duration_seconds'] = max(0.0, microtime(true) - (float) ($state['started_at'] ?? microtime(true)));

            $this->db->update_job($job_id, [
                'status'       => 'completed',
                'phase'        => 'completed',
                'archive_size' => $zip_size,
                'archive_sha256' => $zip_sha,
                'summary'      => $summary,
                'state'        => ['completed_at' => gmdate('c')],
                'completed_at' => gmdate('Y-m-d H:i:s'),
            ]);

            $this->logger->success(sprintf(__('Backup completed: %s', 'postvault'), $archive_name), $job_id);
        } else {
            $this->db->update_job($job_id, ['state' => $state]);
        }

        return (array) $this->db->get_job($job_id);
    }

    /**
     * Format job row into a compact JSON progress payload for admin UI.
     *
     * @param array<string,mixed> $job
     * @return array<string,mixed>
     */
    public function format_progress(array $job): array
    {
        $phase = (string) ($job['phase'] ?? 'scan');
        $status = (string) ($job['status'] ?? 'pending');
        $total_posts = max(0, (int) ($job['total_posts'] ?? 0));
        $proc_posts = max(0, (int) ($job['processed_posts'] ?? 0));
        $total_media = max(0, (int) ($job['total_media'] ?? 0));
        $proc_media = max(0, (int) ($job['processed_media'] ?? 0));
        $state = (array) ($job['state'] ?? []);

        $percent = 0;
        if ($status === 'completed') {
            $percent = 100;
        } elseif ($phase === 'scan') {
            $percent = 5;
        } elseif ($phase === 'extract_posts') {
            $ratio = $total_posts > 0 ? ($proc_posts / $total_posts) : 1;
            $percent = 5 + (int) round($ratio * 40);
        } elseif ($phase === 'copy_media') {
            $ratio = $total_media > 0 ? ($proc_media / $total_media) : 1;
            $percent = 45 + (int) round($ratio * 35);
        } elseif ($phase === 'finalize_exports') {
            $percent = 85;
        } elseif ($phase === 'package_zip') {
            $ztotal = count((array) ($state['zip_files'] ?? []));
            $zoff = (int) ($state['zip_offset'] ?? 0);
            $ratio = $ztotal > 0 ? ($zoff / $ztotal) : 1;
            $percent = 88 + (int) round($ratio * 11);
        }

        $phase_labels = [
            'scan'             => __('Scanning matching posts...', 'postvault'),
            'extract_posts'    => __('Extracting articles and metadata...', 'postvault'),
            'copy_media'       => __('Collecting and deduplicating media files...', 'postvault'),
            'finalize_exports' => __('Generating JSON, SQL, CSV, Markdown and manifest...', 'postvault'),
            'package_zip'      => __('Packaging ZIP archive...', 'postvault'),
            'completed'        => __('Backup completed successfully.', 'postvault'),
        ];

        return [
            'job_id'           => (int) $job['id'],
            'job_uuid'         => (string) $job['job_uuid'],
            'label'            => (string) $job['label'],
            'status'           => $status,
            'phase'            => $phase,
            'phase_label'      => $phase_labels[$phase] ?? $phase,
            'percent'          => min(100, max(0, $percent)),
            'total_posts'      => $total_posts,
            'processed_posts'  => $proc_posts,
            'total_media'      => $total_media,
            'processed_media'  => $proc_media,
            'missing_media'    => (int) ($job['missing_media'] ?? 0),
            'archive_filename' => (string) ($job['archive_filename'] ?? ''),
            'archive_size'     => (int) ($job['archive_size'] ?? 0),
            'archive_sha256'   => (string) ($job['archive_sha256'] ?? ''),
            'error_message'    => (string) ($job['error_message'] ?? ''),
            'summary'          => (array) ($job['summary'] ?? []),
            'done'             => in_array($status, ['completed', 'failed', 'cancelled'], true),
        ];
    }

    public function pause_job(int $job_id): bool
    {
        return $this->db->update_job($job_id, ['status' => 'paused']);
    }

    public function resume_job(int $job_id): bool
    {
        $job = $this->db->get_job($job_id);
        if (!$job || (string) $job['status'] !== 'paused') {
            return false;
        }
        return $this->db->update_job($job_id, ['status' => 'running']);
    }

    public function cancel_job(int $job_id): bool
    {
        $job = $this->db->get_job($job_id);
        if (!$job) {
            return false;
        }
        $this->storage->delete_directory($this->storage->job_dir((string) $job['job_uuid']));
        $this->db->update_job($job_id, ['status' => 'cancelled']);
        $this->logger->warning(sprintf(__('Job #%d was cancelled by user.', 'postvault'), $job_id), $job_id);
        return true;
    }
}
