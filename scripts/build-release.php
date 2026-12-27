<?php
/**
 * Builds isolated, marketplace-specific WordPress plugin ZIP packages:
 *   - dist/postvault-zhaket-{version}.zip     (Zhaket Guard only, zero Rightchin references)
 *   - dist/postvault-rightchin-{version}.zip  (Rightchin API only, zero Zhaket references)
 *   - dist/postvault-dev-{version}.zip        (Optional --target=dev unrestricted build)
 *
 * Also runs an automated competitor-reference leak check inside every built ZIP.
 *
 * Usage:
 *   php scripts/build-release.php
 *   php scripts/build-release.php --target=zhaket
 *   php scripts/build-release.php --target=rightchin
 *   php scripts/build-release.php --target=dev
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

$opts = getopt('', ['target::']);
$requested = isset($opts['target']) ? strtolower(trim((string) $opts['target'])) : 'all';
$targets = $requested === 'all' ? ['zhaket', 'rightchin'] : [$requested];

$allowedTargets = ['zhaket', 'rightchin', 'dev'];
foreach ($targets as $t) {
    if (!in_array($t, $allowedTargets, true)) {
        fwrite(STDERR, "Invalid target '{$t}'. Allowed: all, zhaket, rightchin, dev.\n");
        exit(1);
    }
}

$root = str_replace('\\', '/', dirname(__DIR__));
$mainFile = (string) file_get_contents($root . '/postvault.php');
if (!preg_match('/Version:\s*([0-9]+\.[0-9]+\.[0-9]+)/', $mainFile, $m)) {
    fwrite(STDERR, "Could not detect plugin version.\n");
    exit(1);
}
$version = $m[1];

$distDir = $root . '/dist';
if (!is_dir($distDir)) {
    mkdir($distDir, 0755, true);
}

$baseExcludes = [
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

$targetConfig = [
    'zhaket' => [
        'license_mode'   => 'zhaket',
        'exclude_files'  => [
            'includes/License/class-rightchin-adapter.php',
            'includes/License/class-null-provider.php',
        ],
        'strip_po_terms' => ['rightchin', 'rtl-theme', 'unrestricted', 'راستچین', 'راست چین'],
        'forbidden'      => ['rightchin', 'rtl-theme', 'rtltheme', 'راستچین', 'راست چین'],
        'changelog_line' => '- Dedicated Zhaket release with Zhaket Guard license adapter.',
    ],
    'rightchin' => [
        'license_mode'   => 'rightchin',
        'exclude_files'  => [
            'includes/License/class-zhaket-adapter.php',
            'includes/License/class-null-provider.php',
        ],
        'strip_po_terms' => ['zhaket', 'unrestricted', 'ژاکت'],
        'forbidden'      => ['zhaket', 'ژاکت', 'ژآکت'],
        'changelog_line' => '- Dedicated Rightchin release with Rightchin license adapter.',
    ],
    'dev' => [
        'license_mode'   => 'unrestricted',
        'exclude_files'  => [],
        'strip_po_terms' => [],
        'forbidden'      => [],
        'changelog_line' => '- Development build with all license adapters.',
    ],
];

$exitCode = 0;

foreach ($targets as $target) {
    $cfg = $targetConfig[$target];
    $zipName = "postvault-{$target}-{$version}.zip";
    $zipPath = $distDir . '/' . $zipName;
    if (is_file($zipPath)) {
        unlink($zipPath);
    }

    $excludes = array_merge($baseExcludes, $cfg['exclude_files']);
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        fwrite(STDERR, "Failed to create {$zipName}.\n");
        exit(1);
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
        foreach ($excludes as $prefix) {
            if ($rel === rtrim($prefix, '/') || strpos($rel, $prefix) === 0) {
                $skip = true;
                break;
            }
        }
        if ($skip) {
            continue;
        }

        $entryName = 'postvault/' . $rel;

        // Tailor target constants and strip inactive comments inside postvault.php
        if ($rel === 'postvault.php') {
            $content = (string) file_get_contents($full);
            $content = (string) preg_replace(
                "/define\('POSTVAULT_MARKETPLACE',\s*'[^']*'\);/",
                "define('POSTVAULT_MARKETPLACE', '{$target}');",
                $content
            );
            $content = (string) preg_replace(
                "/define\('POSTVAULT_LICENSE_MODE',\s*'[^']*'\);/",
                "define('POSTVAULT_LICENSE_MODE', '{$cfg['license_mode']}');",
                $content
            );
            if ($target !== 'dev') {
                $label = $target === 'zhaket' ? 'Zhaket' : 'Rightchin';
                $content = (string) preg_replace(
                    '#^\s*// Build target:.*$#m',
                    "    // Dedicated {$label} release build.",
                    $content
                );
                $content = (string) preg_replace(
                    "#^\s*// Options: 'unrestricted'.*$#m",
                    "    // Active license adapter: {$label}.",
                    $content
                );
            }
            $zip->addFromString($entryName, $content);
            $count++;
            continue;
        }

        // Strip inactive adapter registration blocks and cross-marketplace comments
        if ($rel === 'includes/License/class-license-manager.php') {
            $content = (string) file_get_contents($full);
            if ($target === 'zhaket') {
                $content = str_replace('(Unrestricted / Rightchin / Zhaket)', '(Zhaket Guard)', $content);
                $content = (string) preg_replace('/\s*if \(class_exists\((?:NullProvider|RightchinAdapter)::class\)\)\s*\{[^}]*\}/s', '', $content);
            } elseif ($target === 'rightchin') {
                $content = str_replace('(Unrestricted / Rightchin / Zhaket)', '(Rightchin)', $content);
                $content = (string) preg_replace('/\s*if \(class_exists\((?:NullProvider|ZhaketAdapter)::class\)\)\s*\{[^}]*\}/s', '', $content);
            }
            $zip->addFromString($entryName, $content);
            $count++;
            continue;
        }

        if ($rel === 'includes/License/interface-license-provider.php') {
            $content = (string) file_get_contents($full);
            if ($target === 'zhaket') {
                $content = str_replace('(Rightchin / Zhaket)', '(Zhaket Guard)', $content);
            } elseif ($target === 'rightchin') {
                $content = str_replace('(Rightchin / Zhaket)', '(Rightchin)', $content);
            }
            $zip->addFromString($entryName, $content);
            $count++;
            continue;
        }

        if ($rel === 'includes/Admin/class-ajax-controller.php' && $target !== 'dev') {
            $content = (string) file_get_contents($full);
            $content = str_replace("'unrestricted'", "'{$cfg['license_mode']}'", $content);
            $zip->addFromString($entryName, $content);
            $count++;
            continue;
        }

        // Tailor CHANGELOG.md per target
        if ($rel === 'CHANGELOG.md' && $target !== 'dev') {
            $content = (string) file_get_contents($full);
            $content = (string) preg_replace(
                '/^- Added modular marketplace license adapters.*$/m',
                $cfg['changelog_line'],
                $content
            );
            $zip->addFromString($entryName, $content);
            $count++;
            continue;
        }

        // Filter & recompile translation files per target so competitor strings never ship
        if ($target !== 'dev' && $rel === 'languages/postvault-fa_IR.po') {
            $filteredPo = filterPoBlocks((string) file_get_contents($full), $cfg['strip_po_terms']);
            $entries = parsePoString($filteredPo);
            $zip->addFromString($entryName, $filteredPo);
            $zip->addFromString('postvault/languages/postvault-fa_IR.mo', buildMoBinary($entries));
            $zip->addFromString('postvault/languages/postvault-fa_IR.l10n.php', buildL10nPhpString($entries));
            $count += 3;
            continue;
        }
        if ($target !== 'dev' && in_array($rel, ['languages/postvault-fa_IR.mo', 'languages/postvault-fa_IR.l10n.php'], true)) {
            // Recompiled directly from filtered .po above
            continue;
        }
        if ($target !== 'dev' && $rel === 'languages/postvault.pot') {
            $filteredPot = filterPoBlocks((string) file_get_contents($full), $cfg['strip_po_terms']);
            $zip->addFromString($entryName, $filteredPot);
            $count++;
            continue;
        }

        $zip->addFile($full, $entryName);
        $count++;
    }

    $zip->close();

    // For Zhaket, wrap the clean WP-installable plugin ZIP inside Zhaket's required folder layout:
    //   1- Plugins/postvault-{version}.zip
    //   2- Documentation/Documentation.pdf
    //   Help.pdf
    if ($target === 'zhaket') {
        $leaks = verifyNoLeaks($zipPath, $cfg['forbidden']);
        if (!empty($leaks)) {
            fwrite(STDERR, "[FAIL] {$zipName} (inner plugin): leaked forbidden term(s):\n  - " . implode("\n  - ", $leaks) . "\n");
            $exitCode = 1;
            continue;
        }

        $innerTmp = $distDir . "/.tmp-postvault-{$version}.zip";
        rename($zipPath, $innerTmp);

        $outer = new ZipArchive();
        if ($outer->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($innerTmp);
            fwrite(STDERR, "Failed to create outer Zhaket package {$zipName}.\n");
            exit(1);
        }

        $outer->addFile($innerTmp, "1- Plugins/postvault-{$version}.zip");

        $helpPdf = $root . '/marketplace/zhaket/Help.pdf';
        if (is_file($helpPdf)) {
            $outer->addFile($helpPdf, 'Help.pdf');
        } else {
            fwrite(STDERR, "[WARN] Help.pdf missing at marketplace/zhaket/Help.pdf\n");
        }

        $docPdf = $root . '/marketplace/zhaket/Documentation.pdf';
        if (is_file($docPdf)) {
            $outer->addFile($docPdf, '2- Documentation/Documentation.pdf');
        }

        $outer->close();
        @unlink($innerTmp);

        $size = number_format((int) filesize($zipPath));
        echo sprintf(
            "[OK] Built Zhaket package %s (1- Plugins/postvault-%s.zip + 2- Documentation/Documentation.pdf + Help.pdf, %d inner files, %s bytes, 0 leaks)\n",
            $zipName,
            $version,
            $count,
            $size
        );
        continue;
    }

    // Automated competitor-mention leak verification inside the built archive
    $leaks = verifyNoLeaks($zipPath, $cfg['forbidden']);
    $size = number_format((int) filesize($zipPath));
    if (!empty($leaks)) {
        fwrite(STDERR, "[FAIL] {$zipName}: leaked forbidden term(s):\n  - " . implode("\n  - ", $leaks) . "\n");
        $exitCode = 1;
    } else {
        echo sprintf("[OK] Built %s (%d files, %s bytes, 0 leaks)\n", $zipName, $count, $size);
    }
}

exit($exitCode);

/**
 * Remove PO/POT blocks whose msgid or msgstr mentions any forbidden term.
 *
 * @param string[] $terms
 */
function filterPoBlocks(string $content, array $terms): string
{
    if (empty($terms)) {
        return $content;
    }
    $blocks = preg_split("/\r?\n\r?\n/", $content) ?: [];
    $kept = [];
    foreach ($blocks as $i => $block) {
        if ($i === 0) {
            $kept[] = $block;
            continue;
        }
        $hit = false;
        foreach ($terms as $term) {
            if (stripos($block, $term) !== false) {
                $hit = true;
                break;
            }
        }
        if (!$hit) {
            $kept[] = $block;
        }
    }
    return implode("\n\n", $kept) . "\n";
}

/**
 * @return array<string,string>
 */
function parsePoString(string $content): array
{
    $lines = preg_split("/\r?\n/", $content) ?: [];
    $entries = [];
    $msgid = null;
    $msgstr = null;
    $mode = '';

    $flush = static function () use (&$entries, &$msgid, &$msgstr): void {
        if ($msgid !== null && $msgstr !== null && $msgstr !== '') {
            $entries[$msgid] = $msgstr;
        }
        $msgid = null;
        $msgstr = null;
    };

    foreach ($lines as $rawLine) {
        $line = trim($rawLine);
        if ($line === '' || $line[0] === '#') {
            if ($line === '') {
                $flush();
                $mode = '';
            }
            continue;
        }
        if (strpos($line, 'msgid ') === 0) {
            $flush();
            $mode = 'id';
            $msgid = unquotePoToken(substr($line, 6));
        } elseif (strpos($line, 'msgstr ') === 0) {
            $mode = 'str';
            $msgstr = unquotePoToken(substr($line, 7));
        } elseif ($line[0] === '"') {
            if ($mode === 'id' && $msgid !== null) {
                $msgid .= unquotePoToken($line);
            } elseif ($mode === 'str' && $msgstr !== null) {
                $msgstr .= unquotePoToken($line);
            }
        }
    }
    $flush();
    return $entries;
}

function unquotePoToken(string $token): string
{
    $token = trim($token);
    if (strlen($token) >= 2 && $token[0] === '"' && substr($token, -1) === '"') {
        $token = substr($token, 1, -1);
    }
    return stripcslashes($token);
}

/**
 * @param array<string,string> $entries
 */
function buildMoBinary(array $entries): string
{
    ksort($entries, SORT_STRING);
    $count = count($entries);
    $originals = '';
    $translations = '';
    $idsTable = [];
    $strsTable = [];

    $headerSize = 28;
    $origTableOffset = $headerSize;
    $transTableOffset = $origTableOffset + ($count * 8);
    $stringsOffset = $transTableOffset + ($count * 8);

    foreach ($entries as $orig => $trans) {
        $orig = (string) $orig;
        $idsTable[] = [strlen($orig), $stringsOffset + strlen($originals)];
        $originals .= $orig . "\0";
    }

    $transDataOffset = $stringsOffset + strlen($originals);
    foreach ($entries as $trans) {
        $trans = (string) $trans;
        $strsTable[] = [strlen($trans), $transDataOffset + strlen($translations)];
        $translations .= $trans . "\0";
    }

    $bin = pack('V7', 0x950412de, 0, $count, $origTableOffset, $transTableOffset, 0, 0);
    foreach ($idsTable as $pair) {
        $bin .= pack('V2', $pair[0], $pair[1]);
    }
    foreach ($strsTable as $pair) {
        $bin .= pack('V2', $pair[0], $pair[1]);
    }
    return $bin . $originals . $translations;
}

/**
 * @param array<string,string> $entries
 */
function buildL10nPhpString(array $entries): string
{
    $header = $entries[''] ?? '';
    unset($entries['']);
    $data = ['messages' => $entries];
    if ($header !== '') {
        $data['headers'] = ['MIME-Version' => '1.0', 'Content-Type' => 'text/plain; charset=UTF-8'];
    }
    return "<?php\nreturn " . var_export($data, true) . ";\n";
}

/**
 * Scan every text entry in a built ZIP to ensure zero competitor marketplace terms leaked.
 *
 * @param string[] $forbidden
 * @return string[]
 */
function verifyNoLeaks(string $zipPath, array $forbidden): array
{
    if (empty($forbidden)) {
        return [];
    }
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) {
        return ['Could not open ZIP for leak verification'];
    }
    $textExts = ['php', 'js', 'css', 'json', 'md', 'txt', 'po', 'pot', 'svg', 'xml', 'sql'];
    $hits = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, $textExts, true)) {
            continue;
        }
        $body = (string) $zip->getFromIndex($i);
        foreach ($forbidden as $term) {
            if (stripos($body, $term) !== false) {
                $hits[] = "{$name} contains '{$term}'";
            }
        }
    }
    $zip->close();
    return $hits;
}
