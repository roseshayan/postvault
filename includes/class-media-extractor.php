<?php
/**
 * Discovers featured images, inline content images, srcset variants, galleries,
 * Gutenberg blocks, CSS background images, linked media, and ACF/WooCommerce galleries.
 *
 * @package PostVault
 */

namespace PostVault;

defined('ABSPATH') || exit;

final class MediaExtractor
{
    /** @var string[] */
    private const LINKED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg', 'bmp', 'ico', 'pdf'];

    /** @var string */
    private $uploads_basedir;

    /** @var string */
    private $uploads_baseurl;

    /** @var string */
    private $site_url;

    /** @var string */
    private $site_host;

    public function __construct(?string $uploads_basedir = null, ?string $uploads_baseurl = null, ?string $site_url = null)
    {
        if ($uploads_basedir === null || $uploads_baseurl === null) {
            $uploads = function_exists('wp_upload_dir') ? wp_upload_dir(null, false) : ['basedir' => '', 'baseurl' => ''];
            $uploads_basedir = (string) ($uploads['basedir'] ?? '');
            $uploads_baseurl = (string) ($uploads['baseurl'] ?? '');
        }
        if ($site_url === null) {
            $site_url = function_exists('home_url') ? home_url('/') : '';
        }

        $this->uploads_basedir = Security::normalize_slash(rtrim($uploads_basedir, "\\/"));
        $this->uploads_baseurl = rtrim($uploads_baseurl, '/');
        $this->site_url = rtrim($site_url, '/');
        $this->site_host = strtolower((string) parse_url($this->site_url, PHP_URL_HOST));
    }

    /**
     * Extract all unique media candidates from a post and its metadata.
     *
     * @param \WP_Post|object $post
     * @param array<string,mixed> $options
     * @return array<int,array<string,mixed>>
     */
    public function extract_for_post($post, array $options): array
    {
        if (empty($options['include_media'])) {
            return [];
        }

        $found = [];
        $post_id = (int) ($post->ID ?? 0);
        $content = (string) ($post->post_content ?? '');

        $add = function (array $candidate) use (&$found, $post_id): void {
            $url = $this->normalize_url((string) ($candidate['source_url'] ?? ''));
            if ($url === '' || $this->is_ignorable_url($url)) {
                return;
            }

            $key = $url;
            if (isset($found[$key])) {
                if (!empty($candidate['role']) && $found[$key]['role'] !== $candidate['role']) {
                    $found[$key]['roles'][] = (string) $candidate['role'];
                    $found[$key]['roles'] = array_values(array_unique($found[$key]['roles']));
                }
                if (empty($found[$key]['attachment_id']) && !empty($candidate['attachment_id'])) {
                    $found[$key]['attachment_id'] = (int) $candidate['attachment_id'];
                }
                if (empty($found[$key]['alt_text']) && !empty($candidate['alt_text'])) {
                    $found[$key]['alt_text'] = (string) $candidate['alt_text'];
                }
                return;
            }

            $local_path = $this->resolve_local_path($url, (int) ($candidate['attachment_id'] ?? 0), (string) ($candidate['variant_mode'] ?? 'referenced'));
            $is_external = $local_path === '' && !$this->is_local_host($url);
            $role = (string) ($candidate['role'] ?? 'content');

            $found[$key] = [
                'post_id'           => $post_id,
                'source_url'        => $url,
                'original_ref'      => (string) ($candidate['original_ref'] ?? $candidate['source_url'] ?? $url),
                'local_source_path' => $local_path,
                'attachment_id'     => (int) ($candidate['attachment_id'] ?? 0),
                'is_external'       => $is_external,
                'role'              => $role,
                'roles'             => [$role],
                'alt_text'          => (string) ($candidate['alt_text'] ?? ''),
                'caption'           => (string) ($candidate['caption'] ?? ''),
                'title'             => (string) ($candidate['title'] ?? ''),
            ];
        };

        $variant_mode = (string) ($options['media_variant_mode'] ?? 'referenced');

        // 1. Featured image.
        if (!empty($options['extract_featured']) && $post_id > 0 && function_exists('get_post_thumbnail_id')) {
            $thumb_id = (int) get_post_thumbnail_id($post_id);
            if ($thumb_id > 0) {
                $item = $this->build_from_attachment_id($thumb_id, 'featured', $variant_mode);
                if ($item !== null) {
                    $add($item);
                }
            }
        }

        // 2. Inline HTML images, picture/source srcset, CSS backgrounds, linked media.
        if ($content !== '') {
            if (!empty($options['extract_content_images'])) {
                $this->extract_from_html($content, $options, $add);
            }

            if (!empty($options['extract_css_bg'])) {
                $this->extract_css_backgrounds($content, $variant_mode, $add);
            }

            if (!empty($options['extract_galleries'])) {
                $this->extract_galleries_and_blocks($content, $variant_mode, $add);
            }

            if (!empty($options['extract_linked_media'])) {
                $this->extract_linked_media($content, $variant_mode, $add);
            }
        }

        // 3. WooCommerce product gallery meta.
        if (!empty($options['extract_galleries']) && $post_id > 0 && function_exists('get_post_meta')) {
            $wc_gallery = (string) get_post_meta($post_id, '_product_image_gallery', true);
            if ($wc_gallery !== '') {
                foreach (array_filter(array_map('absint', explode(',', $wc_gallery))) as $att_id) {
                    $item = $this->build_from_attachment_id($att_id, 'gallery', $variant_mode);
                    if ($item !== null) {
                        $add($item);
                    }
                }
            }
        }

        // 4. ACF image/gallery fields when ACF extraction enabled.
        if (!empty($options['include_acf']) && $post_id > 0 && function_exists('get_fields')) {
            $acf_fields = get_fields($post_id);
            if (is_array($acf_fields)) {
                $this->scan_acf_value($acf_fields, $variant_mode, $add);
            }
        }

        return array_values($found);
    }

    /**
     * Build a deterministic archive-relative path and rewritten target URL for a media item.
     *
     * @param array<string,mixed> $item
     * @param array<string,mixed> $options
     * @return array{archive_rel_path:string,rewritten_url:string}
     */
    public function compute_target_paths(array $item, array $options, string $post_slug = '', bool $is_shared = false): array
    {
        $layout = (string) ($options['media_layout'] ?? 'date');
        $source_url = (string) ($item['source_url'] ?? '');
        $local_path = (string) ($item['local_source_path'] ?? '');
        $url_path = (string) parse_url($source_url, PHP_URL_PATH);

        $raw_name = $local_path !== '' ? basename($local_path) : basename($url_path);
        $raw_name = rawurldecode($raw_name);
        $ext = strtolower(pathinfo($raw_name, PATHINFO_EXTENSION));
        if ($ext === '') {
            $ext = 'bin';
        }
        $base = pathinfo($raw_name, PATHINFO_FILENAME);
        $safe_name = Security::sanitize_filename($base . '.' . $ext, 'media.' . $ext);

        $short_hash = substr(hash('sha256', $source_url), 0, 8);

        if ($layout === 'flat') {
            $rel = 'media/' . $safe_name;
        } elseif ($layout === 'slug') {
            $folder = $is_shared ? '_shared' : Security::sanitize_filename($post_slug !== '' ? $post_slug : 'post-' . (int) ($item['post_id'] ?? 0), 'misc');
            $rel = 'media/' . $folder . '/' . $safe_name;
        } else {
            // Preserve YYYY/MM when present in uploads path; otherwise use current date bucket.
            $date_bucket = gmdate('Y/m');
            if (preg_match('#/(\d{4})/(\d{2})/#', $source_url, $m)) {
                $date_bucket = $m[1] . '/' . $m[2];
            } elseif (preg_match('#/(\d{4})/(\d{2})/#', Security::normalize_slash($local_path), $m)) {
                $date_bucket = $m[1] . '/' . $m[2];
            }
            $rel = 'media/' . $date_bucket . '/' . $safe_name;
        }

        $rel = Security::sanitize_archive_path($rel);

        // Build suffix helper for collision avoidance (called later by fetcher if needed).
        if ($rel === '') {
            $rel = 'media/' . $short_hash . '.' . $ext;
        }

        $media_subpath = preg_replace('#^media/#', '', $rel);
        $rewrite_base = (string) ($options['rewrite_media_base'] ?? '/media/');
        if (strpos($rewrite_base, '{{MEDIA_BASE}}') !== false) {
            $rewritten = rtrim($rewrite_base, '/') . '/' . ltrim((string) $media_subpath, '/');
        } else {
            $rewritten = rtrim($rewrite_base, '/') . '/' . ltrim((string) $media_subpath, '/');
        }

        return [
            'archive_rel_path' => $rel,
            'rewritten_url'    => $rewritten,
        ];
    }

    /**
     * Resolve an image URL (and optional attachment ID) to a readable local disk path.
     */
    public function resolve_local_path(string $url, int $attachment_id = 0, string $variant_mode = 'referenced'): string
    {
        if ($variant_mode === 'original' && $attachment_id > 0 && function_exists('get_attached_file')) {
            $attached = (string) get_attached_file($attachment_id);
            if ($attached !== '' && is_file($attached)) {
                return Security::normalize_slash($attached);
            }
        }

        if ($this->uploads_basedir === '') {
            return '';
        }

        $url_path = (string) parse_url($url, PHP_URL_PATH);
        $decoded_path = rawurldecode($url_path);

        // Match against uploads base URL path.
        $base_url_path = (string) parse_url($this->uploads_baseurl, PHP_URL_PATH);
        $relative = '';

        if ($this->uploads_baseurl !== '' && strpos($url, $this->uploads_baseurl) === 0) {
            $relative = rawurldecode(substr($url, strlen($this->uploads_baseurl)));
            $relative = (string) parse_url($relative, PHP_URL_PATH);
        } elseif ($base_url_path !== '' && $this->is_local_host($url) && strpos($decoded_path, $base_url_path) === 0) {
            $relative = substr($decoded_path, strlen($base_url_path));
        } elseif (preg_match('#/wp-content/uploads/(.+)$#i', $decoded_path, $m) && $this->is_local_host($url)) {
            $relative = $m[1];
        }

        if ($relative === '') {
            return '';
        }

        $relative = ltrim(str_replace('\\', '/', $relative), '/');
        $candidate = $this->uploads_basedir . '/' . $relative;

        if (!Security::is_path_within($candidate, $this->uploads_basedir)) {
            return '';
        }

        if (is_file($candidate)) {
            if ($variant_mode === 'original') {
                $unresized = $this->find_unresized_sibling($candidate);
                if ($unresized !== '') {
                    return Security::normalize_slash($unresized);
                }
            }
            return Security::normalize_slash($candidate);
        }

        return '';
    }

    /**
     * Find original image next to a WP resized thumbnail (-300x200.jpg).
     */
    private function find_unresized_sibling(string $path): string
    {
        $stripped = (string) preg_replace('/-\d+x\d+(?=\.[a-zA-Z0-9]+$)/', '', $path);
        if ($stripped !== $path && is_file($stripped)) {
            return $stripped;
        }
        return '';
    }

    /**
     * Extract img tags, lazy-loading attributes, and picture/source srcset values.
     *
     * @param array<string,mixed> $options
     */
    private function extract_from_html(string $html, array $options, callable $add): void
    {
        $variant_mode = (string) ($options['media_variant_mode'] ?? 'referenced');
        $include_srcset = !empty($options['extract_srcset']);

        if (class_exists('DOMDocument')) {
            $doc = new \DOMDocument('1.0', 'UTF-8');
            $prev = libxml_use_internal_errors(true);
            $doc->loadHTML('<?xml encoding="utf-8" ?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
            libxml_clear_errors();
            libxml_use_internal_errors($prev);

            foreach ($doc->getElementsByTagName('img') as $img) {
                if (!($img instanceof \DOMElement)) {
                    continue;
                }
                $alt = trim($img->getAttribute('alt'));
                $title = trim($img->getAttribute('title'));
                $cls = $img->getAttribute('class');
                $att_id = 0;
                if (preg_match('/wp-image-(\d+)/', $cls, $m)) {
                    $att_id = (int) $m[1];
                }

                foreach (['src', 'data-src', 'data-lazy-src', 'data-original'] as $attr) {
                    $val = trim($img->getAttribute($attr));
                    if ($val !== '') {
                        $add([
                            'source_url'    => $val,
                            'original_ref'  => $val,
                            'attachment_id' => $att_id,
                            'role'          => 'content',
                            'alt_text'      => $alt,
                            'title'         => $title,
                            'variant_mode'  => $variant_mode,
                        ]);
                    }
                }

                if ($include_srcset) {
                    foreach (['srcset', 'data-srcset'] as $attr) {
                        $srcset = trim($img->getAttribute($attr));
                        if ($srcset === '') {
                            continue;
                        }
                        foreach (UrlRewriter::split_srcset($srcset) as $entry) {
                            $add([
                                'source_url'    => $entry['url'],
                                'original_ref'  => $entry['url'],
                                'attachment_id' => $att_id,
                                'role'          => 'srcset',
                                'alt_text'      => $alt,
                                'variant_mode'  => 'referenced',
                            ]);
                        }
                    }
                }
            }

            if ($include_srcset) {
                foreach ($doc->getElementsByTagName('source') as $source) {
                    if (!($source instanceof \DOMElement)) {
                        continue;
                    }
                    $srcset = trim($source->getAttribute('srcset'));
                    if ($srcset === '') {
                        continue;
                    }
                    foreach (UrlRewriter::split_srcset($srcset) as $entry) {
                        $add([
                            'source_url'   => $entry['url'],
                            'original_ref' => $entry['url'],
                            'role'         => 'srcset',
                            'variant_mode' => 'referenced',
                        ]);
                    }
                }
            }
            return;
        }

        // Regex fallback if DOMDocument is unavailable.
        if (preg_match_all('/<img\b[^>]*\b(?:src|data-src|data-lazy-src)\s*=\s*["\']([^"\']+)["\']/i', $html, $matches)) {
            foreach ($matches[1] as $src) {
                $add([
                    'source_url'   => $src,
                    'original_ref' => $src,
                    'role'         => 'content',
                    'variant_mode' => $variant_mode,
                ]);
            }
        }
    }

    /**
     * Extract CSS background-image: url(...) and style block url(...).
     */
    private function extract_css_backgrounds(string $html, string $variant_mode, callable $add): void
    {
        if (preg_match_all('/url\(\s*(?:\\\\?["\']|&#0*39;|&quot;)?([^"\')\s]+?)(?:\\\\?["\']|&#0*39;|&quot;)?\s*\)/i', $html, $matches)) {
            foreach ($matches[1] as $url) {
                $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\0\x0B\"'\\");
                if ($url === '') {
                    continue;
                }
                $ext = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
                if (in_array($ext, self::LINKED_EXTENSIONS, true) || strpos($url, '/uploads/') !== false) {
                    $add([
                        'source_url'   => $url,
                        'original_ref' => $url,
                        'role'         => 'background',
                        'variant_mode' => $variant_mode,
                    ]);
                }
            }
        }
    }

    /**
     * Extract attachment IDs from [gallery ids="..."] shortcodes and Gutenberg image/gallery/cover blocks.
     */
    private function extract_galleries_and_blocks(string $html, string $variant_mode, callable $add): void
    {
        // Classic [gallery ids="1,2,3"] shortcode.
        if (preg_match_all('/\[gallery\b[^\]]*\bids\s*=\s*["\']?([0-9,\s]+)["\']?[^\]]*\]/i', $html, $matches)) {
            foreach ($matches[1] as $id_list) {
                foreach (array_filter(array_map('absint', explode(',', $id_list))) as $att_id) {
                    $item = $this->build_from_attachment_id($att_id, 'gallery', $variant_mode);
                    if ($item !== null) {
                        $add($item);
                    }
                }
            }
        }

        // Gutenberg block comments with JSON attributes containing "id" or "ids".
        if (preg_match_all('/<!--\s*wp:(?:image|gallery|cover|media-text)\s+(\{.*?\})\s*-->/s', $html, $matches)) {
            foreach ($matches[1] as $json_str) {
                $attrs = json_decode($json_str, true);
                if (!is_array($attrs)) {
                    continue;
                }
                if (!empty($attrs['id'])) {
                    $item = $this->build_from_attachment_id((int) $attrs['id'], 'block', $variant_mode);
                    if ($item !== null) {
                        $add($item);
                    }
                }
                if (!empty($attrs['mediaId'])) {
                    $item = $this->build_from_attachment_id((int) $attrs['mediaId'], 'block', $variant_mode);
                    if ($item !== null) {
                        $add($item);
                    }
                }
                if (!empty($attrs['ids']) && is_array($attrs['ids'])) {
                    foreach ($attrs['ids'] as $att_id) {
                        $item = $this->build_from_attachment_id((int) $att_id, 'gallery', $variant_mode);
                        if ($item !== null) {
                            $add($item);
                        }
                    }
                }
            }
        }
    }

    /**
     * Extract media files referenced by <a href="...">.
     */
    private function extract_linked_media(string $html, string $variant_mode, callable $add): void
    {
        if (preg_match_all('/<a\b[^>]*\bhref\s*=\s*["\']([^"\']+)["\']/i', $html, $matches)) {
            foreach ($matches[1] as $href) {
                $href = trim($href);
                $ext = strtolower(pathinfo((string) parse_url($href, PHP_URL_PATH), PATHINFO_EXTENSION));
                if ($ext !== '' && in_array($ext, self::LINKED_EXTENSIONS, true)) {
                    $add([
                        'source_url'   => $href,
                        'original_ref' => $href,
                        'role'         => 'linked',
                        'variant_mode' => $variant_mode,
                    ]);
                }
            }
        }
    }

    /**
     * Recursively extract image URLs or attachment arrays from ACF field values.
     *
     * @param mixed $value
     */
    private function scan_acf_value($value, string $variant_mode, callable $add): void
    {
        if (!is_array($value)) {
            return;
        }
        if (isset($value['ID'], $value['url'], $value['mime_type']) && is_string($value['url'])) {
            $add([
                'source_url'    => $value['url'],
                'original_ref'  => $value['url'],
                'attachment_id' => (int) $value['ID'],
                'role'          => 'acf',
                'alt_text'      => (string) ($value['alt'] ?? ''),
                'caption'       => (string) ($value['caption'] ?? ''),
                'title'         => (string) ($value['title'] ?? ''),
                'variant_mode'  => $variant_mode,
            ]);
            return;
        }
        foreach ($value as $child) {
            if (is_array($child)) {
                $this->scan_acf_value($child, $variant_mode, $add);
            }
        }
    }

    /**
     * Build media candidate metadata from a WordPress attachment ID.
     *
     * @return array<string,mixed>|null
     */
    private function build_from_attachment_id(int $att_id, string $role, string $variant_mode): ?array
    {
        if ($att_id <= 0 || !function_exists('wp_get_attachment_url')) {
            return null;
        }
        $url = wp_get_attachment_url($att_id);
        if (!$url) {
            return null;
        }
        $alt = function_exists('get_post_meta') ? (string) get_post_meta($att_id, '_wp_attachment_image_alt', true) : '';
        $att_post = function_exists('get_post') ? get_post($att_id) : null;

        return [
            'source_url'    => (string) $url,
            'original_ref'  => (string) $url,
            'attachment_id' => $att_id,
            'role'          => $role,
            'alt_text'      => $alt,
            'caption'       => $att_post ? (string) $att_post->post_excerpt : '',
            'title'         => $att_post ? (string) $att_post->post_title : '',
            'variant_mode'  => $variant_mode,
        ];
    }

    /**
     * Normalize relative and protocol-relative URLs to canonical absolute form.
     */
    public function normalize_url(string $url): string
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\0\x0B\"'");
        if ($url === '') {
            return '';
        }

        if (strpos($url, '//') === 0) {
            $scheme = (string) (parse_url($this->site_url, PHP_URL_SCHEME) ?: 'https');
            return $scheme . ':' . $url;
        }

        if (strpos($url, '/') === 0 && $this->site_url !== '') {
            return $this->site_url . $url;
        }

        return $url;
    }

    private function is_ignorable_url(string $url): bool
    {
        $lower = strtolower($url);
        return strpos($lower, 'data:') === 0
            || strpos($lower, 'javascript:') === 0
            || strpos($lower, 'mailto:') === 0
            || strpos($lower, 'tel:') === 0
            || strpos($lower, 'blob:') === 0
            || $lower[0] === '#';
    }

    private function is_local_host(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            return true;
        }
        return $this->site_host !== '' && ($host === $this->site_host || 'www.' . $host === $this->site_host || $host === 'www.' . $this->site_host);
    }
}
