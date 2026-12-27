<?php
/**
 * Pure-PHP gettext compiler: parses .po files and writes binary .mo + WP 6.5+ .l10n.php files.
 * Zero msgfmt dependency.
 *
 * Usage: php scripts/compile-translations.php
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

$langDir = dirname(__DIR__) . '/languages';
$poFiles = glob($langDir . '/*.po');
if (!$poFiles) {
    exit("No .po files found.\n");
}

foreach ($poFiles as $poPath) {
    $entries = parsePo($poPath);
    $moPath = preg_replace('/\.po$/', '.mo', $poPath);
    $phpPath = preg_replace('/\.po$/', '.l10n.php', $poPath);

    writeMo($entries, $moPath);
    writeL10nPhp($entries, $phpPath);

    echo sprintf(
        "Compiled %s -> %s (%d entries) & %s\n",
        basename($poPath),
        basename($moPath),
        count($entries),
        basename($phpPath)
    );
}

/**
 * Parse a .po file into [msgid => msgstr] pairs.
 *
 * @return array<string,string>
 */
function parsePo(string $path): array
{
    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) {
        return [];
    }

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
            $msgid = unquotePo(substr($line, 6));
        } elseif (strpos($line, 'msgstr ') === 0) {
            $mode = 'str';
            $msgstr = unquotePo(substr($line, 7));
        } elseif ($line[0] === '"') {
            if ($mode === 'id' && $msgid !== null) {
                $msgid .= unquotePo($line);
            } elseif ($mode === 'str' && $msgstr !== null) {
                $msgstr .= unquotePo($line);
            }
        }
    }
    $flush();

    return $entries;
}

function unquotePo(string $token): string
{
    $token = trim($token);
    if (strlen($token) >= 2 && $token[0] === '"' && substr($token, -1) === '"') {
        $token = substr($token, 1, -1);
    }
    return stripcslashes($token);
}

/**
 * Write GNU gettext binary .mo file (little-endian).
 *
 * @param array<string,string> $entries
 */
function writeMo(array $entries, string $outPath): void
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
        $trans = (string) $trans;
        $idsTable[] = [strlen($orig), $stringsOffset + strlen($originals)];
        $originals .= $orig . "\0";
    }

    $transDataOffset = $stringsOffset + strlen($originals);
    foreach ($entries as $trans) {
        $trans = (string) $trans;
        $strsTable[] = [strlen($trans), $transDataOffset + strlen($translations)];
        $translations .= $trans . "\0";
    }

    $bin = pack(
        'V7',
        0x950412de,       // magic
        0,                // revision
        $count,           // number of strings
        $origTableOffset, // offset of original table
        $transTableOffset,// offset of translation table
        0,                // hash table size
        0                 // hash table offset
    );

    foreach ($idsTable as $pair) {
        $bin .= pack('V2', $pair[0], $pair[1]);
    }
    foreach ($strsTable as $pair) {
        $bin .= pack('V2', $pair[0], $pair[1]);
    }
    $bin .= $originals . $translations;

    file_put_contents($outPath, $bin);
}

/**
 * Write WordPress 6.5+ fast PHP translation array (.l10n.php).
 *
 * @param array<string,string> $entries
 */
function writeL10nPhp(array $entries, string $outPath): void
{
    $header = $entries[''] ?? '';
    unset($entries['']);
    $data = [
        'messages' => $entries,
    ];
    if ($header !== '') {
        $data['headers'] = ['MIME-Version' => '1.0', 'Content-Type' => 'text/plain; charset=UTF-8'];
    }
    $export = "<?php\nreturn " . var_export($data, true) . ";\n";
    file_put_contents($outPath, $export);
}
