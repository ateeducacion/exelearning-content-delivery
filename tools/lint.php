<?php

declare(strict_types=1);

// Check the syntax of every PHP file with the running PHP version.
$root = dirname(__DIR__);
foreach (['src', 'tests', 'tools'] as $folder) {
    foreach (glob("$root/$folder/*.php") ?: [] as $file) {
        passthru(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file), $status);
        if ($status !== 0) {
            exit(1);
        }
    }
}
