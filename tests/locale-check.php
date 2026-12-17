<?php

declare(strict_types=1);

/*
 * Fails when code uses a translation key that locale/en.yml doesn't have, or en.yml has a key no code
 * uses. Write keys out in full ('vendor-id.forum.x.y'): a key built at runtime can't be checked.
 *
 * Run: php tests/locale-check.php (CI runs it in the composer job).
 */

require __DIR__.'/../vendor/autoload.php';

use Symfony\Component\Yaml\Yaml;

$root = dirname(__DIR__);
$composer = json_decode((string) file_get_contents("$root/composer.json"), true);
$prefix = str_replace('/', '-', is_array($composer) && is_string($composer['name'] ?? null) ? $composer['name'] : '');

/** @param array<mixed> $tree */
function flatten(array $tree, string $path = ''): array
{
    $keys = [];
    foreach ($tree as $key => $value) {
        $full = $path === '' ? (string) $key : $path.'.'.$key;
        $keys = array_merge($keys, is_array($value) ? flatten($value, $full) : [$full]);
    }

    return $keys;
}

$yaml = Yaml::parseFile("$root/locale/en.yml");
$defined = is_array($yaml) && is_array($yaml[$prefix] ?? null) ? flatten($yaml[$prefix]) : [];

$used = [];
foreach (['js/src', 'src'] as $dir) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$dir", FilesystemIterator::SKIP_DOTS)) as $file) {
        if (preg_match('/\.(tsx?|php)$/', (string) $file)) {
            preg_match_all('/'.preg_quote($prefix, '/').'\.([a-z0-9_.]+[a-z0-9_])/', (string) file_get_contents((string) $file), $m);
            $used = array_merge($used, $m[1]);
        }
    }
}
// Settings and permissions share the prefix but are not translation keys.
$used = array_values(array_unique(array_filter($used, fn (string $key): bool => preg_match('/^(forum|admin|api|email|lib)\./', $key) === 1)));

$missing = array_diff($used, $defined);
$unused = array_diff($defined, $used);
foreach ($missing as $key) {
    fwrite(STDERR, "Missing from en.yml: $prefix.$key\n");
}
foreach ($unused as $key) {
    fwrite(STDERR, "Not used anywhere: $prefix.$key\n");
}
echo count($used).' keys used, '.count($defined)." defined.\n";
exit($missing || $unused ? 1 : 0);
