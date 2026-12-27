<?php
/**
 * Builds a clean, marketplace-ready WordPress plugin ZIP package in dist/postvault-{version}.zip.
 *
 * Usage: php scripts/build-release.php
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

$root = str_replace('\\', '/', dirname(__DIR__));
$mainFile = file_get_contents($root . '/postvault.php');
if (!preg_match('/Version:\s*([0-9]+\.[0-9]+\.[0-9]+)/', (string) $mainFile, $m)) {
    exit("Could not detect plugin version.\n");
}
$version = $m[1];

$distDir = $root . '/dist';
if (!is_dir($distDir)) {
    mkdir($distDir, 0755, true);
}

$zipPath = $distDir . '/postvault-' . $version . '.zip';
if (is_file($zipPath)) {
    unlink($zipPath);
}

$excludePrefixes = [
    '.git/',
    '.git',
    'dist/',
    'build/',
    'node_modules/',
    'vendor/',
    'tests/',
    'marketing/',
    'marketplace/',
    'scripts/',
    'docs/',
    '.gitignore',
    '.gitattributes',
    'composer.json',
    'README.md',
    'README.fa.md',
];

$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    exit("Failed to create release ZIP.\n");
}

$it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
);

$count = 0;
foreach ($it as $file) {
    if (!$file->isFile()) {
        continue;
    }
    $full = str_replace('\\', '/', $file->getPathname());
    $rel = ltrim(substr($full, strlen($root)), '/');

    $skip = false;
    foreach ($excludePrefixes as $prefix) {
        if ($rel === rtrim($prefix, '/') || strpos($rel, $prefix) === 0) {
            $skip = true;
            break;
        }
    }
    if ($skip) {
        continue;
    }

    $zip->addFile($full, 'postvault/' . $rel);
    $count++;
}

$zip->close();
echo sprintf("Built %s (%d files, %s bytes)\n", basename($zipPath), $count, number_format((int) filesize($zipPath)));
