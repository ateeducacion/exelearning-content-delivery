<?php

declare(strict_types=1);

namespace Exelearning\ContentDelivery\Tests;

use Exelearning\ContentDelivery\AssetResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Reconstruct each package via bounded byte ranges from https://github.com/ateeducacion/elpx-test-corpus.
 *
 * Set ELPX_TEST_CORPUS to a checkout to run these tests; without it they look for a sibling
 * checkout and are skipped when there is none.
 */
final class CorpusTest extends TestCase
{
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

    /** @return iterable<string, array{string, string}> */
    public static function packages(): iterable
    {
        $root = self::root();
        if ($root === null) {
            yield 'corpus not found' => ['', ''];
            return;
        }
        /** @var array{cases: list<array{file: string, sha256: string}>} $index */
        $index = json_decode((string) file_get_contents("$root/corpus/index.json"), true, 512, JSON_THROW_ON_ERROR);
        foreach ($index['cases'] as $case) {
            $file = "$root/corpus/{$case['file']}";
            if (hash_file('sha256', $file) !== $case['sha256']) {
                throw new \RuntimeException("The corpus does not match its index: {$case['file']}");
            }
            yield $case['file'] => [$file, $case['sha256']];
        }
        foreach (glob("$root/assets/*-player.zip") ?: [] as $player) {
            yield 'assets/' . basename($player) => [$player, (string) hash_file('sha256', $player)];
        }
    }

    /** @dataProvider packages */
    #[DataProvider('packages')]
    public function testRangesReconstructThePackage(string $archive, string $expected): void
    {
        if ($archive === '') {
            self::markTestSkipped('Set ELPX_TEST_CORPUS to a checkout of ateeducacion/elpx-test-corpus.');
        }
        $size = (int) filesize($archive);
        $hash = hash_init('sha256');
        for ($offset = 0; $offset < $size; $offset += 65536) {
            $end = $offset + 65535;
            $plan = AssetResponse::plan($size, $expected, "bytes=$offset-$end", null, '"' . $expected . '"');
            self::assertSame(206, $plan['status']);
            ob_start();
            $sent = AssetResponse::stream($archive, $plan);
            $bytes = (string) ob_get_clean();
            self::assertTrue($sent);
            self::assertSame(min(65536, $size - $offset), strlen($bytes));
            hash_update($hash, $bytes);
        }
        self::assertSame($expected, hash_final($hash));
    }
}
