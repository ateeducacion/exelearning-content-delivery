# Changelog

## 0.1.0 - Unreleased

First release as `exelearning/content-delivery`, namespace `Exelearning\ContentDelivery`.
The pilot was published as `ateeducacion/exelearning-content-delivery`, namespace `AteEducacion\ContentDelivery`.

### Changed

- `AssetResponse::matches()` and `AssetResponse::range()` are private; use `AssetResponse::plan()`.
- The `allowPath` callable is also called for folders that only appear as parents of an entry.
- Paths with `< > " | ? *` are refused, so that every accepted package extracts on Windows too.
- Encrypted entries and compression methods other than store and deflate are refused as `invalid_entry`.
- `tools/embed.php` refuses to build a copy that still names the library namespace.

### Fixed

- `If-None-Match: "a,*,b"` returned 304: commas and `*` inside a quoted tag no longer split it.
- A file and a folder with the same path were only detected while writing, as `storage`.
- Parent folders that differ only in case were accepted.
- Case folding of paths depended on the locale before PHP 8.2.
- An archive whose declared sizes did not match its data raised a PHP warning while reading.
- A path of `PHP_MAXPATHLEN - 1` bytes passed validation but could not be written.
- `tools/embed.php` failed on checkouts with CRLF line endings.
