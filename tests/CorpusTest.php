<?php

declare(strict_types=1);

namespace Exelearning\ContentDelivery\Tests;

use Exelearning\ContentDelivery\PreviewArchive;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

/**
 * Extract every package of https://github.com/ateeducacion/elpx-test-corpus.
 *
 * Set ELPX_TEST_CORPUS to a checkout to run these tests; without it they look for a sibling
 * checkout and are skipped when there is none.
 */
final class CorpusTest extends TestCase
{
    use Workspace;

    /** Packages that are not a web preview, by reason. Every other one extracts unchanged. */
    private const REFUSED = [
        'edge/case-collision.elpx' => 'invalid_entry',
        'edge/legacy-elp.elp' => 'missing_index',
        'edge/nested-package.zip' => 'missing_index',
        'edge/wrapped-in-folder.elpx' => 'missing_index',
        'invalid/multiple-nested-packages.zip' => 'missing_index',
        'invalid/not-a-zip.elpx' => 'invalid_zip',
        'invalid/truncated-zip.elpx' => 'invalid_zip',
        'invalid/zip-slip.elpx' => 'invalid_entry',
    ];

    private static function root(): ?string
    {
        $configured = getenv('ELPX_TEST_CORPUS');
        $root = is_string($configured) && $configured !== '' ? $configured : dirname(__DIR__, 2) . '/elpx-test-corpus';
        if (is_file("$root/corpus/index.json")) {
            return $root;
        }
        if (is_string($configured) && $configured !== '') {
            throw new \RuntimeException("ELPX_TEST_CORPUS has no corpus/index.json: $configured");
        }
        return null;
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function packages(): iterable
    {
        $root = self::root();
        if ($root === null) {
            yield 'corpus not found' => ['', null];
            return;
        }
        /** @var array{cases: list<array{file: string, sha256: string}>} $index */
        $index = json_decode((string) file_get_contents("$root/corpus/index.json"), true, 512, JSON_THROW_ON_ERROR);
        foreach ($index['cases'] as $case) {
            $file = "$root/corpus/{$case['file']}";
            if (hash_file('sha256', $file) !== $case['sha256']) {
                throw new \RuntimeException("The corpus does not match its index: {$case['file']}");
            }
            yield $case['file'] => [$file, self::REFUSED[$case['file']] ?? null];
        }
        foreach (glob("$root/assets/*-player.zip") ?: [] as $player) {
            yield 'assets/' . basename($player) => [$player, null];
        }
    }

    /** @dataProvider packages */
    #[DataProvider('packages')]
    public function testExtractsThePackage(string $archive, ?string $expected): void
    {
        if ($archive === '') {
            self::markTestSkipped('Set ELPX_TEST_CORPUS to a checkout of ateeducacion/elpx-test-corpus.');
        }
        $directory = $this->workspace() . '/target';
        mkdir($directory, 0700);

        $result = PreviewArchive::extract($archive, $directory, 100000, 1 << 30, static fn(): bool => true);
        self::assertSame($expected, $result);
        self::assertSame(['target'], array_values(array_diff((array) scandir($this->workspace()), ['.', '..'])));
        if ($expected !== null) {
            return;
        }

        $zip = new ZipArchive();
        self::assertTrue($zip->open($archive, ZipArchive::RDONLY));
        $files = [];
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $name = (string) $zip->getNameIndex($i);
            if (!str_ends_with($name, '/')) {
                $files[$name] = hash('sha256', (string) $zip->getFromIndex($i));
            }
        }
        $zip->close();

        $extracted = [];
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($items as $item) {
            /** @var \SplFileInfo $item */
            $name = str_replace('\\', '/', substr($item->getPathname(), strlen($directory) + 1));
            $extracted[$name] = (string) hash_file('sha256', $item->getPathname());
        }
        ksort($files, SORT_STRING);
        ksort($extracted, SORT_STRING);
        self::assertSame($files, $extracted);
    }
}
