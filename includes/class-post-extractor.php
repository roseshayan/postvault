<?php
/**
 * Extracts complete structured article payloads from WordPress posts including
 * taxonomies, safe author profiles, comments, Yoast/RankMath SEO, ACF/meta, and media maps.
 *
 * @package PostVault
 */

namespace PostVault;

defined('ABSPATH') || exit;

final class PostExtractor
{
    /** @var MediaExtractor */
    private $media_extractor;

    /** @var UrlRewriter */
    private $rewriter;

    /** @var HtmlToMarkdown */
    private $markdown;

    public function __construct(MediaExtractor $media_extractor, UrlRewriter $rewriter, HtmlToMarkdown $markdown)
    {
        $this->media_extractor = $media_extractor;
        $this->rewriter = $rewriter;
        $this->markdown = $markdown;
    }

    /**
     * Extract a post record and register its media in the job database.
     *
     * @param \WP_Post $post
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    public function extract(\WP_Post $post, array $options, ?Database $db = null, int $job_id = 0): array
    {
        $post_id = (int) $post->ID;
        $content_raw = (string) $post->post_content;
        $media_candidates = $this->media_extractor->extract_for_post($post, $options);
        $url_map = [];
        $media_refs = [];
        $featured_image = null;

        foreach ($media_candidates as $cand) {
            $paths = $this->media_extractor->compute_target_paths($cand, $options, (string) $post->post_name);
            $cand['archive_rel_path'] = $paths['archive_rel_path'];
            $cand['rewritten_url'] = $paths['rewritten_url'];

            if ($db !== null && $job_id > 0) {
                $row = $db->upsert_media_item($job_id, $cand);
                $cand['media_id'] = (int) ($row['id'] ?? 0);
                // Reuse existing rewritten URL if already queued for another post.
                if (!empty($row['rewritten_url'])) {
                    $cand['rewritten_url'] = (string) $row['rewritten_url'];
                    $cand['archive_rel_path'] = (string) $row['archive_rel_path'];
                }
            }

            if (!empty($options['rewrite_urls'])) {
                $url_map[$cand['source_url']] = $cand['rewritten_url'];
                if (!empty($cand['original_ref'])) {
                    $url_map[$cand['original_ref']] = $cand['rewritten_url'];
                }
            }

            $ref = [
                'media_id'         => (int) ($cand['media_id'] ?? 0),
                'attachment_id'    => (int) ($cand['attachment_id'] ?? 0),
                'source_url'       => $cand['source_url'],
                'archive_rel_path' => $cand['archive_rel_path'],
                'rewritten_url'    => $cand['rewritten_url'],
                'role'             => $cand['role'],
                'roles'            => $cand['roles'],
                'alt_text'         => $cand['alt_text'],
                'caption'          => $cand['caption'],
                'title'            => $cand['title'],
                'is_external'      => (bool) $cand['is_external'],
            ];

            $media_refs[] = $ref;
            if ($cand['role'] === 'featured' || in_array('featured', $cand['roles'], true)) {
                $featured_image = $ref;
            }
        }

        $content_rewritten = !empty($options['rewrite_urls']) && !empty($url_map)
            ? $this->rewriter->rewrite($content_raw, $url_map)
            : $content_raw;

        $content_markdown = in_array('markdown', (array) ($options['formats'] ?? []), true)
            ? $this->markdown->convert($content_rewritten)
            : '';

        $plain_text = trim((string) preg_replace('/\s+/', ' ', wp_strip_all_tags($content_raw)));
        $words = $plain_text === '' ? 0 : count(preg_split('/\s+/u', $plain_text) ?: []);
        $reading_time = max(1, (int) ceil($words / 220));

        $taxonomies = !empty($options['include_taxonomies']) ? $this->extract_taxonomies($post) : [];
        $author = !empty($options['include_authors']) ? $this->extract_author((int) $post->post_author, !empty($options['include_author_email'])) : null;
        $comments = !empty($options['include_comments']) ? $this->extract_comments($post_id, (string) ($options['comment_scope'] ?? 'approved')) : [];
        $seo = !empty($options['include_seo']) ? $this->extract_seo($post_id) : [];
        $meta = !empty($options['include_meta']) ? $this->extract_meta($post_id) : [];
        $acf = !empty($options['include_acf']) ? $this->extract_acf($post_id) : [];

        $record = [
            'id'                   => $post_id,
            'post_type'            => (string) $post->post_type,
            'status'               => (string) $post->post_status,
            'slug'                 => rawurldecode((string) $post->post_name),
            'title'                => (string) $post->post_title,
            'excerpt'              => (string) $post->post_excerpt,
            'content_rewritten'    => $content_rewritten,
            'permalink'            => (string) get_permalink($post_id),
            'date_gmt'             => (string) $post->post_date_gmt,
            'date_local'           => (string) $post->post_date,
            'date_jalali'          => Jalali::format($post->post_date, true, false),
            'modified_gmt'         => (string) $post->post_modified_gmt,
            'menu_order'           => (int) $post->menu_order,
            'comment_status'       => (string) $post->comment_status,
            'ping_status'          => (string) $post->ping_status,
            'password_protected'   => $post->post_password !== '',
            'word_count'           => $words,
            'reading_time_minutes' => $reading_time,
            'author_id'            => (int) $post->post_author,
            'author'               => $author,
            'taxonomies'           => $taxonomies,
            'featured_image'       => $featured_image,
            'media'                => $media_refs,
            'comments_count'       => count($comments),
            'comments'             => $comments,
            'seo'                  => $seo,
            'acf'                  => $acf,
            'meta'                 => $meta,
        ];

        if (!empty($options['keep_original_content'])) {
            $record['content_raw'] = $content_raw;
        }
        if ($content_markdown !== '') {
            $record['content_markdown'] = $content_markdown;
        }

        return $record;
    }

    /**
     * Extract all public taxonomy terms assigned to a post.
     *
     * @return array<string,array<int,array<string,mixed>>>
     */
    private function extract_taxonomies(\WP_Post $post): array
    {
        $taxes = get_object_taxonomies($post->post_type, 'objects');
        $result = [];

        foreach ($taxes as $tax_slug => $tax_obj) {
            if ($tax_slug === 'post_format') {
                continue;
            }
            $terms = get_the_terms($post->ID, $tax_slug);
            if (!is_array($terms) || empty($terms)) {
                continue;
            }
            $list = [];
            foreach ($terms as $term) {
                $list[] = [
                    'id'           => (int) $term->term_id,
                    'name'         => (string) $term->name,
                    'slug'         => rawurldecode((string) $term->slug),
                    'parent_id'    => (int) $term->parent,
                    'description'  => (string) $term->description,
                    'hierarchical' => (bool) $tax_obj->hierarchical,
                ];
            }
            $result[$tax_slug] = $list;
        }

        return $result;
    }

    /**
     * Extract safe public author fields (never exposes password hashes or tokens).
     *
     * @return array<string,mixed>|null
     */
    public function extract_author(int $user_id, bool $include_email = false): ?array
    {
        if ($user_id <= 0) {
            return null;
        }
        $user = get_userdata($user_id);
        if (!$user instanceof \WP_User) {
            return null;
        }
        $data = [
            'id'           => (int) $user->ID,
            'username'     => (string) $user->user_login,
            'nicename'     => (string) $user->user_nicename,
            'display_name' => (string) $user->display_name,
            'first_name'   => (string) $user->first_name,
            'last_name'    => (string) $user->last_name,
            'url'          => (string) $user->user_url,
            'bio'          => (string) get_user_meta($user->ID, 'description', true),
        ];
        if ($include_email) {
            $data['email'] = (string) $user->user_email;
        }
        return $data;
    }

    /**
     * Extract threaded comments for a post.
     *
     * @return array<int,array<string,mixed>>
     */
    private function extract_comments(int $post_id, string $scope = 'approved'): array
    {
        $args = [
            'post_id' => $post_id,
            'orderby' => 'comment_date_gmt',
            'order'   => 'ASC',
            'status'  => $scope === 'all_non_spam' ? ['approve', 'hold'] : 'approve',
        ];
        $comments = get_comments($args);
        if (!is_array($comments)) {
            return [];
        }

        $out = [];
        foreach ($comments as $c) {
            $out[] = [
                'id'           => (int) $c->comment_ID,
                'post_id'      => (int) $c->comment_post_ID,
                'parent_id'    => (int) $c->comment_parent,
                'user_id'      => (int) $c->user_id,
                'author_name'  => (string) $c->comment_author,
                'author_email' => (string) $c->comment_author_email,
                'author_url'   => (string) $c->comment_author_url,
                'date_gmt'     => (string) $c->comment_date_gmt,
                'content'      => (string) $c->comment_content,
                'approved'     => (string) $c->comment_approved,
                'type'         => (string) $c->comment_type,
            ];
        }
        return $out;
    }

    /**
     * Extract normalized SEO metadata from Yoast SEO and Rank Math.
     *
     * @return array<string,mixed>
     */
    private function extract_seo(int $post_id): array
    {
        $yoast = [
            'title'       => (string) get_post_meta($post_id, '_yoast_wpseo_title', true),
            'description' => (string) get_post_meta($post_id, '_yoast_wpseo_metadesc', true),
            'focus_kw'    => (string) get_post_meta($post_id, '_yoast_wpseo_focuskw', true),
            'canonical'   => (string) get_post_meta($post_id, '_yoast_wpseo_canonical', true),
            'noindex'     => (string) get_post_meta($post_id, '_yoast_wpseo_meta-robots-noindex', true),
            'og_title'    => (string) get_post_meta($post_id, '_yoast_wpseo_opengraph-title', true),
            'og_desc'     => (string) get_post_meta($post_id, '_yoast_wpseo_opengraph-description', true),
            'og_image'    => (string) get_post_meta($post_id, '_yoast_wpseo_opengraph-image', true),
        ];

        $rank_math = [
            'title'       => (string) get_post_meta($post_id, 'rank_math_title', true),
            'description' => (string) get_post_meta($post_id, 'rank_math_description', true),
            'focus_kw'    => (string) get_post_meta($post_id, 'rank_math_focus_keyword', true),
            'canonical'   => (string) get_post_meta($post_id, 'rank_math_canonical_url', true),
            'robots'      => get_post_meta($post_id, 'rank_math_robots', true),
            'og_title'    => (string) get_post_meta($post_id, 'rank_math_facebook_title', true),
            'og_desc'     => (string) get_post_meta($post_id, 'rank_math_facebook_description', true),
            'og_image'    => (string) get_post_meta($post_id, 'rank_math_facebook_image', true),
        ];

        $source = 'none';
        $has_yoast = implode('', $yoast) !== '';
        $has_rm = ($rank_math['title'] . $rank_math['description'] . $rank_math['focus_kw'] . $rank_math['canonical']) !== '';
        if ($has_yoast) {
            $source = 'yoast';
        } elseif ($has_rm) {
            $source = 'rank_math';
        }

        return [
            'source'        => $source,
            'title'         => $yoast['title'] !== '' ? $yoast['title'] : $rank_math['title'],
            'description'   => $yoast['description'] !== '' ? $yoast['description'] : $rank_math['description'],
            'focus_keyword' => $yoast['focus_kw'] !== '' ? $yoast['focus_kw'] : $rank_math['focus_kw'],
            'canonical_url' => $yoast['canonical'] !== '' ? $yoast['canonical'] : $rank_math['canonical'],
            'og_title'      => $yoast['og_title'] !== '' ? $yoast['og_title'] : $rank_math['og_title'],
            'og_description'=> $yoast['og_desc'] !== '' ? $yoast['og_desc'] : $rank_math['og_desc'],
            'og_image'      => $yoast['og_image'] !== '' ? $yoast['og_image'] : $rank_math['og_image'],
            'yoast_raw'     => $has_yoast ? array_filter($yoast, 'strlen') : [],
            'rank_math_raw' => $has_rm ? array_filter($rank_math, static function ($v): bool {
                return $v !== '' && $v !== [];
            }) : [],
        ];
    }

    /**
     * Extract non-excluded post metadata cleanly.
     *
     * @return array<string,mixed>
     */
    private function extract_meta(int $post_id): array
    {
        $all = get_post_meta($post_id);
        if (!is_array($all)) {
            return [];
        }
        $clean = [];
        foreach ($all as $key => $values) {
            if (Security::is_excluded_meta_key((string) $key)) {
                continue;
            }
            if (!is_array($values)) {
                continue;
            }
            if (count($values) === 1) {
                $clean[$key] = maybe_unserialize($values[0]);
            } else {
                $clean[$key] = array_map('maybe_unserialize', $values);
            }
        }
        return $clean;
    }

    /**
     * Extract ACF structured fields when ACF plugin is active.
     *
     * @return array<string,mixed>
     */
    private function extract_acf(int $post_id): array
    {
        if (!function_exists('get_fields')) {
            return [];
        }
        $fields = get_fields($post_id);
        return is_array($fields) ? $fields : [];
    }
}
