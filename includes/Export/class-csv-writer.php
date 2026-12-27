<?php
/**
 * Excel-friendly UTF-8 BOM CSV export writer with formula injection protection.
 *
 * @package PostVault\Export
 */

namespace PostVault\Export;

use PostVault\Security;

defined('ABSPATH') || exit;

final class CsvWriter
{
    /**
     * Generate posts.csv, media.csv, taxonomies.csv, and comments.csv.
     *
     * @param array<int,array<string,mixed>> $media_rows
     * @param array<string,string> $url_corrections
     */
    public function finalize(string $job_dir, array $media_rows, array $url_corrections = []): void
    {
        $csv_dir = $job_dir . '/csv';
        wp_mkdir_p($csv_dir);

        $media_by_id = [];
        foreach ($media_rows as $m) {
            $media_by_id[(int) $m['id']] = $m;
        }

        $posts_fh = $this->open_csv($csv_dir . '/posts.csv');
        $tax_fh = $this->open_csv($csv_dir . '/taxonomies.csv');
        $comments_fh = $this->open_csv($csv_dir . '/comments.csv');

        if ($posts_fh) {
            fputcsv($posts_fh, ['id', 'post_type', 'status', 'slug', 'title', 'excerpt', 'author', 'date_gmt', 'date_jalali', 'featured_image_url', 'categories', 'tags', 'seo_title', 'seo_description', 'word_count', 'reading_time_minutes', 'comments_count', 'content_html'], ',', '"', '\\');
        }
        if ($tax_fh) {
            fputcsv($tax_fh, ['taxonomy', 'term_id', 'name', 'slug', 'parent_id', 'description'], ',', '"', '\\');
        }
        if ($comments_fh) {
            fputcsv($comments_fh, ['comment_id', 'post_id', 'parent_id', 'author_name', 'author_email', 'date_gmt', 'approved', 'content'], ',', '"', '\\');
        }

        $seen_terms = [];
        $staging = $job_dir . '/_staging/posts.jsonl';

        if (is_file($staging)) {
            $in = fopen($staging, 'rb');
            if ($in) {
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

                    $cat_names = [];
                    $tag_names = [];
                    if (!empty($post['taxonomies']) && is_array($post['taxonomies'])) {
                        foreach ($post['taxonomies'] as $tax_slug => $terms) {
                            foreach ($terms as $term) {
                                if ($tax_slug === 'category') {
                                    $cat_names[] = (string) $term['name'];
                                } elseif ($tax_slug === 'post_tag') {
                                    $tag_names[] = (string) $term['name'];
                                }
                                $tk = $tax_slug . ':' . (int) $term['id'];
                                if ($tax_fh && !isset($seen_terms[$tk])) {
                                    $seen_terms[$tk] = true;
                                    fputcsv($tax_fh, array_map([Security::class, 'safe_csv_cell'], [
                                        $tax_slug,
                                        (int) $term['id'],
                                        (string) $term['name'],
                                        (string) $term['slug'],
                                        (int) ($term['parent_id'] ?? 0),
                                        (string) ($term['description'] ?? ''),
                                    ]), ',', '"', '\\');
                                }
                            }
                        }
                    }

                    if ($posts_fh) {
                        fputcsv($posts_fh, array_map([Security::class, 'safe_csv_cell'], [
                            (int) $post['id'],
                            (string) $post['post_type'],
                            (string) $post['status'],
                            (string) $post['slug'],
                            (string) $post['title'],
                            (string) $post['excerpt'],
                            (string) ($post['author']['display_name'] ?? ''),
                            (string) $post['date_gmt'],
                            (string) ($post['date_jalali'] ?? ''),
                            (string) ($post['featured_image']['rewritten_url'] ?? ''),
                            implode(', ', $cat_names),
                            implode(', ', $tag_names),
                            (string) ($post['seo']['title'] ?? ''),
                            (string) ($post['seo']['description'] ?? ''),
                            (int) ($post['word_count'] ?? 0),
                            (int) ($post['reading_time_minutes'] ?? 1),
                            (int) ($post['comments_count'] ?? 0),
                            (string) ($post['content_rewritten'] ?? ''),
                        ]), ',', '"', '\\');
                    }

                    if ($comments_fh && !empty($post['comments']) && is_array($post['comments'])) {
                        foreach ($post['comments'] as $c) {
                            fputcsv($comments_fh, array_map([Security::class, 'safe_csv_cell'], [
                                (int) $c['id'],
                                (int) $post['id'],
                                (int) ($c['parent_id'] ?? 0),
                                (string) ($c['author_name'] ?? ''),
                                (string) ($c['author_email'] ?? ''),
                                (string) ($c['date_gmt'] ?? ''),
                                (string) ($c['approved'] ?? '1'),
                                (string) ($c['content'] ?? ''),
                            ]), ',', '"', '\\');
                        }
                    }
                }
                fclose($in);
            }
        }

        if ($posts_fh) {
            fclose($posts_fh);
        }
        if ($tax_fh) {
            fclose($tax_fh);
        }
        if ($comments_fh) {
            fclose($comments_fh);
        }

        $media_fh = $this->open_csv($csv_dir . '/media.csv');
        if ($media_fh) {
            fputcsv($media_fh, ['id', 'attachment_id', 'status', 'source_url', 'archive_rel_path', 'rewritten_url', 'mime_type', 'file_size', 'width', 'height', 'sha256', 'alt_text', 'roles', 'referenced_by', 'error_reason'], ',', '"', '\\');
            foreach ($media_rows as $m) {
                fputcsv($media_fh, array_map([Security::class, 'safe_csv_cell'], [
                    (int) $m['id'],
                    (int) $m['attachment_id'],
                    (string) $m['status'],
                    (string) $m['source_url'],
                    (string) $m['archive_rel_path'],
                    (string) $m['rewritten_url'],
                    (string) $m['mime_type'],
                    (int) $m['file_size'],
                    (int) $m['width'],
                    (int) $m['height'],
                    (string) $m['sha256'],
                    (string) $m['alt_text'],
                    implode(', ', (array) ($m['roles'] ?? [])),
                    implode(', ', (array) ($m['referenced_by'] ?? [])),
                    (string) $m['error_reason'],
                ]), ',', '"', '\\');
            }
            fclose($media_fh);
        }
    }

    /**
     * @return resource|false
     */
    private function open_csv(string $path)
    {
        $fh = fopen($path, 'wb');
        if ($fh) {
            // Write UTF-8 BOM so Microsoft Excel opens Persian characters correctly.
            fwrite($fh, "\xEF\xBB\xBF");
        }
        return $fh;
    }
}
