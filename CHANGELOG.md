# Changelog

## 0.1.0 - Unreleased

First release as `exelearning/content-delivery`, namespace `Exelearning\ContentDelivery`.
The pilot used `ateeducacion/exelearning-content-delivery` and `AteEducacion\ContentDelivery`.

### Changed

- Removed the draft `PreviewArchive` class and `ext-zip` requirement. The editor builds unpublished previews locally. Existing hosts can retire their temporary preview endpoints before upgrading. Keep ordinary package validation in the host.
- `tools/embed.php` ships `AssetResponse.php` and the license. The optional `--check` flag detects stale copies without writing.
- PHP hosts can continue to call `AssetResponse::matches()` and `AssetResponse::range()` directly.

### Fixed

- A quoted ETag containing commas or an asterisk could produce an incorrect 304.
- `tools/embed.php` handles CRLF checkouts and rejects the library prefix in any letter case.
- Coverage checks fail when line or branch data is missing.
