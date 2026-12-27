<?php
/**
 * WordPress eXtended RSS (WXR 1.2) XML export writer.
 *
 * @package PostVault\Export
 */

namespace PostVault\Export;

defined('ABSPATH') || exit;

final class WxrWriter
{
    /**
     * @param array<int,array<string,mixed>> $media_rows
     * @param array<string,string> $url_corrections
     */
    public function finalize(string $job_dir, array $media_rows, array $url_corrections = []): void
    {
        $wxr_dir = $job_dir . '/wxr';
        wp_mkdir_p($wxr_dir);

        $fh = fopen($wxr_dir . '/export.wxr.xml', 'wb');
        if (!$fh) {
            return;
        }

        $site_name = function_exists('get_bloginfo') ? (string) get_bloginfo('name') : 'WordPress Site';
        $site_url = function_exists('home_url') ? (string) home_url('/') : '';
        $site_desc = function_exists('get_bloginfo') ? (string) get_bloginfo('description') : '';
        $wp_ver = function_exists('get_bloginfo') ? (string) get_bloginfo('version') : '6.0';
        $pub_date = gmdate('D, d M Y H:i:s +0000');

        fwrite($fh, '<?xml version="1.0" encoding="UTF-8" ?>' . "\n");
        fwrite($fh, '<rss version="2.0" xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:wp="http://wordpress.org/export/1.2/">' . "\n");
        fwrite($fh, "<channel>\n");
        fwrite($fh, "\t<title>" . $this->xml($site_name) . "</title>\n");
        fwrite($fh, "\t<link>" . $this->xml($site_url) . "</link>\n");
        fwrite($fh, "\t<description>" . $this->xml($site_desc) . "</description>\n");
        fwrite($fh, "\t<pubDate>{$pub_date}</pubDate>\n");
        fwrite($fh, "\t<wp:wxr_version>1.2</wp:wxr_version>\n");
        fwrite($fh, "\t<wp:base_site_url>" . $this->xml($site_url) . "</wp:base_site_url>\n");
        fwrite($fh, "\t<wp:base_blog_url>" . $this->xml($site_url) . "</wp:base_blog_url>\n");
        fwrite($fh, "\t<generator>PostVault/" . POSTVAULT_VERSION . " (WP " . $this->xml($wp_ver) . ")</generator>\n");

        $media_by_id = [];
        foreach ($media_rows as $m) {
            $media_by_id[(int) $m['id']] = $m;
        }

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
                    $this->write_item($fh, $post);
                }
                fclose($in);
            }
        }

        fwrite($fh, "</channel>\n</rss>\n");
        fclose($fh);
    }

    /**
     * @param resource $fh
     * @param array<string,mixed> $post
     */
    private function write_item($fh, array $post): void
    {
        fwrite($fh, "\t<item>\n");
        fwrite($fh, "\t\t<title>" . $this->xml((string) $post['title']) . "</title>\n");
        fwrite($fh, "\t\t<link>" . $this->xml((string) ($post['permalink'] ?? '')) . "</link>\n");
        fwrite($fh, "\t\t<dc:creator>" . $this->cdata((string) ($post['author']['username'] ?? 'admin')) . "</dc:creator>\n");
        fwrite($fh, "\t\t<content:encoded>" . $this->cdata((string) ($post['content_rewritten'] ?? '')) . "</content:encoded>\n");
        fwrite($fh, "\t\t<excerpt:encoded>" . $this->cdata((string) ($post['excerpt'] ?? '')) . "</excerpt:encoded>\n");
        fwrite($fh, "\t\t<wp:post_id>" . (int) $post['id'] . "</wp:post_id>\n");
        fwrite($fh, "\t\t<wp:post_date>" . $this->cdata((string) ($post['date_local'] ?? '')) . "</wp:post_date>\n");
        fwrite($fh, "\t\t<wp:post_date_gmt>" . $this->cdata((string) ($post['date_gmt'] ?? '')) . "</wp:post_date_gmt>\n");
        fwrite($fh, "\t\t<wp:post_name>" . $this->cdata((string) ($post['slug'] ?? '')) . "</wp:post_name>\n");
        fwrite($fh, "\t\t<wp:status>" . $this->cdata((string) ($post['status'] ?? 'publish')) . "</wp:status>\n");
        fwrite($fh, "\t\t<wp:post_type>" . $this->cdata((string) ($post['post_type'] ?? 'post')) . "</wp:post_type>\n");
        fwrite($fh, "\t\t<wp:menu_order>" . (int) ($post['menu_order'] ?? 0) . "</wp:menu_order>\n");
        fwrite($fh, "\t\t<wp:comment_status>" . $this->cdata((string) ($post['comment_status'] ?? 'open')) . "</wp:comment_status>\n");

        if (!empty($post['taxonomies']) && is_array($post['taxonomies'])) {
            foreach ($post['taxonomies'] as $tax_slug => $terms) {
                foreach ($terms as $term) {
                    fwrite(
                        $fh,
                        "\t\t<category domain=\"" . $this->xml((string) $tax_slug) . "\" nicename=\"" . $this->xml((string) ($term['slug'] ?? '')) . "\">" . $this->cdata((string) ($term['name'] ?? '')) . "</category>\n"
                    );
                }
            }
        }

        if (!empty($post['comments']) && is_array($post['comments'])) {
            foreach ($post['comments'] as $c) {
                fwrite($fh, "\t\t<wp:comment>\n");
                fwrite($fh, "\t\t\t<wp:comment_id>" . (int) $c['id'] . "</wp:comment_id>\n");
                fwrite($fh, "\t\t\t<wp:comment_author>" . $this->cdata((string) ($c['author_name'] ?? '')) . "</wp:comment_author>\n");
                fwrite($fh, "\t\t\t<wp:comment_author_email>" . $this->cdata((string) ($c['author_email'] ?? '')) . "</wp:comment_author_email>\n");
                fwrite($fh, "\t\t\t<wp:comment_author_url>" . $this->cdata((string) ($c['author_url'] ?? '')) . "</wp:comment_author_url>\n");
                fwrite($fh, "\t\t\t<wp:comment_date_gmt>" . $this->cdata((string) ($c['date_gmt'] ?? '')) . "</wp:comment_date_gmt>\n");
                fwrite($fh, "\t\t\t<wp:comment_content>" . $this->cdata((string) ($c['content'] ?? '')) . "</wp:comment_content>\n");
                fwrite($fh, "\t\t\t<wp:comment_approved>" . $this->cdata((string) ($c['approved'] ?? '1')) . "</wp:comment_approved>\n");
                fwrite($fh, "\t\t\t<wp:comment_parent>" . (int) ($c['parent_id'] ?? 0) . "</wp:comment_parent>\n");
                fwrite($fh, "\t\t</wp:comment>\n");
            }
        }

        fwrite($fh, "\t</item>\n");
    }

    private function xml(string $str): string
    {
        return htmlspecialchars($str, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }

    private function cdata(string $str): string
    {
        return '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $str) . ']]>';
    }
}
