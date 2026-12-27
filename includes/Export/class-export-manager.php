<?php
/**
 * Orchestrates all export writers, media URL correction pass, ImporterKit bundling,
 * report generation, and manifest checksum generation.
 *
 * @package PostVault\Export
 */

namespace PostVault\Export;

use PostVault\Database;
use PostVault\HtmlToMarkdown;
use PostVault\I18n;

defined('ABSPATH') || exit;

final class ExportManager
{
    /** @var Database */
    private $db;

    /** @var JsonWriter */
    private $json_writer;

    /** @var SqlWriter */
    private $sql_writer;

    /** @var CsvWriter */
    private $csv_writer;

    /** @var HtmlWriter */
    private $html_writer;

    /** @var MarkdownWriter */
    private $markdown_writer;

    /** @var WxrWriter */
    private $wxr_writer;

    /** @var ReportWriter */
    private $report_writer;

    /** @var ManifestWriter */
    private $manifest_writer;

    public function __construct(Database $db, HtmlToMarkdown $markdown)
    {
        $this->db = $db;
        $this->json_writer = new JsonWriter();
        $this->sql_writer = new SqlWriter();
        $this->csv_writer = new CsvWriter();
        $this->html_writer = new HtmlWriter();
        $this->markdown_writer = new MarkdownWriter($markdown);
        $this->wxr_writer = new WxrWriter();
        $this->report_writer = new ReportWriter();
        $this->manifest_writer = new ManifestWriter();
    }

    /**
     * Append a batch of extracted posts to staging JSONL.
     *
     * @param array<int,array<string,mixed>> $posts
     */
    public function stage_posts(string $job_dir, array $posts): void
    {
        $this->json_writer->append_staging($job_dir, $posts);
    }

    /**
     * Finalize all selected formats, report, importer kit, and manifest.json.
     *
     * @param array<string,mixed> $job
     * @return array<string,mixed> Summary stats
     */
    public function finalize_all(array $job, string $job_dir): array
    {
        $job_id = (int) $job['id'];
        $options = (array) ($job['options'] ?? []);
        $state = (array) ($job['state'] ?? []);
        $formats = (array) ($options['formats'] ?? ['json']);
        $is_rtl = class_exists(I18n::class) ? I18n::is_rtl() : true;

        $media_rows = $this->db->get_all_media($job_id);
        $media_counts = $this->db->get_media_counts($job_id);

        // Compute any URL corrections caused by SHA-256 deduplication or filename collision renaming.
        $url_corrections = (array) ($state['initial_url_corrections'] ?? []);
        foreach ($media_rows as $m) {
            $orig = (string) ($m['source_url'] ?? '');
            $final_url = (string) ($m['rewritten_url'] ?? '');
            if ($orig !== '' && $final_url !== '' && !empty($options['rewrite_urls'])) {
                $url_corrections[$orig] = $final_url;
            }
        }
        // Filter out identity mappings.
        $effective_corrections = [];
        foreach ($url_corrections as $from => $to) {
            if ($from !== $to && strpos($from, 'http') !== 0) {
                $effective_corrections[$from] = $to;
            }
        }

        // Also check any original rewritten URL tracked during extraction.
        if (!empty($state['media_initial_urls']) && is_array($state['media_initial_urls'])) {
            foreach ($media_rows as $m) {
                $mid = (string) (int) $m['id'];
                if (isset($state['media_initial_urls'][$mid])) {
                    $initial = (string) $state['media_initial_urls'][$mid];
                    $final = (string) $m['rewritten_url'];
                    if ($initial !== '' && $final !== '' && $initial !== $final) {
                        $effective_corrections[$initial] = $final;
                    }
                }
            }
        }

        $json_stats = [];
        if (in_array('json', $formats, true)) {
            $json_stats = $this->json_writer->finalize($job_dir, $options, $media_rows, $effective_corrections);
        }
        if (in_array('sql', $formats, true)) {
            $this->sql_writer->finalize($job_dir, $options, $media_rows, $effective_corrections);
        }
        if (in_array('csv', $formats, true)) {
            $this->csv_writer->finalize($job_dir, $media_rows, $effective_corrections);
        }
        if (in_array('html', $formats, true)) {
            $this->html_writer->finalize($job_dir, $media_rows, $effective_corrections, $is_rtl);
        }
        if (in_array('markdown', $formats, true)) {
            $this->markdown_writer->finalize($job_dir, $media_rows, $effective_corrections);
        }
        if (in_array('wxr', $formats, true)) {
            $this->wxr_writer->finalize($job_dir, $media_rows, $effective_corrections);
        }

        if (!empty($options['include_importer_kit'])) {
            $this->copy_importer_kit($job_dir);
        }

        $started = (float) ($state['started_at'] ?? microtime(true));
        $summary = [
            'posts_count'      => (int) ($json_stats['posts_count'] ?? $job['processed_posts']),
            'authors_count'    => (int) ($json_stats['authors_count'] ?? 0),
            'taxonomies_count' => (int) ($json_stats['taxonomies_count'] ?? 0),
            'comments_count'   => (int) ($json_stats['comments_count'] ?? 0),
            'media_total'      => (int) $media_counts['total'],
            'media_copied'     => (int) $media_counts['copied'],
            'media_deduped'    => (int) $media_counts['deduped'],
            'media_missing'    => (int) $media_counts['missing'],
            'media_skipped'    => (int) $media_counts['skipped'],
            'media_bytes'      => (int) $media_counts['total_bytes'],
            'formats'          => $formats,
            'duration_seconds' => max(0.0, microtime(true) - $started),
            'peak_memory_mb'   => round(memory_get_peak_usage(true) / 1048576, 2),
        ];

        $this->report_writer->write($job_dir, $summary, $media_rows, $is_rtl);
        $this->manifest_writer->write($job_dir, (string) $job['job_uuid'], $options, $summary);

        return $summary;
    }

    /**
     * Bundle standalone PHP ImporterKit inside the export archive.
     */
    private function copy_importer_kit(string $job_dir): void
    {
        $source = POSTVAULT_DIR . 'includes/ImporterKit';
        $dest = $job_dir . '/importer';
        if (!is_dir($source)) {
            return;
        }
        wp_mkdir_p($dest);
        $items = @scandir($source);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $src_file = $source . '/' . $item;
            if (is_file($src_file)) {
                @copy($src_file, $dest . '/' . $item);
            }
        }
    }
}
