# eXeLearning content delivery

A small PHP 8.0+ library for hosts that serve untrusted eXeLearning previews.
It requires `ext-zip`. The two classes have no dependencies on a learning platform.
The library extracts snapshots of a web preview and serves byte ranges for authorised assets.
The host owns the sandbox, file access policy and HTTP endpoint. Neither class runs the content.

## Include it in a plugin

Clone this repository and check out the commit recorded by the consuming plugin.
Use the build helper once per release to embed a namespaced copy in the plugin ZIP.
The installed site only needs PHP and the ZIP extension.

```sh
php tools/embed.php ExeLearningWP "$WORDPRESS_PLUGIN/includes/vendor/content-delivery"
php tools/embed.php ExeLearningMoodle "$MOODLE_PLUGIN/lib/content-delivery"
```

The build copies the license and both PHP files. Require the needed files from the plugin
and use the plugin prefix in place of `AteEducacion` below. This lets two plugins load
different versions in the same process. Regenerate the copies when upgrading.
Record the source commit with `git rev-parse HEAD` and review the diff before packaging.

For local Composer development, add this checkout as a [path repository](https://getcomposer.org/doc/05-repositories.md#path)
for `ateeducacion/exelearning-content-delivery`. The library also works with a Composer
[VCS repository](https://getcomposer.org/doc/05-repositories.md#vcs) pointing to
`https://github.com/ateeducacion/exelearning-content-delivery.git`.

## Extract a preview

```php
use AteEducacion\ContentDelivery\PreviewArchive;

$error = PreviewArchive::extract($uploadedZip, $stagingDirectory, $maxEntries, $maxBytes, $allowPath);
```

Create a new, empty, private directory outside the web root for each upload. Keep exclusive
control of it throughout the operation. Supply a callable that returns true for allowed relative
paths and rejects the host's reserved names and forbidden extensions. The limit on entries
includes directories. The byte limit covers the sum of uncompressed file sizes. The extractor
checks actual bytes and CRC during streaming. It requires a literal `index.html` at the root,
rejects unsafe paths, Unix symlinks and duplicate names including ASCII case variants,
and never unwraps nested archives. CRC detects corruption and does not authenticate a package.

Only publish the directory atomically on a null result. On any failure or exception discard the
entire staging directory and retain the previous revision. Error codes are `invalid_zip`,
`invalid_entry`, `missing_index`, `too_many_entries`, `too_large` and `storage`.
Apply upload, disk, process and time limits before calling the extractor.

## Serve a local asset

```php
use AteEducacion\ContentDelivery\AssetResponse;

// The host has already authorised GET or HEAD and resolved an immutable local file.
$plan = AssetResponse::plan($size, $revisionToken, $range, $ifNoneMatch, $ifRange, $method === 'HEAD');
http_response_code($plan['status']);
foreach ($plan['headers'] as $name => $value) {
    header("$name: $value");
}
if (!AssetResponse::stream($file, $plan)) {
    error_log('Preview asset transfer failed');
}
```

Use null for absent request headers. Supply an unquoted, strong token that changes when
the representation changes, such as a SHA-256 digest. The response supports one byte range,
including suffixes. An unsatisfiable range yields 416. Invalid or multipart ranges fall back
to the full representation. Only an exact strong [If-Range](https://www.rfc-editor.org/rfc/rfc9110.html#section-13.1.5)
tag permits a partial response when that header is present. HEAD, 304 and 416 send no body.
For another storage backend use the returned offset and length in its native read API.

The host owns path decoding and containment, authorisation, revocation, MIME types,
compression and buffering, cache policy, CORS, CSP sandboxing of active responses
including direct navigation, and the sandboxed iframe. Never pass a request path to
`stream`. Keep metadata, credentials, grades and attempts outside the content directory.

## Check the library

```sh
composer validate --strict
composer test
```

The tests also run with `php -d memory_limit=32M tests/run.php`. They include a range at
the end of a sparse 200 MiB file and failure cases for private staging directories.

GPL-3.0-or-later. See [LICENSE](LICENSE).
