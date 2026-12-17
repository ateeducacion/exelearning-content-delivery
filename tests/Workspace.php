<?php

declare(strict_types=1);

namespace Exelearning\ContentDelivery\Tests;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/** A private temporary directory per test, removed afterwards. */
trait Workspace
{
    private ?string $workspace = null;

    private function workspace(): string
    {
        if ($this->workspace === null) {
            // Measure actual path lengths even when the temporary root is a symlink on macOS.
            $root = realpath(sys_get_temp_dir()) ?: sys_get_temp_dir();
            $this->workspace = $root . '/content-delivery-' . bin2hex(random_bytes(8));
            mkdir($this->workspace, 0700);
        }
        return $this->workspace;
    }

    protected function tearDown(): void
    {
        if ($this->workspace === null) {
            return;
        }
        $items = new RecursiveDirectoryIterator($this->workspace, FilesystemIterator::SKIP_DOTS);
        foreach (new RecursiveIteratorIterator($items, RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            /** @var \SplFileInfo $item */
            $path = $item->getPathname();
            if ($item->isLink()) {
                // Windows removes a link to a folder with rmdir() only.
                @unlink($path) || rmdir($path);
            } else {
                $item->isDir() ? rmdir($path) : unlink($path);
            }
        }
        rmdir($this->workspace);
        $this->workspace = null;
    }
}
