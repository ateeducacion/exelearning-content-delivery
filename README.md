# eXeLearning content delivery

`exelearning/content-delivery` helps a PHP 8.0+ host serve an authorised, immutable
local file. It plans conditional HTTP responses and streams just the requested bytes.
The installed plugin needs no Composer autoloader or additional PHP extension for this library.

## Include it in a plugin

Check out the revision pinned by the plugin. Embed the class and license once at build time.
Use a prefix unique to each plugin so different versions can coexist in one PHP process.

```sh
php tools/embed.php ExeLearningWP "$WORDPRESS_PLUGIN/includes/vendor/content-delivery"
php tools/embed.php ExeLearningOmeka "$OMEKA_MODULE/lib/content-delivery"
```

Record `git rev-parse HEAD` alongside the plugin's update instructions. Review the diff
before packaging. Append `--check` to the same command to compare both files byte for byte
without writing. The tool fails for an obsolete `PreviewArchive.php`. Remove that file and
its include when retiring a draft host's temporary preview endpoints. Keep any host-specific
upload validation and filesystem checks. The browser now builds authoring previews locally.
Moodle uses its native File API for published content.

Require `AssetResponse.php` in the plugin and substitute the plugin prefix for `Exelearning`
in the example. For Composer development, add this checkout as a
[path repository](https://getcomposer.org/doc/05-repositories.md#path).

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
    error_log('Asset transfer failed');
}
```

Hosts can also call `AssetResponse::range($range, $size)` and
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

The tests reconstruct each package of [elpx-test-corpus](https://github.com/ateeducacion/elpx-test-corpus)
in 64 KiB ranges and compare the resulting SHA-256 digest. Clone it next to this checkout or set `ELPX_TEST_CORPUS`
to its path. CI pins the commit. Without it those tests are skipped.

Developed by the Área de Tecnología Educativa (ATE) of the Gobierno de Canarias for eXeLearning.

GPL-3.0-or-later. See [LICENSE](LICENSE).
