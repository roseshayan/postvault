<?php
/**
 * Example: Integrating a PostVault export package into your own custom PHP project.
 */

require_once __DIR__ . '/PostVaultImporter.php';

// 1. Open either the exported .zip archive or the extracted folder.
$importer = new PostVaultImporter(__DIR__ . '/../');

// 2. Verify SHA-256 checksums before importing.
$integrity = $importer->verifyIntegrity();
if (!$integrity['ok']) {
    die('Backup integrity check failed!');
}

// 3. Copy all exported images into your public uploads directory.
// $importer->copyMediaTo('/var/www/my-php-site/public/uploads/blog');

// 4. Connect to your custom PHP site's database.
$pdo = new PDO(
    'mysql:host=127.0.0.1;dbname=my_custom_site;charset=utf8mb4',
    'db_user',
    'db_password',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

// 5. Option A: Import into PostVault's normalized tables directly.
// $stats = $importer->importIntoPdo($pdo, 'blog_', 'https://mysite.com/uploads/blog/');

// 6. Option B: Map every article directly into your own existing articles table!
$oldBase = (string) ($importer->getManifest()['options']['rewrite_media_base'] ?? '/media/');

$importer->eachPost(static function (array $post) use ($pdo, $oldBase): void {
    $html = PostVaultImporter::rewriteMediaBase(
        (string) $post['content_rewritten'],
        $oldBase,
        '/uploads/blog/'
    );

    $featured = !empty($post['featured_image']['rewritten_url'])
        ? PostVaultImporter::rewriteMediaBase((string) $post['featured_image']['rewritten_url'], $oldBase, '/uploads/blog/')
        : null;

    $stmt = $pdo->prepare(
        'INSERT INTO articles (title, slug, body_html, excerpt, cover_image, seo_title, seo_description, published_at)
         VALUES (:title, :slug, :body_html, :excerpt, :cover_image, :seo_title, :seo_description, :published_at)'
    );

    $stmt->execute([
        ':title'           => $post['title'],
        ':slug'            => $post['slug'],
        ':body_html'       => $html,
        ':excerpt'         => $post['excerpt'],
        ':cover_image'     => $featured,
        ':seo_title'       => $post['seo']['title'] ?? '',
        ':seo_description' => $post['seo']['description'] ?? '',
        ':published_at'    => $post['date_gmt'],
    ]);
});
