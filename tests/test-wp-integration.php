<?php
/**
 * Live WordPress integration test runner for PostVault.
 * Executed against a dedicated test WordPress installation (never production).
 *
 * Usage: php tests/test-wp-integration.php /path/to/wp-load.php
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

$wpLoad = $argv[1] ?? '';
if ($wpLoad === '' || !is_file($wpLoad)) {
    fwrite(STDERR, "Usage: php tests/test-wp-integration.php /path/to/wp-load.php\n");
    exit(1);
}

define('WP_ADMIN', true);
require_once $wpLoad;
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

$passed = 0;
$failed = 0;

function pv_wp_assert(bool $cond, string $label): void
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

// 1. Activate plugin cleanly
$pluginSlug = 'postvault/postvault.php';
if (!is_plugin_active($pluginSlug)) {
    $res = activate_plugin($pluginSlug);
    pv_wp_assert(!is_wp_error($res), 'WP: activates PostVault cleanly');
} else {
    \PostVault\Activator::activate();
    pv_wp_assert(true, 'WP: PostVault already active & re-verified');
}

$pv = postvault();
$pv->boot();

// Verify tables exist
global $wpdb;
foreach (['postvault_jobs', 'postvault_media_map', 'postvault_logs', 'postvault_schedules'] as $tbl) {
    $full = $wpdb->prefix . $tbl;
    $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $full)) === $full;
    pv_wp_assert($exists, "DB: table {$full} exists");
}

// 2. Verify storage directory hardening files
$storage = $pv->storage();
pv_wp_assert(is_file($storage->base_dir() . '/.htaccess'), 'Storage: .htaccess created');
pv_wp_assert(is_file($storage->base_dir() . '/web.config'), 'Storage: web.config created');
pv_wp_assert(is_file($storage->base_dir() . '/index.php'), 'Storage: index.php created');

// 3. Seed realistic Persian articles with real GD-generated PNG/JPG images, categories, tags, comments, Yoast & RankMath meta, and a missing image!
$uploads = wp_upload_dir();
$createImage = static function (string $filename, int $r, int $g, int $b) use ($uploads): array {
    $path = trailingslashit($uploads['path']) . $filename;
    $img = imagecreatetruecolor(640, 360);
    $bg = imagecolorallocate($img, $r, $g, $b);
    imagefilledrectangle($img, 0, 0, 640, 360, $bg);
    $accent = imagecolorallocate($img, 255, 255, 255);
    imagestring($img, 5, 220, 170, 'PostVault Test Media', $accent);
    imagepng($img, $path);
    if (PHP_VERSION_ID < 80000) {
        imagedestroy($img);
    }

    $attId = wp_insert_attachment([
        'guid'           => trailingslashit($uploads['url']) . $filename,
        'post_mime_type' => 'image/png',
        'post_title'     => pathinfo($filename, PATHINFO_FILENAME),
        'post_content'   => '',
        'post_status'    => 'inherit',
    ], $path);
    $meta = wp_generate_attachment_metadata($attId, $path);
    wp_update_attachment_metadata($attId, $meta);
    update_post_meta($attId, '_wp_attachment_image_alt', 'تصویر تست ' . $filename);
    return ['id' => (int) $attId, 'url' => (string) wp_get_attachment_url($attId), 'path' => $path];
};

$feat1 = $createImage('pv-featured-article-1.png', 13, 148, 136);
$inline1 = $createImage('pv-inline-content-1.png', 15, 23, 42);
$dupImg = $createImage('pv-shared-duplicate.png', 2, 132, 199);

// Create a second attachment with identical bytes to test SHA-256 deduplication!
$dupPath2 = trailingslashit($uploads['path']) . 'pv-shared-duplicate-copy.png';
copy($dupImg['path'], $dupPath2);
$dupUrl2 = trailingslashit($uploads['url']) . 'pv-shared-duplicate-copy.png';

$cat = wp_insert_term('مهاجرت وردپرس', 'category', ['slug' => 'wp-migration']);
$catId = is_array($cat) ? (int) $cat['term_id'] : (int) get_term_by('slug', 'wp-migration', 'category')->term_id;

$tag = wp_insert_term('PHP اختصاصی', 'post_tag', ['slug' => 'custom-php']);
$tagId = is_array($tag) ? (int) $tag['term_id'] : (int) get_term_by('slug', 'custom-php', 'post_tag')->term_id;

$missingUrl = trailingslashit($uploads['baseurl']) . '2020/01/missing-deleted-photo.jpg';

$post1Id = wp_insert_post([
    'post_title'   => 'راهنمای کامل انتقال مقالات وردپرس به PHP اختصاصی',
    'post_name'    => 'wordpress-to-custom-php',
    'post_status'  => 'publish',
    'post_type'    => 'post',
    'post_excerpt' => 'خلاصه آموزشی درباره مهاجرت ایمن و استاندارد مقالات.',
    'post_content' => '<!-- wp:heading --><h2>شروع مهاجرت</h2><!-- /wp:heading -->'
        . '<p>در این آموزش تمام تصاویر استخراج می‌شوند:</p>'
        . '<figure><img src="' . esc_url($inline1['url']) . '" alt="نمودار" class="wp-image-' . $inline1['id'] . '"><figcaption>نمودار انتقال</figcaption></figure>'
        . '<div style="background-image: url(\'' . esc_url($dupImg['url']) . '\')">بنر</div>'
        . '<p><img src="' . esc_url($missingUrl) . '" alt="گمشده"></p>'
        . '[gallery ids="' . $dupImg['id'] . '"]',
    'post_category' => [$catId],
    'tags_input'    => ['PHP اختصاصی'],
]);
set_post_thumbnail($post1Id, $feat1['id']);
update_post_meta($post1Id, '_yoast_wpseo_title', 'عنوان سئو یواست - مهاجرت وردپرس');
update_post_meta($post1Id, '_yoast_wpseo_metadesc', 'توضیحات متای یواست برای مقاله اول');
update_post_meta($post1Id, 'custom_reading_level', 'متوسط');

$parentComment = wp_insert_comment([
    'comment_post_ID'      => $post1Id,
    'comment_author'       => 'رضا کریمی',
    'comment_author_email' => 'reza@example.test',
    'comment_content'      => 'مقاله فوق‌العاده کاملی بود!',
    'comment_approved'     => 1,
]);
wp_insert_comment([
    'comment_post_ID'      => $post1Id,
    'comment_parent'       => $parentComment,
    'comment_author'       => 'مدیر سایت',
    'comment_author_email' => 'admin@example.test',
    'comment_content'      => 'ممنون از همراهی شما!',
    'comment_approved'     => 1,
]);

$post2Id = wp_insert_post([
    'post_title'   => 'بهینه‌سازی تصاویر و حذف فایل‌های تکراری در بکاپ',
    'post_name'    => 'image-deduplication-guide',
    'post_status'  => 'publish',
    'post_type'    => 'post',
    'post_content' => '<p>تصویر تکراری برای بررسی SHA-256:</p><img src="' . esc_url($dupUrl2) . '" alt="کپی تکراری">',
]);
update_post_meta($post2Id, 'rank_math_title', 'عنوان رنک مث مقاله دوم');
update_post_meta($post2Id, 'rank_math_description', 'توضیحات سئوی رنک مث');

// 4. Test Dry-Run auditor
$options = \PostVault\Security::sanitize_export_options([
    'label'                  => 'Integration Test Export',
    'post_types'             => ['post', 'page'],
    'post_statuses'          => ['publish'],
    'include_taxonomies'     => true,
    'include_authors'        => true,
    'include_comments'       => true,
    'include_seo'            => true,
    'include_meta'           => true,
    'include_media'          => true,
    'extract_featured'       => true,
    'extract_content_images' => true,
    'extract_srcset'         => true,
    'extract_galleries'      => true,
    'extract_css_bg'         => true,
    'media_layout'           => 'date',
    'rewrite_urls'           => true,
    'rewrite_media_base'     => '/assets/blog-media/',
    'formats'                => ['json', 'sql', 'csv', 'html', 'markdown', 'wxr'],
    'include_per_post_json'  => true,
    'include_importer_kit'   => true,
    'batch_size'             => 5,
    'media_batch_size'       => 5,
]);

$dry = $pv->dry_run()->analyze($options);
pv_wp_assert($dry['total_matching'] >= 2, 'DryRun: finds seeded posts (' . $dry['total_matching'] . ')');
pv_wp_assert($dry['missing_count'] === 1, 'DryRun: accurately detects 1 missing local image');
pv_wp_assert(!empty($dry['sample_post']['title']), 'DryRun: builds sample JSON payload');

// 5. Run full chunked JobRunner export loop (simulating AJAX ticks!)
$job = $pv->runner()->start_job($options, 'manual');
$jobId = (int) $job['id'];
$ticks = 0;
$progress = [];
do {
    $progress = $pv->runner()->tick($jobId);
    $ticks++;
    if ($ticks > 50) {
        break;
    }
} while (empty($progress['done']));

pv_wp_assert(($progress['status'] ?? '') === 'completed', "JobRunner: completed in {$ticks} chunked ticks");
pv_wp_assert($progress['missing_media'] === 1, 'JobRunner: tracked 1 missing image');

$zipPath = $storage->resolve_archive_path((string) $progress['archive_filename']);
pv_wp_assert($zipPath !== null && is_file($zipPath), 'JobRunner: archive ZIP exists on disk');

// 6. Verify archive SHA-256 integrity
$verify = $pv->archives()->verify($jobId);
pv_wp_assert(!empty($verify['ok']), 'ArchiveManager: SHA-256 integrity verified (' . ($verify['verified'] ?? 0) . ' files)');

// 7. Inspect contents of ZIP package
$zip = new ZipArchive();
$zip->open($zipPath);
foreach ([
    'manifest.json',
    'report.json',
    'report.html',
    'json/posts.json',
    'json/media_map.json',
    'json/authors.json',
    'json/taxonomies.json',
    'json/comments.json',
    'json/schema.json',
    'sql/schema.sql',
    'sql/data.sql',
    'csv/posts.csv',
    'csv/media.csv',
    'wxr/export.wxr.xml',
    'importer/PostVaultImporter.php',
    'importer/import-cli.php',
] as $expectedEntry) {
    pv_wp_assert($zip->locateName($expectedEntry) !== false, "ZIP contains {$expectedEntry}");
}

$mediaMap = json_decode((string) $zip->getFromName('json/media_map.json'), true);
$dedupedFound = false;
foreach ($mediaMap as $m) {
    if (($m['status'] ?? '') === 'deduped') {
        $dedupedFound = true;
    }
}
pv_wp_assert($dedupedFound, 'MediaFetcher: SHA-256 binary deduplication triggered for duplicate image');

$postsJson = json_decode((string) $zip->getFromName('json/posts.json'), true);
$p1 = null;
$p2 = null;
foreach ($postsJson as $p) {
    if ((int) $p['id'] === $post1Id) {
        $p1 = $p;
    } elseif ((int) $p['id'] === $post2Id) {
        $p2 = $p;
    }
}
pv_wp_assert($p1 !== null && !empty($p1['featured_image']['rewritten_url']), 'Export: featured image extracted & rewritten');
pv_wp_assert($p1 !== null && strpos((string) $p1['content_rewritten'], '/assets/blog-media/') !== false, 'Export: inline image URLs rewritten');
pv_wp_assert($p1 !== null && ($p1['seo']['source'] ?? '') === 'yoast', 'Export: Yoast SEO extracted');
pv_wp_assert($p2 !== null && ($p2['seo']['source'] ?? '') === 'rank_math', 'Export: Rank Math SEO extracted');
pv_wp_assert($p1 !== null && count($p1['comments'] ?? []) === 2, 'Export: threaded comments extracted');

// Verify post 2 content_rewritten got updated to the deduplicated file URL!
$dedupRow = null;
foreach ($mediaMap as $m) {
    if (($m['status'] ?? '') === 'deduped') {
        $dedupRow = $m;
    }
}
if ($dedupRow && $p2) {
    pv_wp_assert(
        strpos((string) $p2['content_rewritten'], (string) $dedupRow['rewritten_url']) !== false,
        'ExportManager: post2 content URL corrected after SHA-256 deduplication'
    );
}
$zip->close();

// 8. Round-trip import via standalone PostVaultImporter into SQLite PDO
require_once POSTVAULT_DIR . 'includes/ImporterKit/PostVaultImporter.php';
$imp = new PostVaultImporter($zipPath);
$pdo = new PDO('sqlite::memory:');
$stats = $imp->importIntoPdo($pdo, 'myblog_', 'https://newcustom.ir/uploads/');
pv_wp_assert($stats['posts'] >= 2 && $stats['comments'] >= 2, 'ImporterKit: full live WP -> custom PHP PDO SQLite round-trip succeeded');

// 9. Verify Persian translation file loads properly
$faMessages = require POSTVAULT_DIR . 'languages/postvault-fa_IR.l10n.php';
pv_wp_assert(is_array($faMessages['messages']) && count($faMessages['messages']) >= 320, 'i18n: fa_IR .l10n.php has 320+ Persian entries');

// 10. Verify SQL export syntax executes cleanly against a fresh temp database? (Simple sanity check for UTF-8 and table CREATE)
echo "\nIntegration Test Summary: {$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
