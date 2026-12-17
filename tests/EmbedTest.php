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
        foreach (['ExeLearningWP' => 'wp', 'ExeLearningOmeka' => 'omeka'] as $prefix => $folder) {
            [$status, $output] = $this->php([dirname(__DIR__) . '/tools/embed.php', $prefix, "$root/$folder"]);
            self::assertSame([0, ''], [$status, $output]);
            self::assertSame(
                ['AssetResponse.php', 'LICENSE'],
                array_values(array_diff((array) scandir("$root/$folder"), ['.', '..']))
            );
            self::assertFileEquals(dirname(__DIR__) . '/LICENSE', "$root/$folder/LICENSE");
        }

        $script = "$root/check.php";
        file_put_contents($script, <<<'PHP'
        <?php
        declare(strict_types=1);
        $root = __DIR__;
        file_put_contents("$root/video", "abcde");
        $results = [];
        foreach (['ExeLearningWP' => 'wp', 'ExeLearningOmeka' => 'omeka'] as $prefix => $folder) {
            require "$root/$folder/AssetResponse.php";
            $asset = "$prefix\\ContentDelivery\\AssetResponse";
            $plan = $asset::plan(5, 'tag', 'bytes=1-3', '"a,*,b"');
            ob_start();
            $sent = $asset::stream("$root/video", $plan);
            $results[$prefix] = [
                $plan['status'],
                $plan['headers']['Content-Range'],
                $sent && ob_get_clean() === 'bcd',
            ];
        }
        echo json_encode([$results, class_exists('Exelearning\\ContentDelivery\\AssetResponse', false)]);
        PHP);

        [$status, $output] = $this->php([$script]);
        $expected = [206, 'bytes 1-3/5', true];
        self::assertSame(0, $status, $output);
        self::assertSame(
            [['ExeLearningWP' => $expected, 'ExeLearningOmeka' => $expected], false],
            json_decode($output, true)
        );
    }

    public function testCheckIsReadOnlyAndRejectsStaleCopies(): void
    {
        $path = $this->workspace() . '/vendor';
        $build = [dirname(__DIR__) . '/tools/embed.php', 'ExeLearningWP', $path];
        $check = [...$build, '--check'];
        self::assertSame(1, $this->php($check)[0]);
        self::assertDirectoryDoesNotExist($path);
        self::assertSame(0, $this->php($build)[0]);
        self::assertSame([0, ''], $this->php($check));
        foreach (['AssetResponse.php', 'LICENSE', 'PreviewArchive.php'] as $file) {
            file_put_contents("$path/$file", 'obsolete');
            [$status, $message] = $this->php($check);
            self::assertSame(1, $status);
            self::assertStringContainsString($file, $message);
            self::assertSame('obsolete', file_get_contents("$path/$file"));
            unlink("$path/$file");
            self::assertSame(0, $this->php($build)[0]);
        }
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
