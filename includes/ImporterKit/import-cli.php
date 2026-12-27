<?php
/**
 * PostVault Standalone CLI Importer.
 *
 * Usage:
 *   php import-cli.php --source=backup.zip --db-dsn="mysql:host=127.0.0.1;dbname=mysite;charset=utf8mb4" --db-user=root --db-pass="" --media-dest=./public/media --media-url="/media/"
 *   php import-cli.php --source=backup.zip --dry-run
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script must be run from the command line.\n");
}

require_once __DIR__ . '/PostVaultImporter.php';

$opts = getopt('', [
    'source:',
    'db-dsn::',
    'db-user::',
    'db-pass::',
    'prefix::',
    'media-dest::',
    'media-url::',
    'limit::',
    'offset::',
    'dry-run',
    'skip-verify',
]);

if (empty($opts['source'])) {
    fwrite(STDERR, "Error: --source=<path-to-zip-or-dir> is required.\n");
    exit(1);
}

$importer = new PostVaultImporter((string) $opts['source']);

if (!isset($opts['skip-verify'])) {
    echo "[PostVault] Verifying package integrity (SHA-256)...\n";
    $check = $importer->verifyIntegrity();
    if (!$check['ok']) {
        fwrite(STDERR, "[ERROR] Integrity check failed! Missing: " . count($check['missing']) . ", Mismatched: " . count($check['mismatched']) . "\n");
        exit(2);
    }
    echo "[OK] Verified {$check['verified']} files.\n";
}

$dryRun = array_key_exists('dry-run', $opts);
$mediaDest = isset($opts['media-dest']) ? (string) $opts['media-dest'] : '';
$mediaUrl = isset($opts['media-url']) ? (string) $opts['media-url'] : '';
$prefix = isset($opts['prefix']) ? (string) $opts['prefix'] : 'pv_';
$offset = isset($opts['offset']) ? max(0, (int) $opts['offset']) : 0;
$limit = isset($opts['limit']) ? max(0, (int) $opts['limit']) : 0;

if ($mediaDest !== '' && !$dryRun) {
    echo "[PostVault] Copying media to {$mediaDest}...\n";
    $mediaStats = $importer->copyMediaTo($mediaDest, false);
    echo "[OK] Copied: {$mediaStats['copied']}, Skipped: {$mediaStats['skipped']}, Missing: {$mediaStats['missing']}\n";
}

if (!empty($opts['db-dsn'])) {
    $pdo = new PDO(
        (string) $opts['db-dsn'],
        isset($opts['db-user']) ? (string) $opts['db-user'] : null,
        isset($opts['db-pass']) ? (string) $opts['db-pass'] : null
    );
    echo "[PostVault] Importing into database" . ($dryRun ? ' (DRY RUN)' : '') . "...\n";
    $stats = $importer->importIntoPdo($pdo, $prefix, $mediaUrl, $dryRun, $offset, $limit);
    echo "[OK] Posts: {$stats['posts']}, Media: {$stats['media']}, Authors: {$stats['authors']}, Terms: {$stats['terms']}, Comments: {$stats['comments']}\n";
} elseif ($dryRun) {
    $count = $importer->eachPost(static function (array $post): void {
        echo " - [{$post['id']}] {$post['post_type']}: {$post['title']} (" . count($post['media'] ?? []) . " media)\n";
    }, $offset, $limit > 0 ? $limit : 10);
    echo "[DRY-RUN] Previewed {$count} posts.\n";
} else {
    echo "[PostVault] No --db-dsn supplied; integrity check completed.\n";
}
