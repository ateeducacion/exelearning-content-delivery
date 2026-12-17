<?php
declare(strict_types=1);

use AteEducacion\ContentDelivery\AssetResponse;
use AteEducacion\ContentDelivery\PreviewArchive;

require __DIR__ . '/../src/AssetResponse.php';
require __DIR__ . '/../src/PreviewArchive.php';

$count = 0;
function check(bool $result, string $case): void
{
    global $count;
    if (!$result) {
        throw new RuntimeException("Failed: $case");
    }
    ++$count;
}

foreach ([
    [null, 200, 0, 10, null],
    ['bytes=2-5', 206, 2, 4, 'bytes 2-5/10'],
    ['bytes=7-', 206, 7, 3, 'bytes 7-9/10'],
    ['bytes=-4', 206, 6, 4, 'bytes 6-9/10'],
    ['bytes=-999', 206, 0, 10, 'bytes 0-9/10'],
    ['bytes=2-9999999999999999999999999', 206, 2, 8, 'bytes 2-9/10'],
    ['bytes=9999999999999999999999999-', 416, 0, 0, 'bytes */10'],
    ['bytes=10-', 416, 0, 0, 'bytes */10'],
    ['bytes=-0', 416, 0, 0, 'bytes */10'],
    ['bytes=3-2', 200, 0, 10, null],
    ['bytes=12-2', 200, 0, 10, null],
    ['bytes=-', 200, 0, 10, null],
    ['bytes=0-1,4-7', 200, 0, 10, null],
    ['items=1-2', 200, 0, 10, null],
] as [$range, $status, $offset, $length, $contentRange]) {
    $reply = AssetResponse::plan(10, 'abc', $range);
    check([$reply['status'], $reply['offset'], $reply['length'], $reply['headers']['Content-Range'] ?? null]
        === [$status, $offset, $length, $contentRange], $range ?? 'full');
}
foreach (['"abc"', 'W/"abc"', '"other", "abc"', '*'] as $candidate) {
    $reply = AssetResponse::plan(10, 'abc', 'bytes=100-', $candidate);
    check($reply['status'] === 304 && $reply['length'] === 0 && !isset($reply['headers']['Content-Range']), $candidate);
}
foreach (['"old"', 'W/"abc"', 'abc', 'Wed, 21 Oct 2015 07:28:00 GMT'] as $candidate) {
    check(AssetResponse::plan(10, 'abc', 'bytes=0-1', null, $candidate)['status'] === 200, "If-Range $candidate");
}
check(AssetResponse::plan(10, 'abc', 'bytes=0-1', null, '"abc"')['status'] === 206, 'strong If-Range');
check(AssetResponse::plan(0, 'abc', 'bytes=0-')['status'] === 416, 'empty resource');
$head = AssetResponse::plan(10, 'abc', 'bytes=0-1', null, null, true);
check($head['status'] === 200 && !$head['length'] && $head['headers']['Content-Length'] === '10', 'HEAD');
try {
    AssetResponse::plan(10, "bad\r\ntag");
    check(false, 'invalid response token accepted');
} catch (InvalidArgumentException $expected) {
    check(true, 'invalid response token rejected');
}

foreach (['', '/file', 'a//b', './a', 'a/../b', 'C:/c', 'a\b', 'f:stream', 'a. ', "a\0b", "a\xff", 'nul.txt'] as $path) {
    check(!PreviewArchive::safePath($path), "unsafe path $path");
}
foreach (['a/b.pdf', 'html/Tema #1.html', '100% natural.jpg', 'música/á.ogg'] as $path) {
    check(PreviewArchive::safePath($path), $path);
}

$root = sys_get_temp_dir() . '/delivery-' . bin2hex(random_bytes(12));
mkdir($root, 0700);
try {
    $asset = $root . '/video';
    $stream = fopen($asset, 'wb');
    fseek($stream, 200 * 1024 * 1024 - 4);
    fwrite($stream, 'tail');
    fclose($stream);
    $last = AssetResponse::plan(filesize($asset), 'abc', 'bytes=-4');
    ob_start();
    $ok = AssetResponse::stream($asset, $last);
    check(ob_get_clean() === 'tail' && $ok, 'tail of 200 MiB with a 32 MiB heap');
    check(!AssetResponse::stream($asset, ['offset' => 0, 'length' => -1]), 'negative length');
    check(AssetResponse::stream($asset, $head), 'HEAD has no payload');
    check(!AssetResponse::stream($root . '/missing', $last), 'asset gone');
    $test = static function (array $files, int $entries = 20, int $limit = 1024, bool $link = false) use ($root) {
        $path = $root . '/archive.zip';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files as $name => $data) {
            if ($data === null) {
                $zip->addEmptyDir($name);
            } else {
                $zip->addFromString($name, $data);
            }
        }
        if ($link) {
            $zip->setExternalAttributesName('link', ZipArchive::OPSYS_UNIX, 0120777 << 16);
        }
        $zip->close();
        $dir = $root . '/' . bin2hex(random_bytes(5));
        mkdir($dir, 0700);
        return PreviewArchive::extract($path, $dir, $entries, $limit, static fn($p) => $p !== '.metadata');
    };
    $index = ['index.html' => 'ok'];
    check($test($index + ['empty' => null, 'data/a' => '', 'tema/note' => 'xyz'], 4, 5) === null, 'exact limits');
    check($test(['other.html' => 'x']) === 'missing_index', 'missing index');
    check($test(['index.html' => null]) === 'missing_index', 'index directory');
    check($test($index, 0) === 'too_many_entries', 'entries');
    check($test($index + ['a' => 'y'], 2, 2) === 'too_large', 'aggregate size');
    check($test($index + ['.metadata' => 'x']) === 'invalid_entry', 'host policy');
    check($test($index + ['INDEX.HTML' => 'x']) === 'invalid_entry', 'aliases');
    check($test($index + ['link' => 'index.html'], 2, 100, true) === 'invalid_entry', 'link');
    check($test($index + ['../outside' => 'x']) === 'invalid_entry' && !file_exists("$root/outside"), 'containment');
    check($test($index + ['a' => 'file', 'a/b' => 'other']) !== null, 'file as directory');
    check(PreviewArchive::extract("$root/archive.zip", $root, 20, 1024, fn() => true) === 'storage', 'non-empty target');
    $archive = "$root/archive.zip";
    $dest = "$root/clean";
    mkdir($dest, 0700);
    $read = static fn() => PreviewArchive::extract($archive, $dest, 10, 1024, static fn() => true);
    file_put_contents($archive, 'not a zip');
    check($read() === 'invalid_zip', 'not an archive');

    $zip = new ZipArchive();
    $zip->open($archive, ZipArchive::OVERWRITE);
    $zip->addFromString('index.html', 'unique payload');
    $zip->setCompressionName('index.html', ZipArchive::CM_STORE);
    $zip->close();
    file_put_contents($archive, str_replace('unique payload', 'broken payload', file_get_contents($archive)));
    check($read() !== null, 'corrupted payload');
} finally {
    $items = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS);
    foreach (new RecursiveIteratorIterator($items, RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($root);
}
echo "OK ($count checks)\n";
