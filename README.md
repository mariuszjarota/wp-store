# WP-Store

WP-Store is a WordPress administration plugin that combines WordPress.org discovery with GitHub-hosted plugin and theme packages. It records source ownership for installed resources and supplies source-aware updates through WordPress' native upgrader.

## Requirements

- WordPress 6.5 or newer.
- PHP 7.4 or newer.
- PHP extensions: OpenSSL and ZipArchive.
- HTTPS access to api.github.com and GitHub package download endpoints.

## Install

1. Download the ZIP from the repository's GitHub Releases.
2. In WordPress, open **Plugins → Add New → Upload Plugin**.
3. Upload `wp-store-X.Y.Z.zip`, install and activate.
4. Open **WP-Store → Sources**.
5. The `mariuszjarota` public owner source is created automatically. Add another GitHub username or organization when needed.

## Private GitHub repositories

1. Add the GitHub owner or organization once in **WP-Store → Sources**.
2. Create a GitHub fine-grained personal access token with repository access and **Contents: Read-only** permission. Metadata access is also required by GitHub.
3. Attach the token to the already-existing owner source. Do not create a second source for the private repository.
4. WP-Store encrypts the token with AES-256-GCM. It never prints the token in the admin UI.

Set an explicit encryption secret in `wp-config.php` before storing a token:

```php
define( 'WP_STORE_ENCRYPTION_KEY', 'replace-with-a-long-random-secret' );
```

Generate a secret with a password manager or a cryptographically secure random generator. Keep it outside source control and back it up securely. If the key changes or is lost, saved tokens cannot be decrypted and must be entered again. Existing WordPress authentication salts are used only as a compatibility fallback.

## Catalog and resource lifecycle

- Plugin and theme views are separate. The resource type is selected by the current view; GitHub does not provide a reliable WordPress-specific type classification.
- WordPress.org queries use the native `plugins_api()` and `themes_api()` APIs and support search, page, per-page size, total pages and total result count.
- WordPress.org API errors are surfaced instead of being silently treated as an empty catalog.
- GitHub repository lists are paginated through the GitHub REST API and cached briefly.
- Installing a GitHub resource validates the ZIP before passing it to `Plugin_Upgrader` or `Theme_Upgrader`.
- The installed source, repository, resource type, slug, plugin file or theme stylesheet and installed version are stored in the ownership manifest.
- Installed resources can be activated, updated through WordPress' update screen and deleted from the WP-Store installed resources view.
- Deleting a mapped resource removes its ownership mapping.

## Source identity and deduplication

A GitHub owner is stored under a stable key derived from the normalized owner name. Adding the same owner again reuses the existing source. Adding a token updates that source and does not create a second source for public repositories. Explicit repository mappings are unique by source key, normalized `owner/repo` and resource type. A plugin mapping and theme mapping for the same repository are intentionally distinct.

## ZIP security checks

Before installation, WP-Store checks:

- ZIP integrity and entry count.
- A single safe top-level directory.
- Absolute paths, drive paths, backslashes, NUL bytes, `.` and `..` path segments.
- Symbolic links and special filesystem entries.
- Expanded archive size.
- Plugin header in a root-level PHP file or a valid theme `style.css`.
- Optional `wp-store.json` manifest JSON, resource type and slug when supplied.

GitHub-generated archive root names are normalized to the selected WordPress slug during extraction. The extracted path is checked against the upgrader's temporary directory before the rename.

## Updates

- GitHub releases supply updates for resources mapped in the manifest.
- WP-Store removes conflicting WordPress.org update offers for mapped GitHub resources, preventing an unrelated package with the same plugin/theme slug from taking ownership.
- WordPress.org resources continue using the official WordPress update API.
- WordPress Core is never downloaded from GitHub by WP-Store. Core discovery and installation remain on the official WordPress channel. The **WP-Store → Updates** screen links to the native updater and exposes the automatic Core update policy.
- Automatic Core update settings are independent for general, major and development updates. WordPress still controls the actual Core update process.

The latest GitHub release is used for automatic updates. A repository should publish semver-like tags (for example `v1.2.3`) and a ZIP release asset when possible. Without a published release, installation can use the repository's default branch archive, but automatic update metadata requires a valid release.

## CI and release process

GitHub Actions run on `ubuntu-latest` and execute:

1. PHP syntax checks.
2. WordPress Coding Standards (WPCS).
3. PHPStan.
4. PHPUnit.
5. Gitleaks secret scanning.
6. Clean distributable ZIP creation.
7. ClamAV signature update and archive scan.
8. CI package upload with one-day retention.

The release workflow repeats the quality gates, validates that the tag matches the plugin header version, builds a clean ZIP with a `wp-store/` root, scans it with ClamAV and publishes it as a GitHub Release asset.

Create a tag matching the version in `wp-store.php`, for example:

```bash
git tag v1.0.0
git push origin v1.0.0
```

The generated asset is named `wp-store-1.0.0.zip`. Tests, Composer metadata, workflows and development tooling are excluded from the runtime package. The README is included.

## Local development

```bash
composer install
composer lint
composer phpstan
composer test
```

The PHPUnit suite covers credential encryption/tamper rejection, source deduplication, WordPress.org pagination and API errors, ZIP traversal/symlink/PHP syntax checks. The isolated test doubles are not a substitute for a full real-site installation test against public and private GitHub repositories. Before deploying to a production site, test installation, updates, rollback/backup and deletion on a disposable WordPress instance.

## Security notes

- Use a least-privilege GitHub token restricted to only the repositories WP-Store needs.
- Do not store the encryption key in the plugin directory or commit it to Git.
- Back up the database and `WP_STORE_ENCRYPTION_KEY` together.
- Do not install untrusted repositories. ZIP validation checks archive structure and WordPress metadata; it does not prove that the PHP source code is benign.
- Keep WordPress, PHP and WP-Store updated.
