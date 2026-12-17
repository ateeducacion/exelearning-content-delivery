<?php
declare(strict_types=1);

// Distributions ship only the two runtime classes and their license, isolated from other plugins.
if (PHP_SAPI !== 'cli' || $argc !== 3 || !preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $argv[1])) {
    fwrite(STDERR, "Usage: php tools/embed.php PluginPrefix output-directory\n");
    exit(2);
}
[, $prefix, $directory] = $argv;
if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
    throw new RuntimeException("Cannot create $directory");
}
foreach (['src/AssetResponse.php', 'src/PreviewArchive.php', 'LICENSE'] as $file) {
    $source = file_get_contents(dirname(__DIR__) . '/' . $file);
    if ($source === false) {
        throw new RuntimeException("Cannot read $file");
    }
    if ($file !== 'LICENSE') {
        $source = str_replace('namespace AteEducacion\\', "namespace $prefix\\", $source, $replacements);
        if ($replacements !== 1) {
            throw new RuntimeException("Unexpected namespace in $file");
        }
    }
    if (file_put_contents($directory . '/' . basename($file), $source) !== strlen($source)) {
        throw new RuntimeException("Cannot bundle $file");
    }
}
