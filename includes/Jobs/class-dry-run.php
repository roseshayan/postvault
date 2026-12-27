<?php
/**
 * Non-destructive Dry-Run preview & broken media auditor.
 *
 * @package PostVault\Jobs
 */

namespace PostVault\Jobs;

use PostVault\Jalali;
use PostVault\MediaExtractor;
use PostVault\PostExtractor;

defined('ABSPATH') || exit;

final class DryRun
{
    /** @var MediaExtractor */
    private $media_extractor;

    /** @var PostExtractor */
    private $post_extractor;

    public function __construct(MediaExtractor $media_extractor, PostExtractor $post_extractor)
    {
        $this->media_extractor = $media_extractor;
        $this->post_extractor = $post_extractor;
    }

    /**
     * Audit matching posts without writing archives or copying files.
     *
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    public function analyze(array $options, int $sample_limit = 200): array
    {
        $ids = JobRunner::query_matching_post_ids($options);
        $total_matching = count($ids);
        $scan_ids = array_slice($ids, 0, max(1, min(1000, $sample_limit)));

        $by_type = [];
        $by_status = [];
        $unique_media = [];
        $missing = [];
        $external = [];
        $estimated_bytes = 0;
        $sample_json = null;

        foreach ($scan_ids as $idx => $post_id) {
            $post = get_post($post_id);
            if (!$post instanceof \WP_Post) {
                continue;
            }
            $by_type[$post->post_type] = ($by_type[$post->post_type] ?? 0) + 1;
            $by_status[$post->post_status] = ($by_status[$post->post_status] ?? 0) + 1;

            if ($idx === 0) {
                $sample_options = $options;
                $sample_options['formats'] = ['json'];
                $sample_json = $this->post_extractor->extract($post, $sample_options);
            }

            if (empty($options['include_media'])) {
                continue;
            }

            $candidates = $this->media_extractor->extract_for_post($post, $options);
            foreach ($candidates as $cand) {
                $url = (string) $cand['source_url'];
                if (isset($unique_media[$url])) {
                    continue;
                }
                $unique_media[$url] = true;

                $local = (string) $cand['local_source_path'];
                if ($local !== '' && is_file($local)) {
                    $estimated_bytes += (int) (@filesize($local) ?: 0);
                } elseif (!empty($cand['is_external'])) {
                    $external[] = [
                        'post_id'    => $post_id,
                        'post_title' => (string) $post->post_title,
                        'url'        => $url,
                        'role'       => (string) $cand['role'],
                    ];
                } else {
                    $missing[] = [
                        'post_id'    => $post_id,
                        'post_title' => (string) $post->post_title,
                        'url'        => $url,
                        'role'       => (string) $cand['role'],
                        'reason'     => __('Local file not found on disk', 'postvault'),
                    ];
                }
            }
        }

        // Extrapolate estimated size if sampling a subset of a large site.
        $extrapolated_bytes = $estimated_bytes;
        if ($total_matching > count($scan_ids) && count($scan_ids) > 0) {
            $extrapolated_bytes = (int) round(($estimated_bytes / count($scan_ids)) * $total_matching);
        }

        return [
            'total_matching'       => $total_matching,
            'scanned_count'        => count($scan_ids),
            'is_sampled'           => $total_matching > count($scan_ids),
            'by_type'              => $by_type,
            'by_status'            => $by_status,
            'unique_media_count'   => count($unique_media),
            'estimated_bytes'      => $extrapolated_bytes,
            'estimated_size_human' => Jalali::format_bytes($extrapolated_bytes),
            'missing_count'        => count($missing),
            'missing_items'        => array_slice($missing, 0, 50),
            'external_count'       => count($external),
            'external_items'       => array_slice($external, 0, 30),
            'sample_post'          => $sample_json,
        ];
    }
}
