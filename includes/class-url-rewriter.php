<?php
/**
 * Smart URL rewriter for HTML content, srcset descriptors, CSS backgrounds, and linked media.
 *
 * @package PostVault
 */

namespace PostVault;

defined('ABSPATH') || exit;

final class UrlRewriter
{
    /**
     * Rewrite all mapped media URLs inside an HTML document fragment.
     *
     * @param array<string,string> $url_map Original canonical URL => rewritten target URL.
     */
    public function rewrite(string $html, array $url_map): string
    {
        if ($html === '' || empty($url_map)) {
            return $html;
        }

        // Expand map with HTML-entity and scheme variants for reliable matching.
        $expanded = [];
        foreach ($url_map as $orig => $target) {
            $orig = trim($orig);
            $target = trim($target);
            if ($orig === '' || $target === '') {
                continue;
            }
            $expanded[$orig] = $target;

            $decoded = html_entity_decode($orig, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($decoded !== $orig) {
                $expanded[$decoded] = $target;
            }
            $encoded_amp = str_replace('&', '&amp;', $decoded);
            if ($encoded_amp !== $orig) {
                $expanded[$encoded_amp] = $target;
            }

            if (strpos($decoded, 'https://') === 0) {
                $expanded['http://' . substr($decoded, 8)] = $target;
                $expanded['//' . substr($decoded, 8)] = $target;
            } elseif (strpos($decoded, 'http://') === 0) {
                $expanded['https://' . substr($decoded, 7)] = $target;
                $expanded['//' . substr($decoded, 7)] = $target;
            }

            // Also match root-relative path if URL belongs to a host.
            $parts = parse_url($decoded);
            if (is_array($parts) && !empty($parts['path']) && strpos($parts['path'], '/wp-content/') !== false) {
                $rel = $parts['path'] . (!empty($parts['query']) ? '?' . $parts['query'] : '');
                if (!isset($expanded[$rel])) {
                    $expanded[$rel] = $target;
                }
            }
        }

        // Sort longest keys first so prefix URLs never partially overwrite longer URLs.
        uksort($expanded, static function (string $a, string $b): int {
            return strlen($b) <=> strlen($a);
        });

        // 1. Rewrite srcset attributes while preserving width/density descriptors.
        $html = (string) preg_replace_callback(
            '/\b(srcset|data-srcset)\s*=\s*(["\'])(.*?)\2/is',
            static function (array $m) use ($expanded): string {
                $attr = $m[1];
                $quote = $m[2];
                $entries = self::split_srcset($m[3]);
                $rebuilt = [];
                foreach ($entries as $entry) {
                    $url = $entry['url'];
                    $desc = $entry['descriptor'];
                    if (isset($expanded[$url])) {
                        $url = $expanded[$url];
                    }
                    $rebuilt[] = $desc !== '' ? $url . ' ' . $desc : $url;
                }
                return $attr . '=' . $quote . implode(', ', $rebuilt) . $quote;
            },
            $html
        );

        // 2. Rewrite common image/media attributes and href links.
        $html = (string) preg_replace_callback(
            '/\b(src|data-src|data-lazy-src|data-original|poster|href)\s*=\s*(["\'])(.*?)\2/is',
            static function (array $m) use ($expanded): string {
                $attr = $m[1];
                $quote = $m[2];
                $val = trim($m[3]);
                if (isset($expanded[$val])) {
                    return $attr . '=' . $quote . $expanded[$val] . $quote;
                }
                $decoded_val = html_entity_decode($val, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (isset($expanded[$decoded_val])) {
                    return $attr . '=' . $quote . $expanded[$decoded_val] . $quote;
                }
                return $m[0];
            },
            $html
        );

        // 3. Rewrite CSS url(...) references (inline style or <style> blocks).
        $html = (string) preg_replace_callback(
            '/url\(\s*(["\']?)([^"\')]+)\1\s*\)/i',
            static function (array $m) use ($expanded): string {
                $quote = $m[1];
                $val = trim($m[2]);
                if (isset($expanded[$val])) {
                    return 'url(' . $quote . $expanded[$val] . $quote . ')';
                }
                return $m[0];
            },
            $html
        );

        return $html;
    }

    /**
     * Split an HTML srcset attribute into URL + descriptor pairs safely.
     *
     * @return array<int,array{url:string,descriptor:string}>
     */
    public static function split_srcset(string $srcset): array
    {
        $items = [];
        $parts = preg_split('/\s*,\s*(?=[^\s,]+(?:\s+[\d.]+[wx])?(?:\s*,|\s*$))/', trim($srcset));
        if (!is_array($parts)) {
            return [];
        }

        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (preg_match('/^(\S+)\s+(\S+)$/', $part, $m)) {
                $items[] = ['url' => $m[1], 'descriptor' => $m[2]];
            } else {
                $items[] = ['url' => $part, 'descriptor' => ''];
            }
        }

        return $items;
    }
}
