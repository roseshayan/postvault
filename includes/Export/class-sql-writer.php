<?php
/**
 * Clean utf8mb4 MySQL/MariaDB SQL export writer (schema.sql + data.sql).
 *
 * @package PostVault\Export
 */

namespace PostVault\Export;

use PostVault\Security;

defined('ABSPATH') || exit;

final class SqlWriter
{
    /**
     * Build schema.sql and data.sql from staging JSONL and finalized media registry.
     *
     * @param array<string,mixed> $options
     * @param array<int,array<string,mixed>> $media_rows
     * @param array<string,string> $url_corrections
     */
    public function finalize(string $job_dir, array $options, array $media_rows, array $url_corrections = []): void
    {
        $sql_dir = $job_dir . '/sql';
        wp_mkdir_p($sql_dir);

        $prefix = Security::sanitize_sql_prefix((string) ($options['sql_table_prefix'] ?? 'pv_'));
        file_put_contents($sql_dir . '/schema.sql', $this->build_schema($prefix));

        $fh = fopen($sql_dir . '/data.sql', 'wb');
        if (!$fh) {
            return;
        }

        fwrite($fh, "-- PostVault SQL Data Export\n");
        fwrite($fh, "-- Charset: utf8mb4\n");
        fwrite($fh, "SET NAMES utf8mb4;\n");
        fwrite($fh, "SET FOREIGN_KEY_CHECKS = 0;\n");
        fwrite($fh, "START TRANSACTION;\n\n");

        $media_by_id = [];
        foreach ($media_rows as $m) {
            $mid = (int) $m['id'];
            $media_by_id[$mid] = $m;
            $roles = wp_json_encode($m['roles'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            fwrite(
                $fh,
                sprintf(
                    "REPLACE INTO `%smedia` (`id`, `source_attachment_id`, `source_url`, `archive_rel_path`, `rewritten_url`, `mime_type`, `file_size`, `width`, `height`, `sha256`, `alt_text`, `caption`, `title`, `roles_json`, `is_external`, `status`) VALUES (%d, %d, %s, %s, %s, %s, %d, %d, %d, %s, %s, %s, %s, %s, %d, %s);\n",
                    $prefix,
                    $mid,
                    (int) $m['attachment_id'],
                    $this->quote((string) $m['source_url']),
                    $this->quote((string) $m['archive_rel_path']),
                    $this->quote((string) $m['rewritten_url']),
                    $this->quote((string) $m['mime_type']),
                    (int) $m['file_size'],
                    (int) $m['width'],
                    (int) $m['height'],
                    $this->quote((string) $m['sha256']),
                    $this->quote((string) $m['alt_text']),
                    $this->quote((string) $m['caption']),
                    $this->quote((string) $m['title']),
                    $this->quote((string) $roles),
                    !empty($m['is_external']) ? 1 : 0,
                    $this->quote((string) $m['status'])
                )
            );
        }

        fwrite($fh, "\n");
        $seen_authors = [];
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
                    $post_id = (int) $post['id'];

                    if (!empty($post['author']) && is_array($post['author'])) {
                        $aid = (int) $post['author']['id'];
                        if (!isset($seen_authors[$aid])) {
                            $seen_authors[$aid] = true;
                            $a = $post['author'];
                            fwrite(
                                $fh,
                                sprintf(
                                    "REPLACE INTO `%sauthors` (`id`, `username`, `nicename`, `display_name`, `first_name`, `last_name`, `email`, `url`, `bio`) VALUES (%d, %s, %s, %s, %s, %s, %s, %s, %s);\n",
                                    $prefix,
                                    $aid,
                                    $this->quote((string) ($a['username'] ?? '')),
                                    $this->quote((string) ($a['nicename'] ?? '')),
                                    $this->quote((string) ($a['display_name'] ?? '')),
                                    $this->quote((string) ($a['first_name'] ?? '')),
                                    $this->quote((string) ($a['last_name'] ?? '')),
                                    $this->quote((string) ($a['email'] ?? '')),
                                    $this->quote((string) ($a['url'] ?? '')),
                                    $this->quote((string) ($a['bio'] ?? ''))
                                )
                            );
                        }
                    }

                    $featured_media_id = !empty($post['featured_image']['media_id']) ? (int) $post['featured_image']['media_id'] : 'NULL';
                    $featured_url = !empty($post['featured_image']['rewritten_url']) ? (string) $post['featured_image']['rewritten_url'] : '';
                    $seo_json = wp_json_encode($post['seo'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                    fwrite(
                        $fh,
                        sprintf(
                            "REPLACE INTO `%sposts` (`id`, `post_type`, `status`, `slug`, `title`, `excerpt`, `content_html`, `content_raw`, `content_markdown`, `permalink`, `author_id`, `featured_media_id`, `featured_image_url`, `seo_json`, `word_count`, `reading_time_minutes`, `published_at_gmt`, `published_at_local`, `published_jalali`, `modified_at_gmt`, `menu_order`, `comment_status`) VALUES (%d, %s, %s, %s, %s, %s, %s, %s, %s, %s, %d, %s, %s, %s, %d, %d, %s, %s, %s, %s, %d, %s);\n",
                            $prefix,
                            $post_id,
                            $this->quote((string) $post['post_type']),
                            $this->quote((string) $post['status']),
                            $this->quote((string) $post['slug']),
                            $this->quote((string) $post['title']),
                            $this->quote((string) $post['excerpt']),
                            $this->quote((string) $post['content_rewritten']),
                            $this->quote((string) ($post['content_raw'] ?? '')),
                            $this->quote((string) ($post['content_markdown'] ?? '')),
                            $this->quote((string) ($post['permalink'] ?? '')),
                            (int) ($post['author_id'] ?? 0),
                            is_int($featured_media_id) ? (string) $featured_media_id : 'NULL',
                            $this->quote($featured_url),
                            $this->quote((string) $seo_json),
                            (int) ($post['word_count'] ?? 0),
                            (int) ($post['reading_time_minutes'] ?? 1),
                            $this->nullable_date((string) ($post['date_gmt'] ?? '')),
                            $this->nullable_date((string) ($post['date_local'] ?? '')),
                            $this->quote((string) ($post['date_jalali'] ?? '')),
                            $this->nullable_date((string) ($post['modified_gmt'] ?? '')),
                            (int) ($post['menu_order'] ?? 0),
                            $this->quote((string) ($post['comment_status'] ?? 'open'))
                        )
                    );

                    if (!empty($post['taxonomies']) && is_array($post['taxonomies'])) {
                        foreach ($post['taxonomies'] as $tax_slug => $terms) {
                            foreach ($terms as $term) {
                                $tid = (int) $term['id'];
                                $tk = $tax_slug . ':' . $tid;
                                if (!isset($seen_terms[$tk])) {
                                    $seen_terms[$tk] = true;
                                    fwrite(
                                        $fh,
                                        sprintf(
                                            "REPLACE INTO `%sterms` (`id`, `taxonomy`, `name`, `slug`, `parent_id`, `description`) VALUES (%d, %s, %s, %s, %d, %s);\n",
                                            $prefix,
                                            $tid,
                                            $this->quote((string) $tax_slug),
                                            $this->quote((string) $term['name']),
                                            $this->quote((string) $term['slug']),
                                            (int) ($term['parent_id'] ?? 0),
                                            $this->quote((string) ($term['description'] ?? ''))
                                        )
                                    );
                                }
                                fwrite(
                                    $fh,
                                    sprintf(
                                        "REPLACE INTO `%spost_terms` (`post_id`, `term_id`, `taxonomy`) VALUES (%d, %d, %s);\n",
                                        $prefix,
                                        $post_id,
                                        $tid,
                                        $this->quote((string) $tax_slug)
                                    )
                                );
                            }
                        }
                    }

                    if (!empty($post['media']) && is_array($post['media'])) {
                        foreach ($post['media'] as $mref) {
                            $mid = (int) ($mref['media_id'] ?? 0);
                            if ($mid > 0) {
                                fwrite(
                                    $fh,
                                    sprintf(
                                        "REPLACE INTO `%spost_media` (`post_id`, `media_id`, `role`) VALUES (%d, %d, %s);\n",
                                        $prefix,
                                        $post_id,
                                        $mid,
                                        $this->quote((string) ($mref['role'] ?? 'content'))
                                    )
                                );
                            }
                        }
                    }

                    if (!empty($post['comments']) && is_array($post['comments'])) {
                        foreach ($post['comments'] as $c) {
                            fwrite(
                                $fh,
                                sprintf(
                                    "REPLACE INTO `%scomments` (`id`, `post_id`, `parent_id`, `user_id`, `author_name`, `author_email`, `author_url`, `content`, `approved`, `created_at_gmt`) VALUES (%d, %d, %d, %d, %s, %s, %s, %s, %s, %s);\n",
                                    $prefix,
                                    (int) $c['id'],
                                    $post_id,
                                    (int) ($c['parent_id'] ?? 0),
                                    (int) ($c['user_id'] ?? 0),
                                    $this->quote((string) ($c['author_name'] ?? '')),
                                    $this->quote((string) ($c['author_email'] ?? '')),
                                    $this->quote((string) ($c['author_url'] ?? '')),
                                    $this->quote((string) ($c['content'] ?? '')),
                                    $this->quote((string) ($c['approved'] ?? '1')),
                                    $this->nullable_date((string) ($c['date_gmt'] ?? ''))
                                )
                            );
                        }
                    }

                    if (!empty($post['meta']) && is_array($post['meta'])) {
                        foreach ($post['meta'] as $mkey => $mval) {
                            $val_str = is_scalar($mval) ? (string) $mval : (string) wp_json_encode($mval, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                            fwrite(
                                $fh,
                                sprintf(
                                    "INSERT INTO `%spost_meta` (`post_id`, `meta_key`, `meta_value`) VALUES (%d, %s, %s);\n",
                                    $prefix,
                                    $post_id,
                                    $this->quote((string) $mkey),
                                    $this->quote($val_str)
                                )
                            );
                        }
                    }
                }
                fclose($in);
            }
        }

        fwrite($fh, "\nCOMMIT;\n");
        fwrite($fh, "SET FOREIGN_KEY_CHECKS = 1;\n");
        fclose($fh);
    }

    private function build_schema(string $prefix): string
    {
        return <<<SQL
-- PostVault Normalized Migration Schema
-- Engine: InnoDB / Charset: utf8mb4_unicode_ci
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `{$prefix}authors` (
  `id` BIGINT UNSIGNED NOT NULL,
  `username` VARCHAR(100) NOT NULL DEFAULT '',
  `nicename` VARCHAR(100) NOT NULL DEFAULT '',
  `display_name` VARCHAR(255) NOT NULL DEFAULT '',
  `first_name` VARCHAR(100) NOT NULL DEFAULT '',
  `last_name` VARCHAR(100) NOT NULL DEFAULT '',
  `email` VARCHAR(191) NOT NULL DEFAULT '',
  `url` VARCHAR(255) NOT NULL DEFAULT '',
  `bio` TEXT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_nicename` (`nicename`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{$prefix}terms` (
  `id` BIGINT UNSIGNED NOT NULL,
  `taxonomy` VARCHAR(64) NOT NULL,
  `name` VARCHAR(255) NOT NULL,
  `slug` VARCHAR(200) NOT NULL,
  `parent_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `description` TEXT NULL,
  PRIMARY KEY (`id`, `taxonomy`),
  KEY `idx_tax_slug` (`taxonomy`, `slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{$prefix}media` (
  `id` BIGINT UNSIGNED NOT NULL,
  `source_attachment_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `source_url` TEXT NOT NULL,
  `archive_rel_path` VARCHAR(500) NOT NULL DEFAULT '',
  `rewritten_url` VARCHAR(500) NOT NULL DEFAULT '',
  `mime_type` VARCHAR(100) NOT NULL DEFAULT '',
  `file_size` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `width` INT UNSIGNED NOT NULL DEFAULT 0,
  `height` INT UNSIGNED NOT NULL DEFAULT 0,
  `sha256` CHAR(64) NOT NULL DEFAULT '',
  `alt_text` VARCHAR(500) NOT NULL DEFAULT '',
  `caption` TEXT NULL,
  `title` VARCHAR(500) NOT NULL DEFAULT '',
  `roles_json` TEXT NULL,
  `is_external` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `status` VARCHAR(20) NOT NULL DEFAULT 'copied',
  PRIMARY KEY (`id`),
  KEY `idx_sha256` (`sha256`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{$prefix}posts` (
  `id` BIGINT UNSIGNED NOT NULL,
  `post_type` VARCHAR(40) NOT NULL DEFAULT 'post',
  `status` VARCHAR(20) NOT NULL DEFAULT 'publish',
  `slug` VARCHAR(200) NOT NULL,
  `title` VARCHAR(500) NOT NULL,
  `excerpt` TEXT NULL,
  `content_html` LONGTEXT NOT NULL,
  `content_raw` LONGTEXT NULL,
  `content_markdown` LONGTEXT NULL,
  `permalink` VARCHAR(500) NOT NULL DEFAULT '',
  `author_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `featured_media_id` BIGINT UNSIGNED NULL,
  `featured_image_url` VARCHAR(500) NOT NULL DEFAULT '',
  `seo_json` LONGTEXT NULL,
  `word_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `reading_time_minutes` INT UNSIGNED NOT NULL DEFAULT 1,
  `published_at_gmt` DATETIME NULL,
  `published_at_local` DATETIME NULL,
  `published_jalali` VARCHAR(40) NOT NULL DEFAULT '',
  `modified_at_gmt` DATETIME NULL,
  `menu_order` INT NOT NULL DEFAULT 0,
  `comment_status` VARCHAR(20) NOT NULL DEFAULT 'open',
  PRIMARY KEY (`id`),
  KEY `idx_type_status` (`post_type`, `status`),
  KEY `idx_slug` (`slug`),
  KEY `idx_published` (`published_at_gmt`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{$prefix}post_terms` (
  `post_id` BIGINT UNSIGNED NOT NULL,
  `term_id` BIGINT UNSIGNED NOT NULL,
  `taxonomy` VARCHAR(64) NOT NULL,
  PRIMARY KEY (`post_id`, `term_id`, `taxonomy`),
  KEY `idx_term` (`term_id`, `taxonomy`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{$prefix}post_media` (
  `post_id` BIGINT UNSIGNED NOT NULL,
  `media_id` BIGINT UNSIGNED NOT NULL,
  `role` VARCHAR(40) NOT NULL DEFAULT 'content',
  PRIMARY KEY (`post_id`, `media_id`, `role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{$prefix}comments` (
  `id` BIGINT UNSIGNED NOT NULL,
  `post_id` BIGINT UNSIGNED NOT NULL,
  `parent_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `user_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `author_name` VARCHAR(255) NOT NULL DEFAULT '',
  `author_email` VARCHAR(191) NOT NULL DEFAULT '',
  `author_url` VARCHAR(255) NOT NULL DEFAULT '',
  `content` TEXT NOT NULL,
  `approved` VARCHAR(20) NOT NULL DEFAULT '1',
  `created_at_gmt` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `idx_post_parent` (`post_id`, `parent_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{$prefix}post_meta` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `post_id` BIGINT UNSIGNED NOT NULL,
  `meta_key` VARCHAR(255) NOT NULL,
  `meta_value` LONGTEXT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_post_key` (`post_id`, `meta_key`(100))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SQL;
    }

    private function quote(string $value): string
    {
        $escaped = str_replace(
            ['\\', "\0", "\n", "\r", "'", '"', "\x1a"],
            ['\\\\', '\\0', '\\n', '\\r', "\\'", '\\"', '\\Z'],
            $value
        );
        return "'" . $escaped . "'";
    }

    private function nullable_date(string $date): string
    {
        $date = trim($date);
        if ($date === '' || $date === '0000-00-00 00:00:00') {
            return 'NULL';
        }
        return $this->quote($date);
    }
}
