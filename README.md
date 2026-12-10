# WP-Store

Unified WordPress.org and GitHub plugin/theme catalog, source-aware update provider and secure GitHub ZIP installer.

## Requirements
WordPress 6.5+, PHP 7.4+, OpenSSL and ZipArchive.

## Setup
Activate WP-Store. Open WP-Store → Sources. The GitHub account mariuszjarota is provisioned by default. Add further GitHub users or organizations. Attach a fine-grained token to an existing owner source to access private repositories; token attachment does not duplicate public sources. Grant Contents: Read-only access.

Set a dedicated encryption secret in wp-config.php:
```php
define( 'WP_STORE_ENCRYPTION_KEY', 'use-a-long-random-secret-here' );
```
Tokens are stored using AES-256-GCM. Keep the key outside version control.

## Catalog
WP-Store provides plugin and theme catalogs combining WordPress.org and repositories from configured GitHub owners. Repository type is selected by the administrator because GitHub's API does not provide a reliable WordPress plugin/theme classification. Repository name is used as the default slug. For production packages include a standard WordPress plugin header or a valid theme style.css.

## Update ownership
Installed GitHub packages are recorded with source_id, repo_full_name, type, slug and plugin_file/stylesheet. WP-Store injects GitHub release updates and removes WP.org update offers matching protected slugs. Core updates remain on the official WordPress channel. Pre-existing installations are not silently claimed.

## ZIP validation
Before installation, ZIP entries are checked for traversal, absolute paths, drive paths, symbolic links, entry count and expanded size. GitHub archive root folder names are normalized to the selected slug. GitHub release ZIP assets are preferred; otherwise the repository zipball is used.

## CI / release
Actions run PHP syntax, WPCS, PHPStan, PHPUnit, Gitleaks and ClamAV on the built ZIP on ubuntu-latest. Tag a release with a version matching the plugin header (v1.0.0). The generated release asset is wp-store-X.Y.Z.zip and contains the wp-store/ root directory.

## Notes
GitHub API rate-limit responses are reported. Successful repository discovery is cached. ETag headers are used where supplied by GitHub. WordPress.org installs/details use WordPress native APIs.
