<?php
/**
 * Pure-PHP HTML to Markdown converter preserving UTF-8 / Persian text.
 *
 * @package PostVault
 */

namespace PostVault;

defined('ABSPATH') || exit;

final class HtmlToMarkdown
{
    /**
     * Convert an HTML fragment into clean Markdown.
     */
    public function convert(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }

        // Remove WordPress block comment wrappers while preserving inner HTML.
        $html = (string) preg_replace('/<!--\s*\/?wp:[^>]*-->/', '', $html);

        if (!class_exists('DOMDocument')) {
            return trim(strip_tags($html));
        }

        $doc = new \DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $wrapped = '<?xml encoding="utf-8" ?><div id="pv-root">' . $html . '</div>';
        $doc->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $root = $doc->getElementById('pv-root');
        if (!$root) {
            return trim(strip_tags($html));
        }

        $md = $this->render_children($root, 0);
        // Collapse excessive blank lines.
        $md = (string) preg_replace("/\n{3,}/", "\n\n", $md);
        return trim($md);
    }

    private function render_children(\DOMNode $node, int $depth): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            $out .= $this->render_node($child, $depth);
        }
        return $out;
    }

    private function render_node(\DOMNode $node, int $depth): string
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            return (string) preg_replace('/[ \t\r\n]+/', ' ', $node->nodeValue ?? '');
        }

        if ($node->nodeType !== XML_ELEMENT_NODE || !($node instanceof \DOMElement)) {
            return '';
        }

        $tag = strtolower($node->tagName);

        switch ($tag) {
            case 'script':
            case 'style':
            case 'noscript':
            case 'svg':
                return '';

            case 'h1':
            case 'h2':
            case 'h3':
            case 'h4':
            case 'h5':
            case 'h6':
                $level = (int) substr($tag, 1);
                $text = trim($this->render_children($node, $depth));
                return $text !== '' ? "\n\n" . str_repeat('#', $level) . ' ' . $text . "\n\n" : '';

            case 'p':
                $text = trim($this->render_children($node, $depth));
                return $text !== '' ? "\n\n" . $text . "\n\n" : '';

            case 'br':
                return "  \n";

            case 'hr':
                return "\n\n---\n\n";

            case 'strong':
            case 'b':
                $text = trim($this->render_children($node, $depth));
                return $text !== '' ? '**' . $text . '**' : '';

            case 'em':
            case 'i':
                $text = trim($this->render_children($node, $depth));
                return $text !== '' ? '*' . $text . '*' : '';

            case 'del':
            case 's':
                $text = trim($this->render_children($node, $depth));
                return $text !== '' ? '~~' . $text . '~~' : '';

            case 'code':
                if ($node->parentNode instanceof \DOMElement && strtolower($node->parentNode->tagName) === 'pre') {
                    return $node->textContent ?? '';
                }
                $code = trim($node->textContent ?? '');
                return $code !== '' ? '`' . str_replace('`', '\`', $code) . '`' : '';

            case 'pre':
                $lang = '';
                $code_el = $node->getElementsByTagName('code')->item(0);
                if ($code_el instanceof \DOMElement) {
                    $cls = $code_el->getAttribute('class');
                    if (preg_match('/language-([a-zA-Z0-9_+-]+)/', $cls, $m)) {
                        $lang = $m[1];
                    }
                    $raw = $code_el->textContent ?? '';
                } else {
                    $raw = $node->textContent ?? '';
                }
                return "\n\n```{$lang}\n" . rtrim($raw, "\r\n") . "\n```\n\n";

            case 'blockquote':
                $inner = trim($this->render_children($node, $depth));
                if ($inner === '') {
                    return '';
                }
                $lines = explode("\n", $inner);
                $quoted = array_map(static function (string $line): string {
                    return '> ' . $line;
                }, $lines);
                return "\n\n" . implode("\n", $quoted) . "\n\n";

            case 'a':
                $href = trim($node->getAttribute('href'));
                $text = trim($this->render_children($node, $depth));
                if ($href === '') {
                    return $text;
                }
                if ($text === '') {
                    $text = $href;
                }
                return '[' . $text . '](' . $href . ')';

            case 'img':
                $src = trim($node->getAttribute('src'));
                if ($src === '') {
                    $src = trim($node->getAttribute('data-src'));
                }
                if ($src === '') {
                    return '';
                }
                $alt = str_replace(['[', ']'], '', trim($node->getAttribute('alt')));
                $title = trim($node->getAttribute('title'));
                return $title !== ''
                    ? '![' . $alt . '](' . $src . ' "' . str_replace('"', '\"', $title) . '")'
                    : '![' . $alt . '](' . $src . ')';

            case 'ul':
                return $this->render_list($node, false, $depth);

            case 'ol':
                return $this->render_list($node, true, $depth);

            case 'figure':
                $inner = trim($this->render_children($node, $depth));
                return $inner !== '' ? "\n\n" . $inner . "\n\n" : '';

            case 'figcaption':
                $caption = trim($this->render_children($node, $depth));
                return $caption !== '' ? "\n*" . $caption . "*\n" : '';

            case 'table':
                return $this->render_table($node);

            case 'div':
            case 'section':
            case 'article':
            case 'main':
            case 'header':
            case 'footer':
                $inner = trim($this->render_children($node, $depth));
                return $inner !== '' ? "\n\n" . $inner . "\n\n" : '';

            default:
                return $this->render_children($node, $depth);
        }
    }

    private function render_list(\DOMElement $list, bool $ordered, int $depth): string
    {
        $indent = str_repeat('  ', $depth);
        $index = 1;
        $lines = [];

        foreach ($list->childNodes as $child) {
            if (!($child instanceof \DOMElement) || strtolower($child->tagName) !== 'li') {
                continue;
            }
            $prefix = $ordered ? ($index++ . '. ') : '- ';
            $item_text = trim($this->render_children($child, $depth + 1));
            $item_text = (string) preg_replace("/\n{2,}/", "\n" . $indent . '  ', $item_text);
            $lines[] = $indent . $prefix . $item_text;
        }

        if (empty($lines)) {
            return '';
        }

        $block = implode("\n", $lines);
        return $depth === 0 ? "\n\n" . $block . "\n\n" : "\n" . $block;
    }

    private function render_table(\DOMElement $table): string
    {
        $rows = [];
        foreach ($table->getElementsByTagName('tr') as $tr) {
            if (!($tr instanceof \DOMElement)) {
                continue;
            }
            $cells = [];
            foreach ($tr->childNodes as $cell) {
                if ($cell instanceof \DOMElement && in_array(strtolower($cell->tagName), ['th', 'td'], true)) {
                    $text = trim((string) preg_replace('/\s+/', ' ', $this->render_children($cell, 0)));
                    $cells[] = str_replace('|', '\\|', $text);
                }
            }
            if (!empty($cells)) {
                $rows[] = $cells;
            }
        }

        if (empty($rows)) {
            return '';
        }

        $col_count = max(array_map('count', $rows));
        $md_lines = [];

        foreach ($rows as $i => $row) {
            $padded = array_pad($row, $col_count, '');
            $md_lines[] = '| ' . implode(' | ', $padded) . ' |';
            if ($i === 0) {
                $md_lines[] = '| ' . implode(' | ', array_fill(0, $col_count, '---')) . ' |';
            }
        }

        return "\n\n" . implode("\n", $md_lines) . "\n\n";
    }
}
