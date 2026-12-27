<?php
/**
 * Standalone PHP Importer SDK reference tab view.
 *
 * @package PostVault
 */

defined('ABSPATH') || exit;

$cli_snippet = <<<'CMD'
php importer/import-cli.php \
  --source=postvault-backup.zip \
  --db-dsn="mysql:host=127.0.0.1;dbname=my_custom_site;charset=utf8mb4" \
  --db-user=root \
  --db-pass="" \
  --media-dest=/var/www/my_site/public/media \
  --media-url="https://mysite.com/media/"
CMD;

$php_snippet = <<<'PHP'
require_once __DIR__ . '/importer/PostVaultImporter.php';

$importer = new PostVaultImporter(__DIR__ . '/postvault-backup.zip');
$check = $importer->verifyIntegrity();

if (!$check['ok']) {
    throw new RuntimeException('Corrupted backup archive.');
}

// 1. Copy all extracted images to your public uploads folder
$importer->copyMediaTo('/var/www/mysite/public/uploads/blog');

// 2. Iterate through every article and insert into your own PHP schema
$oldBase = $importer->getManifest()['options']['rewrite_media_base'] ?? '/media/';

$importer->eachPost(function (array $post) use ($pdo, $oldBase): void {
    $html = PostVaultImporter::rewriteMediaBase(
        $post['content_rewritten'],
        $oldBase,
        '/uploads/blog/'
    );
    $stmt = $pdo->prepare(
        'INSERT INTO articles (title, slug, body_html, cover_url, seo_title, published_at)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $post['title'],
        $post['slug'],
        $html,
        $post['featured_image']['rewritten_url'] ?? null,
        $post['seo']['title'] ?? '',
        $post['date_gmt'],
    ]);
});
PHP;
?>
<div class="pv-grid-2">
    <div class="pv-card">
        <div class="pv-card-head">
            <div>
                <h2><i class="ri-terminal-box-line"></i> <?php esc_html_e('CLI Quick Import', 'postvault'); ?></h2>
                <p><?php esc_html_e('Run directly from your server terminal with zero WordPress or Composer dependencies.', 'postvault'); ?></p>
            </div>
            <button type="button" class="pv-btn pv-btn-sm pv-btn-outline pv-copy-btn" data-copy-target="pv-code-cli">
                <i class="ri-file-copy-line"></i><span><?php esc_html_e('Copy', 'postvault'); ?></span>
            </button>
        </div>
        <pre id="pv-code-cli" class="pv-code" dir="ltr"><code><?php echo esc_html($cli_snippet); ?></code></pre>

        <h3 class="pv-subheading"><i class="ri-folder-3-line"></i> <?php esc_html_e('Export Package Structure', 'postvault'); ?></h3>
        <ul class="pv-tree-list" dir="ltr">
            <li><strong>manifest.json</strong> <span><?php esc_html_e('Metadata & SHA-256 checksums for every file', 'postvault'); ?></span></li>
            <li><strong>json/</strong> <span>posts.json, media_map.json, authors.json, taxonomies.json, comments.json, schema.json</span></li>
            <li><strong>sql/</strong> <span>schema.sql + data.sql (utf8mb4 InnoDB)</span></li>
            <li><strong>csv/</strong> <span>posts.csv, media.csv, taxonomies.csv, comments.csv</span></li>
            <li><strong>html/ &amp; markdown/</strong> <span><?php esc_html_e('Standalone articles & YAML frontmatter .md files', 'postvault'); ?></span></li>
            <li><strong>media/</strong> <span><?php esc_html_e('Featured, inline, gallery & srcset images', 'postvault'); ?></span></li>
            <li><strong>importer/</strong> <span>PostVaultImporter.php, import-cli.php, example-custom-site.php</span></li>
            <li><strong>report.html</strong> <span><?php esc_html_e('Visual summary & missing images report', 'postvault'); ?></span></li>
        </ul>
    </div>

    <div class="pv-card">
        <div class="pv-card-head">
            <div>
                <h2><i class="ri-code-s-slash-line"></i> <?php esc_html_e('Custom PHP Site Integration', 'postvault'); ?></h2>
                <p><?php esc_html_e('Map exported WordPress articles cleanly into your own custom PHP tables.', 'postvault'); ?></p>
            </div>
            <button type="button" class="pv-btn pv-btn-sm pv-btn-outline pv-copy-btn" data-copy-target="pv-code-php">
                <i class="ri-file-copy-line"></i><span><?php esc_html_e('Copy', 'postvault'); ?></span>
            </button>
        </div>
        <pre id="pv-code-php" class="pv-code" dir="ltr"><code><?php echo esc_html($php_snippet); ?></code></pre>
    </div>
</div>
