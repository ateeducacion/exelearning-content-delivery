<?php

declare(strict_types=1);

namespace Exelearning\ContentDelivery\Tests;

use PHPUnit\Framework\TestCase;

/** The copies a plugin ships must work side by side, without the Composer autoloader. */
final class EmbedTest extends TestCase
{
    use Workspace;

    public function testTwoPluginCopiesWorkInOneProcess(): void
    {
        $root = $this->workspace();
        foreach (['ExeLearningWP' => 'wp', 'ExeLearningMoodle' => 'moodle'] as $prefix => $folder) {
            [$status, $output] = $this->php([dirname(__DIR__) . '/tools/embed.php', $prefix, "$root/$folder"]);
            self::assertSame([0, ''], [$status, $output]);
            self::assertSame(
                ['AssetResponse.php', 'LICENSE', 'PreviewArchive.php'],
                array_values(array_diff((array) scandir("$root/$folder"), ['.', '..']))
            );
            self::assertFileEquals(dirname(__DIR__) . '/LICENSE', "$root/$folder/LICENSE");
        }

        $script = "$root/check.php";
        file_put_contents($script, <<<'PHP'
        <?php
        declare(strict_types=1);
        $root = __DIR__;
        $zip = new ZipArchive();
        $zip->open("$root/preview.zip", ZipArchive::CREATE);
        $zip->addFromString('index.html', 'hello');
        $zip->addFromString('a/b.txt', 'data');
        $zip->close();
        $results = [];
        foreach (['ExeLearningWP' => 'wp', 'ExeLearningMoodle' => 'moodle'] as $prefix => $folder) {
            require "$root/$folder/AssetResponse.php";
            require "$root/$folder/PreviewArchive.php";
            $asset = "$prefix\\ContentDelivery\\AssetResponse";
            $archive = "$prefix\\ContentDelivery\\PreviewArchive";
            mkdir("$root/$folder-out", 0700);
            $plan = $asset::plan(5, 'tag', 'bytes=1-3', '"a,*,b"');
            ob_start();
            $sent = $asset::stream("$root/preview.zip", ['offset' => 0, 'length' => 2]);
            $results[$prefix] = [
                $archive::extract("$root/preview.zip", "$root/$folder-out", 9, 99, static fn($p) => $p !== 'x'),
                file_get_contents("$root/$folder-out/a/b.txt"),
                $plan['status'],
                $plan['headers']['Content-Range'],
                $sent && ob_get_clean() === 'PK',
            ];
        }
        echo json_encode([$results, class_exists('Exelearning\\ContentDelivery\\PreviewArchive', false)]);
        PHP);

        [$status, $output] = $this->php([$script]);
        $expected = [null, 'data', 206, 'bytes 1-3/5', true];
        self::assertSame(0, $status, $output);
        self::assertSame(
            [['ExeLearningWP' => $expected, 'ExeLearningMoodle' => $expected], false],
            json_decode($output, true)
        );
    }

    public function testRefusesBadPrefixes(): void
    {
        foreach (['', '1x', 'a-b', 'Exelearning', 'eXeLearning', 'EXELEARNING'] as $prefix) {
            [$status] = $this->php([dirname(__DIR__) . '/tools/embed.php', $prefix, $this->workspace() . '/out']);
            self::assertSame(2, $status, $prefix);
        }
        self::assertDirectoryDoesNotExist($this->workspace() . '/out');
    }

    /**
     * @param list<string> $arguments
     * @return array{int, string}
     */
    private function php(array $arguments): array
    {
        $command = array_merge([PHP_BINARY], $arguments);
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return [proc_close($process), $output];
    }
}
