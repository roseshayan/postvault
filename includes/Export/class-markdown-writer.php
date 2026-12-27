<?php
/**
 * Markdown writer generating clean .md articles with YAML frontmatter.
 *
 * @package PostVault\Export
 */

namespace PostVault\Export;

use PostVault\HtmlToMarkdown;
use PostVault\Security;

defined('ABSPATH') || exit;

final class MarkdownWriter
{
    /** @var HtmlToMarkdown */
    private $converter;

    public function __construct(HtmlToMarkdown $converter)
    {
        $this->converter = $converter;
    }

    /**
     * @param array<int,array<string,mixed>> $media_rows
     * @param array<string,string> $url_corrections
     */
    public function finalize(string $job_dir, array $media_rows, array $url_corrections = []): void
    {
        $md_dir = $job_dir . '/markdown';
        wp_mkdir_p($md_dir);

        $media_by_id = [];
        foreach ($media_rows as $m) {
            $media_by_id[(int) $m['id']] = $m;
        }

        $staging = $job_dir . '/_staging/posts.jsonl';
        if (!is_file($staging)) {
            return;
        }

        $in = fopen($staging, 'rb');
        if (!$in) {
            return;
        }

        while (($line = fgets($in)) !== false) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $post = json_decode($line, true);
            if (!is_array($post)) {
                continue;
            }
            $post = JsonWriter::apply_media_updates($post, $media_by_id, $url_corrections);

            $type_dir = $md_dir . '/' . Security::sanitize_filename((string) ($post['post_type'] ?? 'post'));
            wp_mkdir_p($type_dir);
            $slug = Security::sanitize_filename((string) ($post['slug'] ?: 'post-' . (int) $post['id']), 'post');
            $path = $type_dir . '/' . (int) $post['id'] . '-' . $slug . '.md';

            $categories = [];
            $tags = [];
            if (!empty($post['taxonomies']['category'])) {
                foreach ($post['taxonomies']['category'] as $term) {
                    $categories[] = (string) $term['name'];
                }
            }
            if (!empty($post['taxonomies']['post_tag'])) {
                foreach ($post['taxonomies']['post_tag'] as $term) {
                    $tags[] = (string) $term['name'];
                }
            }

            $body_md = !empty($post['content_markdown'])
                ? (string) $post['content_markdown']
                : $this->converter->convert((string) ($post['content_rewritten'] ?? ''));

            $frontmatter = [
                '---',
                'id: ' . (int) $post['id'],
                'post_type: ' . $this->yaml_str((string) $post['post_type']),
                'status: ' . $this->yaml_str((string) $post['status']),
                'title: ' . $this->yaml_str((string) $post['title']),
                'slug: ' . $this->yaml_str((string) $post['slug']),
                'excerpt: ' . $this->yaml_str((string) $post['excerpt']),
                'date_gmt: ' . $this->yaml_str((string) $post['date_gmt']),
                'date_jalali: ' . $this->yaml_str((string) ($post['date_jalali'] ?? '')),
                'author: ' . $this->yaml_str((string) ($post['author']['display_name'] ?? '')),
                'featured_image: ' . $this->yaml_str((string) ($post['featured_image']['rewritten_url'] ?? '')),
                'categories: ' . wp_json_encode($categories, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'tags: ' . wp_json_encode($tags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'seo_title: ' . $this->yaml_str((string) ($post['seo']['title'] ?? '')),
                'seo_description: ' . $this->yaml_str((string) ($post['seo']['description'] ?? '')),
                'word_count: ' . (int) ($post['word_count'] ?? 0),
                'reading_time_minutes: ' . (int) ($post['reading_time_minutes'] ?? 1),
                '---',
                '',
            ];

            file_put_contents($path, implode("\n", $frontmatter) . $body_md . "\n");
        }

        fclose($in);
    }

    private function yaml_str(string $val): string
    {
        return '"' . str_replace(['\\', '"', "\r", "\n"], ['\\\\', '\"', '', ' '], $val) . '"';
    }
}
