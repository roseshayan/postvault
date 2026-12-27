<?php
/**
 * PostVault Standalone PHP Importer SDK (Zero WordPress Dependencies).
 *
 * Works with PHP 7.4+ on any custom PHP website (plain PHP, Laravel, Symfony, Slim, CodeIgniter, etc.).
 * Supports reading directly from a PostVault .zip archive or extracted directory,
 * verifying SHA-256 manifest checksums, copying media safely, iterating articles,
 * and importing directly into MySQL/MariaDB or SQLite via PDO.
 */

class PostVaultImporter
{
    /** @var string */
    private $sourcePath;

    /** @var string */
    private $workingDir = '';

    /** @var bool */
    private $ownsTempDir = false;

    /** @var array<string,mixed> */
    private $manifest = [];

    public function __construct(string $sourcePath)
    {
        $this->sourcePath = $sourcePath;
        if (is_file($sourcePath) && strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION)) === 'zip') {
            $this->extractZip($sourcePath);
        } elseif (is_dir($sourcePath)) {
            $this->workingDir = rtrim(str_replace('\\', '/', $sourcePath), '/');
        } else {
            throw new RuntimeException('PostVault source path not found or unsupported: ' . $sourcePath);
        }

        $manifestFile = $this->workingDir . '/manifest.json';
        if (!is_file($manifestFile)) {
            throw new RuntimeException('manifest.json not found in PostVault package.');
        }

        $decoded = json_decode((string) file_get_contents($manifestFile), true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Invalid manifest.json format.');
        }
        $this->manifest = $decoded;
    }

    public function __destruct()
    {
        if ($this->ownsTempDir && $this->workingDir !== '' && is_dir($this->workingDir)) {
            $this->removeDir($this->workingDir);
        }
    }

    /**
     * Return parsed manifest metadata.
     *
     * @return array<string,mixed>
     */
    public function getManifest(): array
    {
        return $this->manifest;
    }

    /**
     * Return the resolved extracted package directory.
     */
    public function getWorkingDir(): string
    {
        return $this->workingDir;
    }

    /**
     * Verify SHA-256 checksums for every file listed in manifest.json.
     *
     * @return array{ok:bool,verified:int,missing:string[],mismatched:string[]}
     */
    public function verifyIntegrity(): array
    {
        $files = (array) ($this->manifest['files'] ?? []);
        $verified = 0;
        $missing = [];
        $mismatched = [];

        foreach ($files as $rel => $meta) {
            $rel = $this->sanitizeRelPath((string) $rel);
            $full = $this->workingDir . '/' . $rel;
            if ($rel === '' || !is_file($full)) {
                $missing[] = (string) $rel;
                continue;
            }
            $expected = (string) ($meta['sha256'] ?? '');
            $actual = (string) hash_file('sha256', $full);
            if ($expected !== '' && !hash_equals($expected, $actual)) {
                $mismatched[] = $rel;
            } else {
                $verified++;
            }
        }

        return [
            'ok'         => empty($missing) && empty($mismatched),
            'verified'   => $verified,
            'missing'    => $missing,
            'mismatched' => $mismatched,
        ];
    }

    /**
     * Iterate through all exported articles (supports both single posts.json and chunked parts).
     *
     * @param callable(array<string,mixed>):void $callback
     * @return int Number of articles yielded
     */
    public function eachPost(callable $callback, int $offset = 0, int $limit = 0): int
    {
        $files = $this->resolvePostJsonFiles();
        $seen = 0;
        $yielded = 0;

        foreach ($files as $file) {
            $posts = json_decode((string) file_get_contents($file), true);
            if (!is_array($posts)) {
                continue;
            }
            foreach ($posts as $post) {
                if (!is_array($post)) {
                    continue;
                }
                if ($seen < $offset) {
                    $seen++;
                    continue;
                }
                $seen++;
                $callback($post);
                $yielded++;
                if ($limit > 0 && $yielded >= $limit) {
                    return $yielded;
                }
            }
        }

        return $yielded;
    }

    /**
     * Read exported media map array.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getMediaMap(): array
    {
        $file = $this->workingDir . '/json/media_map.json';
        if (!is_file($file)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }

    /**
     * Read exported taxonomies dictionary.
     *
     * @return array<string,array<int,array<string,mixed>>>
     */
    public function getTaxonomies(): array
    {
        $file = $this->workingDir . '/json/taxonomies.json';
        if (!is_file($file)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }

    /**
     * Read exported authors list.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getAuthors(): array
    {
        $file = $this->workingDir . '/json/authors.json';
        if (!is_file($file)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }

    /**
     * Copy all exported media files into your custom PHP site's public upload folder.
     *
     * @return array{copied:int,skipped:int,missing:int}
     */
    public function copyMediaTo(string $destinationDir, bool $overwrite = false): array
    {
        $destinationDir = rtrim(str_replace('\\', '/', $destinationDir), '/');
        if (!is_dir($destinationDir) && !mkdir($destinationDir, 0755, true)) {
            throw new RuntimeException('Could not create media destination directory: ' . $destinationDir);
        }

        $stats = ['copied' => 0, 'skipped' => 0, 'missing' => 0];
        $sourceMedia = $this->workingDir . '/media';
        if (!is_dir($sourceMedia)) {
            return $stats;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceMedia, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $full = str_replace('\\', '/', $file->getPathname());
            $rel = ltrim(substr($full, strlen($sourceMedia)), '/');
            $safeRel = $this->sanitizeRelPath($rel);
            if ($safeRel === '') {
                $stats['skipped']++;
                continue;
            }
            $target = $destinationDir . '/' . $safeRel;
            if (is_file($target) && !$overwrite) {
                $stats['skipped']++;
                continue;
            }
            $dir = dirname($target);
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            if (copy($full, $target)) {
                $stats['copied']++;
            } else {
                $stats['missing']++;
            }
        }

        return $stats;
    }

    /**
     * Replace the exported media base URL prefix (or {{MEDIA_BASE}}) with your target URL.
     */
    public static function rewriteMediaBase(string $html, string $oldBase, string $newBase): string
    {
        $oldBase = rtrim($oldBase, '/');
        $newBase = rtrim($newBase, '/');
        if ($oldBase === '' || $oldBase === $newBase) {
            return $html;
        }
        return str_replace([$oldBase . '/', '{{MEDIA_BASE}}/'], [$newBase . '/', $newBase . '/'], $html);
    }

    /**
     * Create normalized tables and import all articles/media/terms/comments via PDO (MySQL or SQLite).
     *
     * @return array{posts:int,media:int,authors:int,terms:int,comments:int}
     */
    public function importIntoPdo(
        PDO $pdo,
        string $tablePrefix = 'pv_',
        string $mediaUrlBase = '',
        bool $dryRun = false,
        int $offset = 0,
        int $limit = 0
    ): array {
        $prefix = preg_replace('/[^a-zA-Z0-9_]/', '', $tablePrefix) ?: 'pv_';
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $oldBase = (string) ($this->manifest['options']['rewrite_media_base'] ?? '/media/');

        if (!$dryRun) {
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->ensurePdoSchema($pdo, $prefix, $driver);
        }

        $stats = ['posts' => 0, 'media' => 0, 'authors' => 0, 'terms' => 0, 'comments' => 0];
        $seenAuthors = [];
        $seenTerms = [];

        if (!$dryRun) {
            $pdo->beginTransaction();
        }

        try {
            $upsertPrefix = $driver === 'sqlite' ? 'INSERT OR REPLACE INTO' : 'REPLACE INTO';

            foreach ($this->getMediaMap() as $m) {
                $stats['media']++;
                if ($dryRun) {
                    continue;
                }
                $rewritten = (string) ($m['rewritten_url'] ?? '');
                if ($mediaUrlBase !== '') {
                    $rewritten = self::rewriteMediaBase($rewritten, $oldBase, $mediaUrlBase);
                }
                $stmt = $pdo->prepare("{$upsertPrefix} `{$prefix}media` (id, source_attachment_id, source_url, archive_rel_path, rewritten_url, mime_type, file_size, width, height, sha256, alt_text, caption, title, is_external, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    (int) ($m['id'] ?? 0),
                    (int) ($m['attachment_id'] ?? 0),
                    (string) ($m['source_url'] ?? ''),
                    (string) ($m['archive_rel_path'] ?? ''),
                    $rewritten,
                    (string) ($m['mime_type'] ?? ''),
                    (int) ($m['file_size'] ?? 0),
                    (int) ($m['width'] ?? 0),
                    (int) ($m['height'] ?? 0),
                    (string) ($m['sha256'] ?? ''),
                    (string) ($m['alt_text'] ?? ''),
                    (string) ($m['caption'] ?? ''),
                    (string) ($m['title'] ?? ''),
                    !empty($m['is_external']) ? 1 : 0,
                    (string) ($m['status'] ?? ''),
                ]);
            }

            $this->eachPost(function (array $post) use ($pdo, $prefix, $upsertPrefix, $oldBase, $mediaUrlBase, $dryRun, &$stats, &$seenAuthors, &$seenTerms): void {
                $stats['posts']++;
                if ($dryRun) {
                    if (!empty($post['comments']) && is_array($post['comments'])) {
                        $stats['comments'] += count($post['comments']);
                    }
                    return;
                }

                $postId = (int) ($post['id'] ?? 0);
                if (!empty($post['author']) && is_array($post['author'])) {
                    $a = $post['author'];
                    $aid = (int) ($a['id'] ?? 0);
                    if ($aid > 0 && !isset($seenAuthors[$aid])) {
                        $seenAuthors[$aid] = true;
                        $stats['authors']++;
                        $stmt = $pdo->prepare("{$upsertPrefix} `{$prefix}authors` (id, username, nicename, display_name, email, url, bio) VALUES (?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([
                            $aid,
                            (string) ($a['username'] ?? ''),
                            (string) ($a['nicename'] ?? ''),
                            (string) ($a['display_name'] ?? ''),
                            (string) ($a['email'] ?? ''),
                            (string) ($a['url'] ?? ''),
                            (string) ($a['bio'] ?? ''),
                        ]);
                    }
                }

                $contentHtml = (string) ($post['content_rewritten'] ?? '');
                $featuredUrl = (string) ($post['featured_image']['rewritten_url'] ?? '');
                if ($mediaUrlBase !== '') {
                    $contentHtml = self::rewriteMediaBase($contentHtml, $oldBase, $mediaUrlBase);
                    $featuredUrl = self::rewriteMediaBase($featuredUrl, $oldBase, $mediaUrlBase);
                }

                $stmt = $pdo->prepare("{$upsertPrefix} `{$prefix}posts` (id, post_type, status, slug, title, excerpt, content_html, content_markdown, permalink, author_id, featured_media_id, featured_image_url, seo_json, word_count, reading_time_minutes, published_at_gmt, published_jalali) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $postId,
                    (string) ($post['post_type'] ?? 'post'),
                    (string) ($post['status'] ?? 'publish'),
                    (string) ($post['slug'] ?? ''),
                    (string) ($post['title'] ?? ''),
                    (string) ($post['excerpt'] ?? ''),
                    $contentHtml,
                    (string) ($post['content_markdown'] ?? ''),
                    (string) ($post['permalink'] ?? ''),
                    (int) ($post['author_id'] ?? 0),
                    !empty($post['featured_image']['media_id']) ? (int) $post['featured_image']['media_id'] : null,
                    $featuredUrl,
                    json_encode($post['seo'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    (int) ($post['word_count'] ?? 0),
                    (int) ($post['reading_time_minutes'] ?? 1),
                    (string) ($post['date_gmt'] ?? ''),
                    (string) ($post['date_jalali'] ?? ''),
                ]);

                if (!empty($post['taxonomies']) && is_array($post['taxonomies'])) {
                    foreach ($post['taxonomies'] as $tax => $terms) {
                        foreach ($terms as $t) {
                            $tid = (int) ($t['id'] ?? 0);
                            $tk = $tax . ':' . $tid;
                            if (!isset($seenTerms[$tk])) {
                                $seenTerms[$tk] = true;
                                $stats['terms']++;
                                $stmtT = $pdo->prepare("{$upsertPrefix} `{$prefix}terms` (id, taxonomy, name, slug, parent_id, description) VALUES (?, ?, ?, ?, ?, ?)");
                                $stmtT->execute([
                                    $tid,
                                    (string) $tax,
                                    (string) ($t['name'] ?? ''),
                                    (string) ($t['slug'] ?? ''),
                                    (int) ($t['parent_id'] ?? 0),
                                    (string) ($t['description'] ?? ''),
                                ]);
                            }
                            $stmtPT = $pdo->prepare("{$upsertPrefix} `{$prefix}post_terms` (post_id, term_id, taxonomy) VALUES (?, ?, ?)");
                            $stmtPT->execute([$postId, $tid, (string) $tax]);
                        }
                    }
                }

                if (!empty($post['comments']) && is_array($post['comments'])) {
                    foreach ($post['comments'] as $c) {
                        $stats['comments']++;
                        $stmtC = $pdo->prepare("{$upsertPrefix} `{$prefix}comments` (id, post_id, parent_id, author_name, author_email, content, approved, created_at_gmt) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmtC->execute([
                            (int) ($c['id'] ?? 0),
                            $postId,
                            (int) ($c['parent_id'] ?? 0),
                            (string) ($c['author_name'] ?? ''),
                            (string) ($c['author_email'] ?? ''),
                            (string) ($c['content'] ?? ''),
                            (string) ($c['approved'] ?? '1'),
                            (string) ($c['date_gmt'] ?? ''),
                        ]);
                    }
                }
            }, $offset, $limit);

            if (!$dryRun) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if (!$dryRun && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return $stats;
    }

    private function ensurePdoSchema(PDO $pdo, string $prefix, string $driver): void
    {
        if ($driver === 'sqlite') {
            $queries = [
                "CREATE TABLE IF NOT EXISTS `{$prefix}authors` (id INTEGER PRIMARY KEY, username TEXT, nicename TEXT, display_name TEXT, email TEXT, url TEXT, bio TEXT)",
                "CREATE TABLE IF NOT EXISTS `{$prefix}terms` (id INTEGER, taxonomy TEXT, name TEXT, slug TEXT, parent_id INTEGER, description TEXT, PRIMARY KEY (id, taxonomy))",
                "CREATE TABLE IF NOT EXISTS `{$prefix}media` (id INTEGER PRIMARY KEY, source_attachment_id INTEGER, source_url TEXT, archive_rel_path TEXT, rewritten_url TEXT, mime_type TEXT, file_size INTEGER, width INTEGER, height INTEGER, sha256 TEXT, alt_text TEXT, caption TEXT, title TEXT, is_external INTEGER, status TEXT)",
                "CREATE TABLE IF NOT EXISTS `{$prefix}posts` (id INTEGER PRIMARY KEY, post_type TEXT, status TEXT, slug TEXT, title TEXT, excerpt TEXT, content_html TEXT, content_markdown TEXT, permalink TEXT, author_id INTEGER, featured_media_id INTEGER, featured_image_url TEXT, seo_json TEXT, word_count INTEGER, reading_time_minutes INTEGER, published_at_gmt TEXT, published_jalali TEXT)",
                "CREATE TABLE IF NOT EXISTS `{$prefix}post_terms` (post_id INTEGER, term_id INTEGER, taxonomy TEXT, PRIMARY KEY (post_id, term_id, taxonomy))",
                "CREATE TABLE IF NOT EXISTS `{$prefix}comments` (id INTEGER PRIMARY KEY, post_id INTEGER, parent_id INTEGER, author_name TEXT, author_email TEXT, content TEXT, approved TEXT, created_at_gmt TEXT)",
            ];
        } else {
            $queries = [
                "CREATE TABLE IF NOT EXISTS `{$prefix}authors` (id BIGINT UNSIGNED PRIMARY KEY, username VARCHAR(100), nicename VARCHAR(100), display_name VARCHAR(255), email VARCHAR(191), url VARCHAR(255), bio TEXT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS `{$prefix}terms` (id BIGINT UNSIGNED, taxonomy VARCHAR(64), name VARCHAR(255), slug VARCHAR(200), parent_id BIGINT UNSIGNED, description TEXT, PRIMARY KEY (id, taxonomy)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS `{$prefix}media` (id BIGINT UNSIGNED PRIMARY KEY, source_attachment_id BIGINT UNSIGNED, source_url TEXT, archive_rel_path VARCHAR(500), rewritten_url VARCHAR(500), mime_type VARCHAR(100), file_size BIGINT UNSIGNED, width INT UNSIGNED, height INT UNSIGNED, sha256 CHAR(64), alt_text VARCHAR(500), caption TEXT, title VARCHAR(500), is_external TINYINT(1), status VARCHAR(20)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS `{$prefix}posts` (id BIGINT UNSIGNED PRIMARY KEY, post_type VARCHAR(40), status VARCHAR(20), slug VARCHAR(200), title VARCHAR(500), excerpt TEXT, content_html LONGTEXT, content_markdown LONGTEXT, permalink VARCHAR(500), author_id BIGINT UNSIGNED, featured_media_id BIGINT UNSIGNED NULL, featured_image_url VARCHAR(500), seo_json LONGTEXT, word_count INT UNSIGNED, reading_time_minutes INT UNSIGNED, published_at_gmt VARCHAR(40), published_jalali VARCHAR(40)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS `{$prefix}post_terms` (post_id BIGINT UNSIGNED, term_id BIGINT UNSIGNED, taxonomy VARCHAR(64), PRIMARY KEY (post_id, term_id, taxonomy)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS `{$prefix}comments` (id BIGINT UNSIGNED PRIMARY KEY, post_id BIGINT UNSIGNED, parent_id BIGINT UNSIGNED, author_name VARCHAR(255), author_email VARCHAR(191), content TEXT, approved VARCHAR(20), created_at_gmt VARCHAR(40)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            ];
        }

        foreach ($queries as $sql) {
            $pdo->exec($sql);
        }
    }

    /**
     * @return string[]
     */
    private function resolvePostJsonFiles(): array
    {
        $index = $this->workingDir . '/json/index.json';
        if (is_file($index)) {
            $meta = json_decode((string) file_get_contents($index), true);
            if (!empty($meta['parts']) && is_array($meta['parts'])) {
                $out = [];
                foreach ($meta['parts'] as $part) {
                    $path = $this->workingDir . '/' . $this->sanitizeRelPath((string) $part);
                    if (is_file($path)) {
                        $out[] = $path;
                    }
                }
                return $out;
            }
        }

        $single = $this->workingDir . '/json/posts.json';
        return is_file($single) ? [$single] : [];
    }

    /**
     * Safely extract a PostVault ZIP archive with strict Zip Slip protection.
     */
    private function extractZip(string $zipPath): void
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('PHP ZipArchive extension is required to read ZIP packages.');
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Failed to open ZIP archive: ' . $zipPath);
        }

        $temp = sys_get_temp_dir() . '/postvault_imp_' . bin2hex(random_bytes(6));
        if (!mkdir($temp, 0700, true)) {
            $zip->close();
            throw new RuntimeException('Failed to create temp directory: ' . $temp);
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = (string) $zip->getNameIndex($i);
            if (strpos($entry, "\0") !== false || preg_match('#(^|[/\\\\])\.\.([/\\\\]|$)#', $entry) || preg_match('#^[a-zA-Z]:#', $entry)) {
                $zip->close();
                $this->removeDir($temp);
                throw new RuntimeException('Unsafe ZIP entry path rejected: ' . $entry);
            }
        }

        $zip->extractTo($temp);
        $zip->close();

        $this->workingDir = str_replace('\\', '/', $temp);
        $this->ownsTempDir = true;
    }

    private function sanitizeRelPath(string $rel): string
    {
        $rel = str_replace(["\0", '\\'], ['', '/'], $rel);
        $rel = ltrim((string) preg_replace('#^[a-zA-Z]:#', '', $rel), '/');
        $parts = [];
        foreach (explode('/', $rel) as $seg) {
            if ($seg === '' || $seg === '.' || $seg === '..') {
                continue;
            }
            $parts[] = $seg;
        }
        return implode('/', $parts);
    }

    private function removeDir(string $dir): void
    {
        $items = @scandir($dir);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path) && !is_link($path)) {
                $this->removeDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
