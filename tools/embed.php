<?php

declare(strict_types=1);

// Distributions ship only the two runtime classes and their license, isolated from other plugins.
/** @var list<string> $arguments */
$arguments = $_SERVER['argv'] ?? [];
if (PHP_SAPI !== 'cli' || count($arguments) !== 3 || !preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $arguments[1])) {
    fwrite(STDERR, "Usage: php tools/embed.php PluginPrefix output-directory\n");
    exit(2);
}
[, $prefix, $directory] = $arguments;
if (strcasecmp($prefix, 'Exelearning') === 0) {
    fwrite(STDERR, "Use a plugin prefix, not the library namespace.\n");
    exit(2);
}
if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
    throw new RuntimeException("Cannot create $directory");
}
foreach (['src/AssetResponse.php', 'src/PreviewArchive.php', 'LICENSE'] as $file) {
    $source = file_get_contents(dirname(__DIR__) . '/' . $file);
    if ($source === false) {
        throw new RuntimeException("Cannot read $file");
    }
    if ($file !== 'LICENSE') {
        // A Windows checkout may have CRLF line endings.
        $source = preg_replace(
            '/^namespace Exelearning\\\\ContentDelivery;(?=\r?$)/m',
            "namespace $prefix\\ContentDelivery;",
            $source,
            -1,
            $replacements
        );
        // Any other mention of the library namespace would load or name the shared copy.
        if ($source === null || $replacements !== 1 || preg_match('/\bExelearning\\\\/i', $source) !== 0) {
            throw new RuntimeException("Unexpected namespace in $file");
        }
    }
    if (file_put_contents($directory . '/' . basename($file), $source) !== strlen($source)) {
        throw new RuntimeException("Cannot bundle $file");
    }
}
