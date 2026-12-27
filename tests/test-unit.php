<?php
/**
 * Standalone unit test suite for PostVault core modules (zero WordPress required).
 *
 * Usage: php tests/test-unit.php
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

define('ABSPATH', __DIR__ . '/');
define('POSTVAULT_VERSION', '1.0.0');
define('POSTVAULT_DIR', str_replace('\\', '/', dirname(__DIR__)) . '/');

// Minimal WordPress function stubs used by isolated pure classes.
if (!function_exists('wp_parse_url')) {
    function wp_parse_url($url, $component = -1)
    {
        return parse_url($url, $component);
    }
}
if (!function_exists('wp_json_encode')) {
    function wp_json_encode($value, $flags = 0)
    {
        return json_encode($value, $flags);
    }
}
if (!function_exists('sanitize_key')) {
    function sanitize_key($key)
    {
        return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $key));
    }
}
if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field($str)
    {
        return trim(strip_tags((string) $str));
    }
}
if (!function_exists('absint')) {
    function absint($val)
    {
        return abs((int) $val);
    }
}

require_once POSTVAULT_DIR . 'includes/class-autoloader.php';
require_once POSTVAULT_DIR . 'includes/ImporterKit/PostVaultImporter.php';
\PostVault\Autoloader::register();

$passed = 0;
$failed = 0;

function pv_assert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

// 1. Jalali date conversion
[$jy, $jm, $jd] = \PostVault\Jalali::gregorian_to_jalali(2026, 3, 21);
pv_assert($jy === 1405 && $jm === 1 && $jd === 1, 'Jalali: 2026-03-21 == 1405/01/01 (Nowruz)');

[$jy2, $jm2, $jd2] = \PostVault\Jalali::gregorian_to_jalali(2025, 1, 1);
pv_assert($jy2 === 1403 && $jm2 === 10 && $jd2 === 12, 'Jalali: 2025-01-01 == 1403/10/12');

pv_assert(\PostVault\Jalali::to_persian_digits('1405/01/01') === '۱۴۰۵/۰۱/۰۱', 'Jalali: Persian digits conversion');
pv_assert(\PostVault\Jalali::format_bytes(1536) === '1.50 KB', 'Jalali: format_bytes KB');

// 2. Security: Zip Slip, path traversal, filename sanitization, CSV injection, SSRF
pv_assert(
    \PostVault\Security::sanitize_archive_path('../../etc/passwd') === 'etc/passwd',
    'Security: Zip Slip traversal stripped'
);
pv_assert(
    \PostVault\Security::sanitize_archive_path('C:\\Windows\\System32\\..\\foo.jpg') === 'Windows/System32/foo.jpg',
    'Security: Windows drive & backslash normalized'
);
pv_assert(
    \PostVault\Security::sanitize_filename('shell.php') === 'shell.php.txt',
    'Security: Dangerous .php extension neutralized'
);
pv_assert(
    \PostVault\Security::safe_csv_cell('=SUM(A1:A5)') === "'=SUM(A1:A5)",
    'Security: CSV formula injection neutralized (=)'
);
pv_assert(
    \PostVault\Security::safe_csv_cell('+cmd') === "'+cmd",
    'Security: CSV formula injection neutralized (+)'
);
pv_assert(
    \PostVault\Security::safe_csv_cell('سلام دنیا') === 'سلام دنیا',
    'Security: Normal Persian CSV text untouched'
);
pv_assert(
    \PostVault\Security::is_public_ip('127.0.0.1') === false,
    'Security SSRF: blocks IPv4 loopback'
);
pv_assert(
    \PostVault\Security::is_public_ip('10.0.0.15') === false,
    'Security SSRF: blocks RFC1918 10.x'
);
pv_assert(
    \PostVault\Security::is_public_ip('169.254.169.254') === false,
    'Security SSRF: blocks cloud metadata IP'
);
pv_assert(
    \PostVault\Security::is_public_ip('::1') === false,
    'Security SSRF: blocks IPv6 loopback'
);
pv_assert(
    \PostVault\Security::is_public_ip('8.8.8.8') === true,
    'Security SSRF: allows public IP'
);
pv_assert(
    \PostVault\Security::validate_remote_url('file:///etc/passwd')['ok'] === false,
    'Security SSRF: blocks file:// scheme'
);
pv_assert(
    \PostVault\Security::validate_remote_url('http://user:pass@example.com/a.jpg')['ok'] === false,
    'Security SSRF: blocks embedded credentials'
);

// 3. Export option sanitizer
$sanitized = \PostVault\Security::sanitize_export_options([
    'post_types'         => ['post', 'attachment', 'revision', 'product!'],
    'post_statuses'      => ['publish', 'trash', 'invalid'],
    'formats'            => ['json', 'sql', 'exe'],
    'rewrite_media_base' => '/uploads/blog',
    'batch_size'         => 999,
    'sql_table_prefix'   => 'pv_; DROP TABLE users;--',
]);
pv_assert($sanitized['post_types'] === ['post', 'product'], 'Sanitizer: strips attachment/revision & sanitizes slugs');
pv_assert($sanitized['post_statuses'] === ['publish'], 'Sanitizer: allowlists post statuses');
pv_assert($sanitized['formats'] === ['json', 'sql'], 'Sanitizer: allowlists formats');
pv_assert($sanitized['rewrite_media_base'] === '/uploads/blog/', 'Sanitizer: appends trailing slash on rewrite base');
pv_assert($sanitized['batch_size'] === 200, 'Sanitizer: clamps batch_size to max 200');
pv_assert($sanitized['sql_table_prefix'] === 'pv_', 'Sanitizer: sanitizes SQL prefix safely');

// 4. HTML to Markdown converter (including Persian UTF-8, code block, table, image, list)
$md = (new \PostVault\HtmlToMarkdown())->convert(
    '<!-- wp:heading --><h2>عنوان فارسی</h2><!-- /wp:heading -->'
    . '<p>این یک <strong>متن تست</strong> با <a href="https://example.com">لینک</a> است.</p>'
    . '<figure><img src="/media/2026/12/hero.png" alt="کاور"><figcaption>توضیح تصویر</figcaption></figure>'
    . '<ul><li>مورد اول</li><li>مورد دوم</li></ul>'
    . '<pre><code class="language-php">&lt;?php echo "ok";</code></pre>'
    . '<table><tr><th>نام</th><th>وضعیت</th></tr><tr><td>پست</td><td>فعال</td></tr></table>'
);
pv_assert(strpos($md, '## عنوان فارسی') !== false, 'Markdown: converts Persian heading & strips block comments');
pv_assert(strpos($md, '**متن تست**') !== false, 'Markdown: bold formatting');
pv_assert(strpos($md, '[لینک](https://example.com)') !== false, 'Markdown: links');
pv_assert(strpos($md, '![کاور](/media/2026/12/hero.png)') !== false, 'Markdown: images with alt');
pv_assert(strpos($md, '- مورد اول') !== false, 'Markdown: unordered lists');
pv_assert(strpos($md, '```php') !== false, 'Markdown: fenced code block with language');
pv_assert(strpos($md, '| نام | وضعیت |') !== false, 'Markdown: tables');

// 5. UrlRewriter (src, lazy data-src, srcset descriptors, CSS url(), https/http variants)
$rewriter = new \PostVault\UrlRewriter();
$html = '<img src="https://old.test/wp-content/uploads/2026/05/pic.jpg" '
    . 'data-lazy-src="http://old.test/wp-content/uploads/2026/05/pic.jpg" '
    . 'srcset="https://old.test/wp-content/uploads/2026/05/pic-300x200.jpg 300w, https://old.test/wp-content/uploads/2026/05/pic.jpg 1200w">'
    . '<div style="background-image: url(\'https://old.test/wp-content/uploads/2026/05/bg.webp\')"></div>';
$rewritten = $rewriter->rewrite($html, [
    'https://old.test/wp-content/uploads/2026/05/pic.jpg'         => '/media/2026/05/pic.jpg',
    'https://old.test/wp-content/uploads/2026/05/pic-300x200.jpg' => '/media/2026/05/pic-300x200.jpg',
    'https://old.test/wp-content/uploads/2026/05/bg.webp'         => '/media/2026/05/bg.webp',
]);
pv_assert(strpos($rewritten, 'src="/media/2026/05/pic.jpg"') !== false, 'UrlRewriter: rewrites img src');
pv_assert(strpos($rewritten, 'data-lazy-src="/media/2026/05/pic.jpg"') !== false, 'UrlRewriter: rewrites http/https variant in data-lazy-src');
pv_assert(strpos($rewritten, '/media/2026/05/pic-300x200.jpg 300w, /media/2026/05/pic.jpg 1200w') !== false, 'UrlRewriter: preserves srcset descriptors');
pv_assert(strpos($rewritten, "url('/media/2026/05/bg.webp')") !== false, 'UrlRewriter: rewrites CSS background url()');

// 6. MediaExtractor local path resolution + target path layouts
$tmpUploads = sys_get_temp_dir() . '/pv_unit_uploads_' . uniqid();
mkdir($tmpUploads . '/2026/12', 0755, true);
$sampleImg = $tmpUploads . '/2026/12/sample-photo.png';
file_put_contents($sampleImg, 'fake-png-bytes');
$extractor = new \PostVault\MediaExtractor($tmpUploads, 'https://old.test/wp-content/uploads', 'https://old.test');
$resolved = $extractor->resolve_local_path('https://old.test/wp-content/uploads/2026/12/sample-photo.png');
pv_assert(basename($resolved) === 'sample-photo.png', 'MediaExtractor: resolves local upload file on disk');
$pathsDate = $extractor->compute_target_paths(['source_url' => 'https://old.test/wp-content/uploads/2026/12/sample-photo.png', 'local_source_path' => $sampleImg], ['media_layout' => 'date', 'rewrite_media_base' => '/assets/media/']);
pv_assert($pathsDate['archive_rel_path'] === 'media/2026/12/sample-photo.png' && $pathsDate['rewritten_url'] === '/assets/media/2026/12/sample-photo.png', 'MediaExtractor: date layout path & rewrite URL');
$pathsFlat = $extractor->compute_target_paths(['source_url' => 'https://old.test/wp-content/uploads/2026/12/sample-photo.png', 'local_source_path' => $sampleImg], ['media_layout' => 'flat', 'rewrite_media_base' => '{{MEDIA_BASE}}/']);
pv_assert($pathsFlat['archive_rel_path'] === 'media/sample-photo.png' && $pathsFlat['rewritten_url'] === '{{MEDIA_BASE}}/sample-photo.png', 'MediaExtractor: flat layout with {{MEDIA_BASE}}');
$pathsSlug = $extractor->compute_target_paths(['source_url' => 'https://old.test/wp-content/uploads/2026/12/sample-photo.png', 'local_source_path' => $sampleImg], ['media_layout' => 'slug', 'rewrite_media_base' => '/m/'], 'my-article');
pv_assert($pathsSlug['archive_rel_path'] === 'media/my-article/sample-photo.png', 'MediaExtractor: slug layout');
@unlink($sampleImg);
@rmdir($tmpUploads . '/2026/12');
@rmdir($tmpUploads . '/2026');
@rmdir($tmpUploads);

// 7. Standalone PostVaultImporter round-trip test with ZIP + SHA-256 + SQLite PDO
$pkgDir = sys_get_temp_dir() . '/pv_unit_pkg_' . uniqid();
mkdir($pkgDir . '/json', 0755, true);
mkdir($pkgDir . '/media/2026/12', 0755, true);
file_put_contents($pkgDir . '/media/2026/12/hero.png', 'PNGDATA');
$samplePosts = [[
    'id' => 42,
    'post_type' => 'post',
    'status' => 'publish',
    'slug' => 'hello-persian',
    'title' => 'مقاله آزمایشی فارسی',
    'excerpt' => 'خلاصه مقاله',
    'content_rewritten' => '<p>متن با <img src="/media/2026/12/hero.png"></p>',
    'content_markdown' => 'متن',
    'permalink' => 'https://old.test/hello-persian/',
    'author_id' => 1,
    'author' => ['id' => 1, 'username' => 'admin', 'nicename' => 'admin', 'display_name' => 'مدیر', 'email' => '', 'url' => '', 'bio' => ''],
    'taxonomies' => ['category' => [['id' => 5, 'name' => 'آموزش', 'slug' => 'tutorial', 'parent_id' => 0, 'description' => '']]],
    'featured_image' => ['media_id' => 1, 'rewritten_url' => '/media/2026/12/hero.png'],
    'comments' => [['id' => 99, 'parent_id' => 0, 'author_name' => 'علی', 'author_email' => 'ali@test.local', 'content' => 'عالی بود!', 'approved' => '1', 'date_gmt' => '2026-12-27 10:00:00']],
    'seo' => ['title' => 'سئو تست', 'description' => 'توضیحات سئو'],
    'word_count' => 120,
    'reading_time_minutes' => 1,
    'date_gmt' => '2026-12-27 09:00:00',
    'date_jalali' => '1405/10/06 - 12:30',
]];
$sampleMedia = [[
    'id' => 1, 'attachment_id' => 10, 'source_url' => 'https://old.test/hero.png',
    'archive_rel_path' => 'media/2026/12/hero.png', 'rewritten_url' => '/media/2026/12/hero.png',
    'mime_type' => 'image/png', 'file_size' => 7, 'width' => 100, 'height' => 100,
    'sha256' => hash('sha256', 'PNGDATA'), 'alt_text' => 'Hero', 'caption' => '', 'title' => 'Hero',
    'is_external' => false, 'status' => 'copied',
]];
file_put_contents($pkgDir . '/json/posts.json', json_encode($samplePosts, JSON_UNESCAPED_UNICODE));
file_put_contents($pkgDir . '/json/media_map.json', json_encode($sampleMedia, JSON_UNESCAPED_UNICODE));
$manifest = [
    'format' => 'postvault-package',
    'options' => ['rewrite_media_base' => '/media/'],
    'files' => [
        'json/posts.json' => ['size' => filesize($pkgDir . '/json/posts.json'), 'sha256' => hash_file('sha256', $pkgDir . '/json/posts.json')],
        'json/media_map.json' => ['size' => filesize($pkgDir . '/json/media_map.json'), 'sha256' => hash_file('sha256', $pkgDir . '/json/media_map.json')],
        'media/2026/12/hero.png' => ['size' => 7, 'sha256' => hash('sha256', 'PNGDATA')],
    ],
];
file_put_contents($pkgDir . '/manifest.json', json_encode($manifest, JSON_UNESCAPED_UNICODE));

$zipPath = sys_get_temp_dir() . '/pv_unit_archive_' . uniqid() . '.zip';
$zip = new ZipArchive();
$zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$zip->addFile($pkgDir . '/manifest.json', 'manifest.json');
$zip->addFile($pkgDir . '/json/posts.json', 'json/posts.json');
$zip->addFile($pkgDir . '/json/media_map.json', 'json/media_map.json');
$zip->addFile($pkgDir . '/media/2026/12/hero.png', 'media/2026/12/hero.png');
$zip->close();

$verify = \PostVault\Export\ZipPackager::verify_archive($zipPath);
pv_assert($verify['ok'] === true && $verify['verified'] === 3, 'ZipPackager: verifies manifest SHA-256 checksums');

$importer = new PostVaultImporter($zipPath);
$impCheck = $importer->verifyIntegrity();
pv_assert($impCheck['ok'] === true && $impCheck['verified'] === 3, 'PostVaultImporter: verifies ZIP integrity');

$pdo = new PDO('sqlite::memory:');
$impStats = $importer->importIntoPdo($pdo, 'site_', 'https://newsite.ir/assets/', false);
pv_assert(
    $impStats['posts'] === 1 && $impStats['media'] === 1 && $impStats['terms'] === 1 && $impStats['comments'] === 1,
    'PostVaultImporter: imports posts/media/terms/comments into PDO SQLite'
);
$row = $pdo->query("SELECT title, content_html, featured_image_url FROM site_posts WHERE id = 42")->fetch(PDO::FETCH_ASSOC);
pv_assert(
    $row['title'] === 'مقاله آزمایشی فارسی'
    && strpos($row['content_html'], 'https://newsite.ir/assets/2026/12/hero.png') !== false
    && $row['featured_image_url'] === 'https://newsite.ir/assets/2026/12/hero.png',
    'PostVaultImporter: preserves Persian UTF-8 & rewrites media base URL on import'
);

$mediaDest = sys_get_temp_dir() . '/pv_unit_mdest_' . uniqid();
$copyStats = $importer->copyMediaTo($mediaDest);
pv_assert($copyStats['copied'] === 1 && is_file($mediaDest . '/2026/12/hero.png'), 'PostVaultImporter: copies media preserving relative structure');

// Clean up
@unlink($mediaDest . '/2026/12/hero.png');
@rmdir($mediaDest . '/2026/12');
@rmdir($mediaDest . '/2026');
@rmdir($mediaDest);
@unlink($zipPath);
@unlink($pkgDir . '/manifest.json');
@unlink($pkgDir . '/json/posts.json');
@unlink($pkgDir . '/json/media_map.json');
@unlink($pkgDir . '/media/2026/12/hero.png');
@rmdir($pkgDir . '/media/2026/12');
@rmdir($pkgDir . '/media/2026');
@rmdir($pkgDir . '/media');
@rmdir($pkgDir . '/json');
@rmdir($pkgDir);

// 8. Emoji check across entire plugin codebase
$emojiHits = [];
$scanDirs = [POSTVAULT_DIR . 'postvault.php', POSTVAULT_DIR . 'includes', POSTVAULT_DIR . 'templates', POSTVAULT_DIR . 'assets/css', POSTVAULT_DIR . 'assets/js', POSTVAULT_DIR . 'languages'];
foreach ($scanDirs as $sd) {
    $files = is_file($sd) ? [$sd] : iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sd, FilesystemIterator::SKIP_DOTS)));
    foreach ($files as $f) {
        $p = is_string($f) ? $f : $f->getPathname();
        if (!preg_match('/\.(php|css|js|po|pot|md|svg)$/i', $p)) {
            continue;
        }
        $content = (string) file_get_contents($p);
        if (preg_match('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $content)) {
            $emojiHits[] = basename($p);
        }
    }
}
pv_assert(empty($emojiHits), 'Policy: zero emojis in plugin source files' . ($emojiHits ? ' (found in: ' . implode(', ', $emojiHits) . ')' : ''));

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
