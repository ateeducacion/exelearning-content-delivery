<?php

declare(strict_types=1);

namespace Exelearning\ContentDelivery\Tests;

use Exelearning\ContentDelivery\PreviewArchive;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

final class PreviewArchiveTest extends TestCase
{
    use Workspace;

    /** @return iterable<string, array{string}> */
    public static function unsafePaths(): iterable
    {
        foreach (
            [
                '', '/file', 'a/', 'a//b', '.', '..', './a', 'a/../b', 'a/.', 'C:/c', 'a\b', 'f:stream', 'a.', 'a ',
                'a. ', ' .', "a\0b", "a\nb", "a\x1fb", "a\x7fb", "a\xff", 'nul', 'nul.txt', 'a/COM1', 'LPT9.x',
                'COM¹.txt', 'a/lpt²', 'LPT³.pdf',
                'aux', 'prn', 'con.d', 'a<b', 'a>b', 'a"b', 'a|b', 'a?b', 'a*b',
            ] as $path
        ) {
            yield json_encode($path, JSON_INVALID_UTF8_SUBSTITUTE) ?: $path => [$path];
        }
    }

    /** @dataProvider unsafePaths */
    #[DataProvider('unsafePaths')]
    public function testUnsafePaths(string $path): void
    {
        self::assertFalse(PreviewArchive::safePath($path));
    }

    /** @return iterable<string, array{string}> */
    public static function safePaths(): iterable
    {
        foreach (
            [
                'a', 'a/b.pdf', 'html/Tema #1.html', '100% natural.jpg', 'música/á.ogg', '.metadata', 'a/.b',
                'a..b', 'console', 'COM¹a', 'LPT²0',
                'COM0', 'com10', 'LPT', 'nul_x', 'x.nul', ' a', "a'b", 'a+b[1]&{2}',
            ] as $path
        ) {
            yield $path => [$path];
        }
    }

    /** @dataProvider safePaths */
    #[DataProvider('safePaths')]
    public function testSafePaths(string $path): void
    {
        self::assertTrue(PreviewArchive::safePath($path));
    }

    public function testQuestionMarksAreOnlyAllowedForExistingFiles(): void
    {
        self::assertTrue(PreviewArchive::safePath('media/what?.txt', true));
        self::assertFalse(PreviewArchive::safePath('../what?.txt', true));
        self::assertFalse(PreviewArchive::safePath('media/what*.txt', true));
        $archive = $this->archive(['index.html' => 'ok', 'media/what?.txt' => 'old']);
        self::assertSame('invalid_entry', $this->extract($archive, $this->target()));
    }

    public function testExtractsEveryByteAtTheExactLimits(): void
    {
        $files = ['index.html' => 'ok', 'empty/' => null, 'data/a' => '', 'tema/note' => 'xyz'];
        $directory = $this->target();
        self::assertNull(PreviewArchive::extract($this->archive($files), $directory, 6, 5, self::allowAll()));
        if (PHP_OS_FAMILY !== 'Windows') {
            self::assertSame(0, fileperms("$directory/empty") & 0077);
        }
        self::assertSame(
            ['data' => true, 'data/a' => '', 'empty' => true, 'index.html' => 'ok', 'tema' => true,
                'tema/note' => 'xyz'],
            $this->tree($directory)
        );
    }

    public function testExtractsLargeAndCompressedFiles(): void
    {
        $big = random_bytes(200000) . str_repeat('x', 300000);
        $directory = $this->target();
        $archive = $this->archive(['index.html' => 'ok', 'big.bin' => $big, 'stored.txt' => 'raw'], [
            'stored.txt' => static fn(ZipArchive $zip) => $zip->setCompressionName('stored.txt', ZipArchive::CM_STORE),
        ]);
        self::assertNull(PreviewArchive::extract($archive, $directory, 3, strlen($big) + 5, self::allowAll()));
        self::assertSame(['big.bin' => $big, 'index.html' => 'ok', 'stored.txt' => 'raw'], $this->tree($directory));
    }

    public function testOneEntryOverTheLimit(): void
    {
        $archive = $this->archive(['index.html' => 'ok', 'a' => 'b']);
        $policy = static function (): bool {
            self::fail('Check the ZIP entry count before calling the host.');
        };
        self::assertSame('too_many_entries', PreviewArchive::extract($archive, $this->target(), 1, 99, $policy));
        self::assertSame([], $this->tree($this->workspace() . '/target'));
    }

    public function testImplicitFoldersCountOnceAgainstTheEntryLimit(): void
    {
        $archive = $this->archive(['index.html' => 'ok', 'a/b/c' => 'c', 'a/' => null, 'a/b/d' => 'd']);
        $target = $this->target();
        self::assertSame('too_many_entries', $this->extract($archive, $target, 4));
        self::assertSame([], $this->tree($target));
        self::assertNull($this->extract($archive, $target, 5));
    }

    public function testOneByteOverTheLimit(): void
    {
        $archive = $this->archive(['index.html' => 'ok', 'a' => 'xyz']);
        self::assertSame('too_large', PreviewArchive::extract($archive, $this->target(), 2, 4, self::allowAll()));
    }

    /** @return iterable<string, array{array<string, ?string>}> */
    public static function missingIndex(): iterable
    {
        yield 'other page' => [['other.html' => 'x']];
        yield 'folder' => [['index.html/' => null]];
        yield 'upper case' => [['INDEX.HTML' => 'x']];
        yield 'nested' => [['site/index.html' => 'x']];
    }

    /**
     * @dataProvider missingIndex
     * @param array<string, ?string> $files
     */
    #[DataProvider('missingIndex')]
    public function testMissingIndex(array $files): void
    {
        $directory = $this->target();
        self::assertSame('missing_index', $this->extract($this->archive($files), $directory));
        self::assertSame([], $this->tree($directory));
    }

    /** @return iterable<string, array{array<string, ?string>}> */
    public static function invalidStructures(): iterable
    {
        yield 'case alias' => [['INDEX.HTML' => 'x', 'index.html' => 'y']];
        yield 'parent alias' => [['index.html' => 'y', 'Assets/a' => 'x', 'assets/b' => 'x']];
        yield 'parent alias of a listed folder' => [['index.html' => 'y', 'assets/' => null, 'Assets/b' => 'x']];
        yield 'folder alias of a parent' => [['index.html' => 'y', 'assets/a' => 'x', 'Assets/' => null]];
        yield 'file then folder' => [['index.html' => 'y', 'assets' => 'x', 'assets/video.mp4' => 'v']];
        yield 'folder then file' => [['index.html' => 'y', 'assets/video.mp4' => 'v', 'assets' => 'x']];
        yield 'listed folder then file' => [['index.html' => 'y', 'assets/' => null, 'assets' => 'x']];
        yield 'file then listed folder' => [['index.html' => 'y', 'assets' => 'x', 'assets/' => null]];
        yield 'file under a file' => [['index.html' => 'y', 'index.html/x' => 'x']];
        yield 'deep clash' => [['index.html' => 'y', 'a/b/c' => 'x', 'a/b' => 'x']];
        yield 'parent traversal' => [['index.html' => 'y', '../outside' => 'x']];
        yield 'absolute' => [['index.html' => 'y', '/outside' => 'x']];
        yield 'windows name' => [['index.html' => 'y', 'a?b' => 'x']];
        yield 'reserved implicit folder' => [['index.html' => 'y', 'nul/x' => 'x']];
    }

    /**
     * @dataProvider invalidStructures
     * @param array<string, ?string> $files
     */
    #[DataProvider('invalidStructures')]
    public function testInvalidStructures(array $files): void
    {
        $directory = $this->target();
        self::assertSame('invalid_entry', $this->extract($this->archive($files), $directory));
        self::assertSame([], $this->tree($directory));
        self::assertFileDoesNotExist($this->workspace() . '/outside');
    }

    public function testAFolderMayBeListedBeforeOrAfterItsFiles(): void
    {
        $files = ['index.html' => 'y', 'a/' => null, 'a/b/' => null, 'a/b/c' => 'x', 'd/e' => 'z', 'd/' => null];
        $directory = $this->target();
        self::assertNull($this->extract($this->archive($files), $directory));
        self::assertSame(
            ['a' => true, 'a/b' => true, 'a/b/c' => 'x', 'd' => true, 'd/e' => 'z', 'index.html' => 'y'],
            $this->tree($directory)
        );
    }

    /** @return iterable<string, array{array<string, ?string>, string, string}> */
    public static function duplicates(): iterable
    {
        yield 'file' => [['index.html' => 'y', 'dup-a' => 'a', 'dup-b' => 'b'], 'dup-b', 'dup-a'];
        yield 'folder' => [['index.html' => 'y', 'dir-a/' => null, 'dir-b/' => null], 'dir-b/', 'dir-a/'];
        yield 'folder after child' => [
            ['index.html' => 'y', 'a/note' => 'x', 'a/' => null, 'b/' => null], 'b/', 'a/',
        ];
        yield 'index' => [['index.html' => 'y', 'indey.html' => 'z'], 'indey.html', 'index.html'];
    }

    /**
     * Names libzip refuses to write twice, patched in the bytes of the archive.
     *
     * @dataProvider duplicates
     * @param array<string, ?string> $files
     */
    #[DataProvider('duplicates')]
    public function testDuplicateNames(array $files, string $from, string $to): void
    {
        $archive = $this->archive($files);
        $this->patch($archive, $from, $to);
        self::assertSame('invalid_entry', PreviewArchive::extract($archive, $this->target(), 9, 99, self::allowAll()));
    }

    public function testTheHostPolicySeesEveryPathOnce(): void
    {
        $seen = [];
        $policy = static function (string $path) use (&$seen): bool {
            $seen[] = $path;
            return true;
        };
        $files = ['index.html' => 'y', 'a/b/c' => 'x', 'a/b/d' => 'x', 'a/' => null, 'e/' => null, 'e/f' => 'x'];
        self::assertNull(PreviewArchive::extract($this->archive($files), $this->target(), 9, 99, $policy));
        self::assertSame(['index.html', 'a', 'a/b', 'a/b/c', 'a/b/d', 'e', 'e/f'], $seen);
    }

    /** @return iterable<string, array{array<string, ?string>}> */
    public static function reserved(): iterable
    {
        yield 'file' => [['index.html' => 'y', '.metadata' => 'x']];
        yield 'listed folder' => [['index.html' => 'y', '.metadata/' => null]];
        yield 'implicit folder' => [['index.html' => 'y', '.metadata/file.txt' => 'x']];
        yield 'deep implicit folder' => [['index.html' => 'y', 'a/.metadata/b/file.txt' => 'x']];
    }

    /**
     * @dataProvider reserved
     * @param array<string, ?string> $files
     */
    #[DataProvider('reserved')]
    public function testTheHostPolicyCoversImplicitFolders(array $files): void
    {
        $policy = static fn(string $path): bool => basename($path) !== '.metadata';
        $directory = $this->target();
        self::assertSame('invalid_entry', PreviewArchive::extract($this->archive($files), $directory, 9, 99, $policy));
        self::assertSame([], $this->tree($directory));
    }

    public function testThePolicyMayThrow(): void
    {
        $archive = $this->archive(['index.html' => 'y']);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('policy');
        PreviewArchive::extract($archive, $this->target(), 9, 99, static function (): bool {
            throw new RuntimeException('policy');
        });
    }

    /** @return iterable<string, array{int, int}> */
    public static function fileTypes(): iterable
    {
        yield 'symlink' => [ZipArchive::OPSYS_UNIX, 0120777];
        yield 'fifo' => [ZipArchive::OPSYS_UNIX, 0010644];
        yield 'device' => [ZipArchive::OPSYS_UNIX, 0020644];
        yield 'folder type on a file' => [ZipArchive::OPSYS_UNIX, 0040755];
    }

    /** @dataProvider fileTypes */
    #[DataProvider('fileTypes')]
    public function testRejectsSpecialFiles(int $system, int $mode): void
    {
        $archive = $this->archive(['index.html' => 'y', 'link' => 'index.html'], [
            'link' => static fn(ZipArchive $zip) => $zip->setExternalAttributesName('link', $system, $mode << 16),
        ]);
        self::assertSame('invalid_entry', PreviewArchive::extract($archive, $this->target(), 9, 99, self::allowAll()));
    }

    public function testRejectsAFileTypeOnAFolder(): void
    {
        $archive = $this->archive(['index.html' => 'y', 'd/' => null], [
            'd/' => static fn(ZipArchive $zip) => $zip->setExternalAttributesName(
                'd/',
                ZipArchive::OPSYS_UNIX,
                0100644 << 16
            ),
        ]);
        self::assertSame('invalid_entry', PreviewArchive::extract($archive, $this->target(), 9, 99, self::allowAll()));
    }

    /** @return iterable<string, array{string, int, int}> */
    public static function plainAttributes(): iterable
    {
        yield 'regular unix file' => ['f', ZipArchive::OPSYS_UNIX, 0100644 << 16];
        yield 'unix file without a type' => ['f', ZipArchive::OPSYS_UNIX, 0644 << 16];
        yield 'unix folder' => ['d/', ZipArchive::OPSYS_UNIX, 0040755 << 16];
        yield 'dos attributes' => ['f', ZipArchive::OPSYS_DOS, 0120777 << 16];
    }

    /** @dataProvider plainAttributes */
    #[DataProvider('plainAttributes')]
    public function testAcceptsPlainAttributes(string $name, int $system, int $attributes): void
    {
        $archive = $this->archive(['index.html' => 'y', $name => $name === 'f' ? 'x' : null], [
            $name => static fn(ZipArchive $zip) => $zip->setExternalAttributesName($name, $system, $attributes),
        ]);
        self::assertNull(PreviewArchive::extract($archive, $this->target(), 9, 99, self::allowAll()));
    }

    public function testRejectsEncryptedEntries(): void
    {
        $archive = $this->archive(['index.html' => 'y', 'secret' => 'x'], [
            'secret' => static function (ZipArchive $zip): void {
                $zip->setPassword('password');
                $zip->setEncryptionName('secret', ZipArchive::EM_AES_256);
            },
        ]);
        self::assertSame('invalid_entry', PreviewArchive::extract($archive, $this->target(), 9, 99, self::allowAll()));
    }

    public function testRejectsOtherCompressionMethods(): void
    {
        $method = null;
        foreach (['CM_BZIP2', 'CM_XZ', 'CM_ZSTD'] as $name) {
            // Older builds of the extension lack some of these constants.
            $candidate = defined("ZipArchive::$name") ? constant("ZipArchive::$name") : null;
            if (is_int($candidate) && ZipArchive::isCompressionMethodSupported($candidate)) {
                $method = $candidate;
                break;
            }
        }
        if ($method === null) {
            self::markTestSkipped('libzip has no compression method besides store and deflate.');
        }
        $archive = $this->archive(['index.html' => 'y', 'packed' => str_repeat('x', 100)], [
            'packed' => static fn(ZipArchive $zip) => $zip->setCompressionName('packed', $method),
        ]);
        self::assertSame('invalid_entry', PreviewArchive::extract($archive, $this->target(), 9, 999, self::allowAll()));
    }

    public function testRejectsAFolderWithData(): void
    {
        $archive = $this->archive(['index.html' => 'y', 'abc_' => 'data']);
        $this->patch($archive, 'abc_', 'abc/');
        self::assertSame('invalid_entry', PreviewArchive::extract($archive, $this->target(), 9, 99, self::allowAll()));
    }

    public function testRejectsPathsTooLongForTheHost(): void
    {
        $directory = $this->target();
        // The longest target PHP can open is PHP_MAXPATHLEN - 2 bytes: the directory, a slash and the name.
        $room = PHP_MAXPATHLEN - 2 - strlen($directory);
        // Segments of 200 bytes, so the name is exactly $length bytes long and never ends with a slash.
        $name = static fn(int $length): string
            => substr(str_repeat(str_repeat('a', 199) . '/', 40), 0, $length - 1) . 'b';

        $fits = $name($room - 1);
        $entries = 2 + substr_count($fits, '/'); // index.html, the test file and its parents.
        self::assertSame(PHP_MAXPATHLEN - 2, strlen("$directory/$fits"));
        // Windows file systems allow shorter paths than PHP; there the write fails as storage.
        if (PHP_OS_FAMILY !== 'Windows') {
            self::assertNull(PreviewArchive::extract(
                $this->archive(['index.html' => 'y', $fits => 'x']),
                $directory,
                $entries,
                99,
                self::allowAll()
            ));
            self::assertSame('x', file_get_contents("$directory/$fits"));
        }
        self::assertSame('invalid_entry', PreviewArchive::extract(
            $this->archive(['index.html' => 'y', $name($room) => 'x']),
            $this->target('second'), // as long as 'target'
            $entries,
            99,
            self::allowAll()
        ));
    }

    public function testNotAnArchive(): void
    {
        $archive = $this->workspace() . '/archive.zip';
        file_put_contents($archive, 'not a zip');
        self::assertSame('invalid_zip', PreviewArchive::extract($archive, $this->target(), 9, 99, self::allowAll()));
        self::assertSame('invalid_zip', $this->extract("$archive.none", $this->target('b')));
    }

    public function testCorruptedPayload(): void
    {
        $archive = $this->archive(['index.html' => 'unique payload'], [
            'index.html' => static fn(ZipArchive $zip) => $zip->setCompressionName('index.html', ZipArchive::CM_STORE),
        ]);
        $this->patch($archive, 'unique payload', 'broken payload');
        self::assertSame('storage', PreviewArchive::extract($archive, $this->target(), 9, 99, self::allowAll()));
    }

    /** @return iterable<string, array{int}> */
    public static function wrongSizes(): iterable
    {
        yield 'declared longer' => [7];
        yield 'declared shorter' => [5];
    }

    /**
     * Both headers claim a size the stored data does not have; libzip reports it on read.
     *
     * @dataProvider wrongSizes
     */
    #[DataProvider('wrongSizes')]
    public function testSizeMismatchFailsQuietly(int $declared): void
    {
        $archive = $this->archive(['index.html' => 'abcdef'], [
            'index.html' => static fn(ZipArchive $zip) => $zip->setCompressionName('index.html', ZipArchive::CM_STORE),
        ]);
        $bytes = (string) file_get_contents($archive);
        foreach ([(int) strpos($bytes, "PK\x01\x02") + 24, (int) strpos($bytes, "PK\x03\x04") + 22] as $offset) {
            $bytes = substr_replace($bytes, pack('V', $declared), $offset, 4);
        }
        file_put_contents($archive, $bytes);

        // A host that turns reported warnings into exceptions, honouring the @ operator.
        set_error_handler(static function (int $level, string $message): bool {
            if ((error_reporting() & $level) === 0) {
                return false;
            }
            throw new \ErrorException($message, 0, $level);
        });
        $reporting = error_reporting(E_ALL);
        try {
            self::assertSame('storage', $this->extract($archive, $this->target()));
        } finally {
            error_reporting($reporting);
            restore_error_handler();
        }
    }

    /** @return iterable<string, array{string}> */
    public static function unusableTargets(): iterable
    {
        yield 'not empty' => ['not empty'];
        yield 'missing' => ['missing'];
        yield 'a file' => ['file'];
        yield 'a link to an empty folder' => ['link'];
    }

    /** @dataProvider unusableTargets */
    #[DataProvider('unusableTargets')]
    public function testUnusableTargets(string $kind): void
    {
        $archive = $this->archive(['index.html' => 'y']);
        $target = $this->workspace() . '/target';
        if ($kind === 'not empty') {
            mkdir($target);
            touch("$target/x");
        } elseif ($kind === 'file') {
            touch($target);
        } elseif ($kind === 'link') {
            mkdir($this->workspace() . '/real');
            if (!@symlink($this->workspace() . '/real', $target)) {
                self::markTestSkipped('This system cannot create symbolic links.');
            }
        }
        self::assertSame('storage', PreviewArchive::extract($archive, $target, 9, 99, self::allowAll()));
        self::assertFileDoesNotExist($this->workspace() . '/real/index.html');
    }

    public function testStorageFailureDoesNotOverwriteAnOccupiedPath(): void
    {
        $archive = $this->archive(['index.html' => 'ok', 'assets/' => null]);
        foreach (['index.html', 'assets'] as $name) {
            $directory = $this->target('target-' . $name);
            $occupied = $directory . '/' . $name;
            // Simulate a path becoming unavailable after the empty-directory check.
            $policy = static function (string $path) use ($name, $occupied): bool {
                if ($path === $name) {
                    file_put_contents($occupied, 'original');
                }
                return true;
            };
            self::assertSame('storage', PreviewArchive::extract($archive, $directory, 4, 99, $policy));
            self::assertSame('original', file_get_contents($occupied));
        }
    }

    private function extract(string $archive, string $directory, int $entries = 9): ?string
    {
        return PreviewArchive::extract($archive, $directory, $entries, 99, self::allowAll());
    }

    /** @return callable(string):bool */
    private static function allowAll(): callable
    {
        return static fn(string $path): bool => true;
    }

    private function target(string $name = 'target'): string
    {
        $directory = $this->workspace() . '/' . $name;
        mkdir($directory, 0700);
        return $directory;
    }

    /**
     * @param array<string, ?string> $files null marks a folder
     * @param array<string, callable(ZipArchive):mixed> $tweaks
     */
    private function archive(array $files, array $tweaks = []): string
    {
        $path = $this->workspace() . '/archive-' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new ZipArchive();
        self::assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL));
        foreach ($files as $name => $data) {
            self::assertTrue($data === null ? $zip->addEmptyDir(rtrim($name, '/')) : $zip->addFromString($name, $data));
            if (isset($tweaks[$name])) {
                self::assertNotFalse($tweaks[$name]($zip));
            }
        }
        self::assertTrue($zip->close());
        return $path;
    }

    private function patch(string $file, string $from, string $to): void
    {
        $bytes = (string) file_get_contents($file);
        self::assertGreaterThan(0, substr_count($bytes, $from));
        file_put_contents($file, str_replace($from, $to, $bytes));
    }

    /** @return array<string, string|true> relative path => contents, or true for a folder */
    private function tree(string $directory): array
    {
        if (!is_dir($directory)) {
            return [];
        }
        $tree = [];
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($items as $item) {
            /** @var \SplFileInfo $item */
            $relative = str_replace('\\', '/', substr($item->getPathname(), strlen($directory) + 1));
            $tree[$relative] = $item->isDir() ? true : (string) file_get_contents($item->getPathname());
        }
        ksort($tree, SORT_STRING);
        return $tree;
    }
}
