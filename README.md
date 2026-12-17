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

The build copies the license and both PHP files, and stops if any other reference to the
library namespace remains. Require the needed files from the plugin and use the plugin prefix
in place of `Exelearning` below. This lets two plugins load
different versions in the same process. Regenerate the copies when upgrading.
Record the source commit with `git rev-parse HEAD` and review the diff before packaging.

For local Composer development, add this checkout as a [path repository](https://getcomposer.org/doc/05-repositories.md#path)
for `exelearning/content-delivery`. The library also works with a Composer
[VCS repository](https://getcomposer.org/doc/05-repositories.md#vcs) pointing to
`https://github.com/ateeducacion/exelearning-content-delivery.git`.

## Extract a preview

```php
use Exelearning\ContentDelivery\PreviewArchive;

$error = PreviewArchive::extract($uploadedZip, $stagingDirectory, $maxEntries, $maxBytes, $allowPath);
```

Create a new, empty, private directory outside the web root for each upload. Keep exclusive
control of it throughout the operation. The entry limit counts each file and directory once,
including parent directories omitted from the ZIP. The byte limit covers the sum of uncompressed
file sizes. The extractor checks actual bytes and CRC during streaming. CRC detects corruption
and does not authenticate a package.

### Security contract

Before it writes anything, the extractor checks every entry and refuses the archive with
`invalid_entry` when it finds

- a path that is not portable to Linux, macOS and Windows: absolute, empty, `.` or `..`
  segments, control characters, any of `\ : < > " | ? *`, a trailing dot or space, or a
  [reserved device name](https://learn.microsoft.com/en-us/windows/win32/fileio/naming-a-file)
  such as `NUL`, `COM1` or `LPT²`;
- two paths that differ only in ASCII case, including parent folders (`Assets/a` and `assets/b`);
- a file and a folder with the same path, in either order;
- a Unix symlink, device or other special file, an encrypted entry, or a compression method
  other than store and deflate;
- a path the host's callable rejects.

The callable receives each relative path once, without a trailing slash, for every file and
folder the extraction creates. That includes folders that only appear as parents, such as
`.metadata` for an entry `.metadata/file.txt`. Return true to allow the path; reject reserved
names and forbidden extensions there. An exception from the callable stops the extraction and
propagates. The extractor requires a literal `index.html` at the root and never unwraps nested
archives. A read error never raises a PHP warning: it returns `storage`.

For a read from an existing snapshot on a filesystem that supports literal question marks,
`PreviewArchive::safePath($path, allowQuestionMark: true)` preserves that character. Resolve the
original filename inside the authorised directory. New ZIPs always use portable names.

Only publish the directory atomically on a null result. On any failure or exception discard the
entire staging directory and retain the previous revision. Error codes are `invalid_zip`,
`invalid_entry`, `missing_index`, `too_many_entries`, `too_large` and `storage`.
Apply upload, disk, process and time limits before calling the extractor.

## Serve a local asset

```php
use Exelearning\ContentDelivery\AssetResponse;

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

Moodle and WordPress can also call `AssetResponse::range($range, $size)` and
`AssetResponse::matches($ifNoneMatch, $revisionToken)` independently.

Use null for absent request headers. With `If-None-Match`, a comma inside a quoted tag does
not split the list, `*` matches only on its own and a malformed list never matches. Supply an
unquoted, strong token that changes when the representation changes, such as a SHA-256
digest. The response supports one byte range,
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
composer install
composer check      # lint, PSR-12, PHPStan at the maximum level and PHPUnit
composer coverage   # needs Xdebug: 100% of lines and at least 90% of branches
composer mutation   # needs Xdebug: Infection, every mutant killed or justified
```

The library runs on PHP 8.0 to 8.5, and CI runs lint and the tests on each of them on Linux,
and on 8.0 and 8.5 on Windows. PHPStan, PHPCS, coverage and Infection run on the newest PHP.
`composer cs-fix` applies PSR-12 fixes. Infection reports the exclusions in
`infection.json5` as ignored. Each exclusion targets a specific statement and mutator. Any
other survivor fails CI.

The tests also extract every package of [elpx-test-corpus](https://github.com/ateeducacion/elpx-test-corpus)
and compare the files byte for byte. Clone it next to this checkout or set `ELPX_TEST_CORPUS`
to its path; CI pins the commit. Without it those tests are skipped.

Developed by the Área de Tecnología Educativa (ATE) of the Gobierno de Canarias for eXeLearning.

GPL-3.0-or-later. See [LICENSE](LICENSE).
