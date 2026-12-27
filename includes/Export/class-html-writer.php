<?php
/**
 * Standalone semantic HTML article writer.
 *
 * @package PostVault\Export
 */

namespace PostVault\Export;

use PostVault\Security;

defined('ABSPATH') || exit;

final class HtmlWriter
{
    /**
     * @param array<int,array<string,mixed>> $media_rows
     * @param array<string,string> $url_corrections
     */
    public function finalize(string $job_dir, array $media_rows, array $url_corrections = [], bool $is_rtl = true): void
    {
        $html_dir = $job_dir . '/html';
        wp_mkdir_p($html_dir);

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

        $dir_attr = $is_rtl ? 'rtl' : 'ltr';
        $lang_attr = $is_rtl ? 'fa' : 'en';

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

            $type_dir = $html_dir . '/' . Security::sanitize_filename((string) ($post['post_type'] ?? 'post'));
            wp_mkdir_p($type_dir);
            $slug = Security::sanitize_filename((string) ($post['slug'] ?: 'post-' . (int) $post['id']), 'post');
            $path = $type_dir . '/' . (int) $post['id'] . '-' . $slug . '.html';

            $title = htmlspecialchars((string) $post['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $desc = htmlspecialchars((string) ($post['seo']['description'] ?: $post['excerpt']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $author = htmlspecialchars((string) ($post['author']['display_name'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $date = htmlspecialchars((string) ($post['date_jalali'] ?: $post['date_local']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $featured_html = '';
            if (!empty($post['featured_image']['rewritten_url'])) {
                $furl = htmlspecialchars((string) $post['featured_image']['rewritten_url'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $falt = htmlspecialchars((string) ($post['featured_image']['alt_text'] ?? $post['title']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $featured_html = '<figure class="pv-featured"><img src="' . $furl . '" alt="' . $falt . '"></figure>' . "\n";
            }

            $body = (string) ($post['content_rewritten'] ?? '');
            $doc = <<<HTML
<!DOCTYPE html>
<html lang="{$lang_attr}" dir="{$dir_attr}">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{$title}</title>
  <meta name="description" content="{$desc}">
  <meta name="generator" content="PostVault">
  <style>
    body { font-family: system-ui, -apple-system, sans-serif; line-height: 1.8; max-width: 820px; margin: 2rem auto; padding: 0 1.25rem; color: #1e293b; }
    img { max-width: 100%; height: auto; border-radius: 8px; }
    header { border-bottom: 1px solid #e2e8f0; margin-bottom: 1.5rem; padding-bottom: 1rem; }
    .meta { font-size: 0.9rem; color: #64748b; }
    pre { background: #0f172a; color: #e2e8f0; padding: 1rem; border-radius: 8px; overflow-x: auto; direction: ltr; }
    blockquote { border-inline-start: 4px solid #0d9488; margin: 1.5rem 0; padding: 0.5rem 1rem; background: #f8fafc; }
  </style>
</head>
<body>
  <article data-post-id="{$post['id']}" data-post-type="{$post['post_type']}" data-slug="{$slug}">
    <header>
      <h1>{$title}</h1>
      <div class="meta">{$author} | {$date}</div>
    </header>
    {$featured_html}{$body}
  </article>
</body>
</html>
HTML;
            file_put_contents($path, $doc);
        }

        fclose($in);
    }
}
