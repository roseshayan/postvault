<?php
/**
 * JSON export writer: streams JSONL per batch, then finalizes posts.json
 * (or chunked parts), per-post JSONs, taxonomies, authors, comments, media_map, and schema.json.
 *
 * @package PostVault\Export
 */

namespace PostVault\Export;

use PostVault\Security;

defined('ABSPATH') || exit;

final class JsonWriter
{
    /**
     * Append a batch of extracted post records to the job's JSONL staging buffer.
     *
     * @param array<int,array<string,mixed>> $posts
     */
    public function append_staging(string $job_dir, array $posts): void
    {
        $staging = $job_dir . '/_staging';
        wp_mkdir_p($staging);
        $file = $staging . '/posts.jsonl';

        $fh = @fopen($file, 'ab');
        if (!$fh) {
            return;
        }
        foreach ($posts as $post) {
            $line = wp_json_encode($post, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($line !== false) {
                fwrite($fh, $line . "\n");
            }
        }
        fclose($fh);
    }

    /**
     * Finalize structured JSON export files from staging JSONL.
     *
     * @param array<string,mixed> $options
     * @param array<int,array<string,mixed>> $media_rows
     * @param array<string,string> $url_corrections
     */
    public function finalize(string $job_dir, array $options, array $media_rows, array $url_corrections = []): array
    {
        $json_dir = $job_dir . '/json';
        wp_mkdir_p($json_dir);

        $staging_file = $job_dir . '/_staging/posts.jsonl';
        $chunk_size = (int) ($options['json_chunk_size'] ?? 0);
        $per_post = !empty($options['include_per_post_json']);

        $authors_map = [];
        $taxonomies_map = [];
        $all_comments = [];
        $media_by_id = [];
        foreach ($media_rows as $m) {
            $media_by_id[(int) $m['id']] = $m;
        }

        $part_index = 1;
        $part_files = [];
        $part_count = 0;
        $total_posts = 0;
        $current_fh = null;

        $open_part = function () use (&$current_fh, &$part_index, &$part_files, &$part_count, $json_dir, $chunk_size): void {
            if ($chunk_size > 0) {
                $name = sprintf('posts-part-%03d.json', $part_index);
            } else {
                $name = 'posts.json';
            }
            $part_files[] = 'json/' . $name;
            $current_fh = fopen($json_dir . '/' . $name, 'wb');
            if ($current_fh) {
                fwrite($current_fh, "[\n");
            }
            $part_count = 0;
        };

        $close_part = function () use (&$current_fh, &$part_index): void {
            if ($current_fh) {
                fwrite($current_fh, "\n]\n");
                fclose($current_fh);
                $current_fh = null;
                $part_index++;
            }
        };

        $open_part();

        if (is_file($staging_file)) {
            $in = fopen($staging_file, 'rb');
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

                    $post = self::apply_media_updates($post, $media_by_id, $url_corrections);

                    if ($chunk_size > 0 && $part_count >= $chunk_size) {
                        $close_part();
                        $open_part();
                    }

                    $encoded = wp_json_encode($post, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    if ($current_fh && $encoded !== false) {
                        if ($part_count > 0) {
                            fwrite($current_fh, ",\n");
                        }
                        fwrite($current_fh, $encoded);
                    }

                    if ($per_post) {
                        $type_dir = $json_dir . '/per-post/' . Security::sanitize_filename((string) ($post['post_type'] ?? 'post'));
                        wp_mkdir_p($type_dir);
                        $slug = Security::sanitize_filename((string) ($post['slug'] ?: 'post-' . (int) $post['id']), 'post');
                        $pp_file = $type_dir . '/' . (int) $post['id'] . '-' . $slug . '.json';
                        file_put_contents($pp_file, (string) $encoded);
                    }

                    if (!empty($post['author']) && is_array($post['author'])) {
                        $authors_map[(int) $post['author']['id']] = $post['author'];
                    }

                    if (!empty($post['taxonomies']) && is_array($post['taxonomies'])) {
                        foreach ($post['taxonomies'] as $tax_slug => $terms) {
                            foreach ($terms as $term) {
                                $tid = (int) $term['id'];
                                $taxonomies_map[$tax_slug][$tid] = $term;
                            }
                        }
                    }

                    if (!empty($post['comments']) && is_array($post['comments'])) {
                        foreach ($post['comments'] as $comment) {
                            $all_comments[] = $comment;
                        }
                    }

                    $part_count++;
                    $total_posts++;
                }
                fclose($in);
            }
        }

        $close_part();

        if ($chunk_size > 0) {
            file_put_contents(
                $json_dir . '/index.json',
                (string) wp_json_encode([
                    'total_posts' => $total_posts,
                    'chunk_size'  => $chunk_size,
                    'parts'       => $part_files,
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            );
        }

        if (!empty($options['include_authors'])) {
            file_put_contents(
                $json_dir . '/authors.json',
                (string) wp_json_encode(array_values($authors_map), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            );
        }

        if (!empty($options['include_taxonomies'])) {
            $normalized_tax = [];
            foreach ($taxonomies_map as $slug => $terms) {
                $normalized_tax[$slug] = array_values($terms);
            }
            file_put_contents(
                $json_dir . '/taxonomies.json',
                (string) wp_json_encode($normalized_tax, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            );
        }

        if (!empty($options['include_comments'])) {
            file_put_contents(
                $json_dir . '/comments.json',
                (string) wp_json_encode($all_comments, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            );
        }

        $clean_media = [];
        foreach ($media_rows as $m) {
            $clean_media[] = [
                'id'               => (int) $m['id'],
                'attachment_id'    => (int) $m['attachment_id'],
                'source_url'       => (string) $m['source_url'],
                'archive_rel_path' => (string) $m['archive_rel_path'],
                'rewritten_url'    => (string) $m['rewritten_url'],
                'is_external'      => (bool) $m['is_external'],
                'status'           => (string) $m['status'],
                'error_reason'     => (string) $m['error_reason'],
                'mime_type'        => (string) $m['mime_type'],
                'file_size'        => (int) $m['file_size'],
                'width'            => (int) $m['width'],
                'height'           => (int) $m['height'],
                'sha256'           => (string) $m['sha256'],
                'alt_text'         => (string) $m['alt_text'],
                'caption'          => (string) $m['caption'],
                'title'            => (string) $m['title'],
                'roles'            => $m['roles'] ?? [],
                'referenced_by'    => $m['referenced_by'] ?? [],
            ];
        }

        file_put_contents(
            $json_dir . '/media_map.json',
            (string) wp_json_encode($clean_media, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );

        file_put_contents(
            $json_dir . '/schema.json',
            (string) wp_json_encode($this->build_json_schema(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );

        return [
            'posts_count'      => $total_posts,
            'authors_count'    => count($authors_map),
            'taxonomies_count' => array_sum(array_map('count', $taxonomies_map)),
            'comments_count'   => count($all_comments),
            'parts'            => $part_files,
        ];
    }

    /**
     * Synchronize final media status, dimensions, SHA-256, and deduplicated rewritten URLs onto a post record.
     *
     * @param array<string,mixed> $post
     * @param array<int,array<string,mixed>> $media_by_id
     * @param array<string,string> $url_corrections
     * @return array<string,mixed>
     */
    public static function apply_media_updates(array $post, array $media_by_id, array $url_corrections): array
    {
        if (!empty($url_corrections)) {
            if (!empty($post['content_rewritten'])) {
                $post['content_rewritten'] = strtr((string) $post['content_rewritten'], $url_corrections);
            }
            if (!empty($post['content_markdown'])) {
                $post['content_markdown'] = strtr((string) $post['content_markdown'], $url_corrections);
            }
        }

        if (!empty($post['media']) && is_array($post['media'])) {
            foreach ($post['media'] as &$ref) {
                $mid = (int) ($ref['media_id'] ?? 0);
                if ($mid > 0 && isset($media_by_id[$mid])) {
                    $m = $media_by_id[$mid];
                    $ref['archive_rel_path'] = (string) $m['archive_rel_path'];
                    $ref['rewritten_url'] = (string) $m['rewritten_url'];
                    $ref['status'] = (string) $m['status'];
                    $ref['mime_type'] = (string) $m['mime_type'];
                    $ref['file_size'] = (int) $m['file_size'];
                    $ref['width'] = (int) $m['width'];
                    $ref['height'] = (int) $m['height'];
                    $ref['sha256'] = (string) $m['sha256'];
                }
            }
            unset($ref);
        }

        if (!empty($post['featured_image']) && is_array($post['featured_image'])) {
            $mid = (int) ($post['featured_image']['media_id'] ?? 0);
            if ($mid > 0 && isset($media_by_id[$mid])) {
                $m = $media_by_id[$mid];
                $post['featured_image']['archive_rel_path'] = (string) $m['archive_rel_path'];
                $post['featured_image']['rewritten_url'] = (string) $m['rewritten_url'];
                $post['featured_image']['status'] = (string) $m['status'];
                $post['featured_image']['mime_type'] = (string) $m['mime_type'];
                $post['featured_image']['file_size'] = (int) $m['file_size'];
                $post['featured_image']['width'] = (int) $m['width'];
                $post['featured_image']['height'] = (int) $m['height'];
                $post['featured_image']['sha256'] = (string) $m['sha256'];
            }
        }

        return $post;
    }

    /**
     * Describe PostVault JSON export structure (JSON Schema Draft 2020-12).
     *
     * @return array<string,mixed>
     */
    private function build_json_schema(): array
    {
        return [
            '$schema'     => 'https://json-schema.org/draft/2020-12/schema',
            'title'       => 'PostVault Article Export Record',
            'description' => 'Normalized article record generated by PostVault WordPress Plugin for custom PHP migrations.',
            'type'        => 'object',
            'required'    => ['id', 'post_type', 'status', 'slug', 'title', 'content_rewritten', 'date_gmt'],
            'properties'  => [
                'id'                   => ['type' => 'integer'],
                'post_type'            => ['type' => 'string'],
                'status'               => ['type' => 'string'],
                'slug'                 => ['type' => 'string'],
                'title'                => ['type' => 'string'],
                'excerpt'              => ['type' => 'string'],
                'content_rewritten'    => ['type' => 'string'],
                'content_raw'          => ['type' => 'string'],
                'content_markdown'     => ['type' => 'string'],
                'permalink'            => ['type' => 'string'],
                'date_gmt'             => ['type' => 'string'],
                'date_local'           => ['type' => 'string'],
                'date_jalali'          => ['type' => 'string'],
                'modified_gmt'         => ['type' => 'string'],
                'word_count'           => ['type' => 'integer'],
                'reading_time_minutes' => ['type' => 'integer'],
                'author'               => ['type' => ['object', 'null']],
                'taxonomies'           => ['type' => 'object'],
                'featured_image'       => ['type' => ['object', 'null']],
                'media'                => ['type' => 'array'],
                'comments'             => ['type' => 'array'],
                'seo'                  => ['type' => 'object'],
                'acf'                  => ['type' => 'object'],
                'meta'                 => ['type' => 'object'],
            ],
        ];
    }
}
