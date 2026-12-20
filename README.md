<!-- WP_STORE_VERSION=2.0.4 -->
<div align="center">

<img src="assets/logo.svg" alt="WP Store logo" width="220">

# WP Store

**A GitHub-powered plugin and theme catalog, installer and source-aware updater for WordPress.**

[![Version](https://img.shields.io/github/v/release/mariuszjarota/wp-store?display_name=tag&label=Version)](https://github.com/mariuszjarota/wp-store/releases)
[![WordPress](https://img.shields.io/badge/WordPress-6.5%2B-21759B?logo=wordpress&logoColor=white)](https://wordpress.org/)
[![CI](https://github.com/mariuszjarota/wp-store/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/mariuszjarota/wp-store/actions/workflows/ci.yml)
[![Release](https://github.com/mariuszjarota/wp-store/actions/workflows/release.yml/badge.svg?branch=main)](https://github.com/mariuszjarota/wp-store/actions/workflows/release.yml)
[![ClamAV release scan](https://img.shields.io/github/actions/workflow/status/mariuszjarota/wp-store/release.yml?branch=main&label=ClamAV%20release%20scan)](https://github.com/mariuszjarota/wp-store/actions/workflows/release.yml)
[![Plugin Check](https://img.shields.io/github/actions/workflow/status/mariuszjarota/wp-store/ci.yml?branch=main&label=Plugin%20Check%20%2F%20CI)](https://github.com/mariuszjarota/wp-store/actions/workflows/ci.yml)
[![License: GPL v2 or later](https://img.shields.io/badge/License-GPL--2.0--or--later-blue.svg)](LICENSE)

[Releases](https://github.com/mariuszjarota/wp-store/releases) · [Report a bug](https://github.com/mariuszjarota/wp-store/issues) · [GitHub token setup (PL)](docs/github-token-setup.md) · [AI plugin builder guide](docs/for-ai-plugin-builders.md)

</div>

WP Store combines WordPress.org discovery with GitHub-hosted plugin and theme packages. It records source ownership for installed resources and supplies source-aware updates through WordPress' native upgrader.

## What's new in 2.0.4

- Remove the redundant native Plugins item from the site-name admin-bar dropdown while keeping the main Plugins entry routed to WP-Store.

## What's new in 2.0.0

- Rebuilt interface: grouped left navigation, violet marketplace style, source switcher with an optional GitHub publisher drop-down, and accessible skip link and live regions.
- Full-screen operation overlay with progress and recoverable errors for installs, updates and Update all.
- Discovery: categories (curated WordPress.org tags plus real GitHub topics) and sorting (Polecane, Popularne, Ostatnio aktualizowane) that survive source switches and pagination.
- New app details panel with source badge, statistics reported by the source, sections and category links.
- Installed: Plugins/Themes switch and status filters; Updates: live status panel with progress counters.
- Fix: the WordPress.org source switch showed GitHub entries only.
- Breaking: the interface markup, CSS classes and some query arguments changed (`publisher` select removed, `kind`, `status`, `tag`, `sort` added). Update any custom CSS or bookmarks that depended on them.

## What's new in 1.13.1

- Fix WP Store self-update identity across Installed and Updates, resolve its repository icon consistently, validate the self-release package through the canonical source, and refresh version state after upgrades.

## What's new in 1.13.0

- Add complete installed-theme source discovery and explicit assignment for GitHub and WordPress.org, including live repository/theme validation, manual selection for ambiguous or unmatched identities, and source-bound update ownership.

## What's new in 1.12.1

- Show mutually clear source labels across Installed and Updates: GitHub assignments retain their canonical repository, WordPress.org assignments display WordPress.org, and administrator-managed plugins retain a separate policy label without a redundant suffix.
- Preserve the WordPress.org update-block setting and its updater behavior.

## What's new in 1.12.0

- Highlight installed plugins without an assigned update source with accessible warning badges and an accurate Installed-page summary; keep matching warning treatment on other affected installed-resource rows.
- Keep source warnings synchronized with explicit GitHub/WordPress.org ownership and administrator-managed plugin exclusions.

## What's new in 1.11.6

- Reconcile orphaned installed-resource manifest entries before reassigning GitHub repositories; preserve live cross-plugin conflicts and make repeated assignments idempotent.
- Normalize GitHub repository references and installed plugin-file identities consistently across assignment, persistence and cleanup.

## What's new in 1.11.5

- Match GitHub catalog cards to installed plugins by canonical source/repository and validated plugin identity; offer explicit source assignment instead of duplicate downloads, and block ambiguous or conflicting matches.
- Revalidate GitHub release metadata when the installed and cached catalog versions differ in either direction.

## What's new in 1.11.4

- Make manual update checks safely resumable after ambiguous transport failures, recover stale job/step leases, and report partial source failures as completed results instead of gateway errors.

## What's new in 1.11.3

- Make manual update checks resumable across bounded AJAX requests, with ownership-safe job locks and stale-job recovery.
- Preserve the last successful check state when a source fails; expose sanitized errors and retry transient gateway/step-lock failures.

## What's new in 1.11.2

- Match WP Store's catalog entry to its exact built-in self-update plugin file and repository identity.
- Resolve the self-catalog version through the same GitHub release/tag source as self-updates; stale metadata cannot offer a downgrade.

## What's new in 1.11.1

- Exclude GitHub repositories unless their contents validate as a WordPress plugin or theme; reject generic projects and stale pre-validation catalog entries.
- Revalidate the exact source, repository, resource type and plugin entry file before installation.

## What's new in 1.11.0

- Assign unlinked installed plugins to verified matching GitHub repositories, with explicit selection when multiple repositories match.
- Discover candidates using repository plugin main-file and exact header identity; persist the selected repository as the authoritative update source.

## What's new in 1.10.1

- **Revision-aware repository icons** – cache keys and image URLs now identify the exact Git blob revision, including authenticated private-repository assets.

## What's new in 1.10.0

- **Meaningful, cross-source featured picks** – the "From your sources" section now draws on GitHub publishers and WordPress.org together. Candidates are chosen by deterministic rules (editorial pick, popularity, rating, recent maintenance, matching a common site need such as security, backups, performance, SEO or forms), picks are spread across sources and publishers so none crowds out the others, and every pick shows the reason it was chosen.
- Maintainers can add editorial picks with the `wp_store_featured_editorial` filter (`slug => label`, or a plain list of slugs). Example: `add_filter( 'wp_store_featured_editorial', fn( $picks, $type ) => 'plugin' === $type ? array( 'my-plugin' => 'Recommended for security' ) : $picks, 10, 2 );`
- The WordPress.org popularity ranking is cached (12 hours, with a stale fallback), so an outage never slows the catalog down.

## What's new in 1.9.10

- Hide the Updates notification badge when no plugin, theme or WordPress core updates are available; keep its count synchronized with refreshed sidebar markup.

## What's new in 1.9.9

- **Self-healing GitHub catalog freshness** – stale cached entries trigger a bounded background catalog synchronization when the catalog is opened, so missed WP-Cron runs no longer leave the catalog stale indefinitely.

## What's new in 1.9.8

- Preserve the previously configured source precedence when migrating legacy numeric priorities to the new ordered source list.

## What's new in 1.9.7

- Manage GitHub and WordPress.org sources in one place without numeric priority fields.
- Preserve the saved GitHub source order for catalog collisions.
- Never infer an installed plugin's origin from a matching slug; updates stay bound to explicit installation metadata.

## What's new in 1.9.6

- **Live update reconciliation** – after single or bulk upgrades, WordPress.org and GitHub update transients are rebuilt and the Updates list and sidebar count are refreshed without a page reload.

## What's new in 1.9.5

- **No stale GitHub downgrades** – catalog versions are revalidated when installed code is newer, post-update metadata is refreshed, and older stable tags cannot replace a newer known release.

## What's new in 1.9.4

- **Polished admin notifications** – status-aware success, informational and error toasts with accessible announcements, hover pause, bounded queue and responsive Apple-inspired styling.

## What's new in 1.9.3

- **Compact catalog search** – the search field is now a small pill-shaped control on the right of the source filters, with a built-in search action, and stacks full width on narrow screens.

## What's new in 1.9.2

- **Plugins stay active after updates** – an active plugin is switched back on after every update, including failed ones, and WP Store's own update always lands in its installed directory. Missing files are reported clearly and update steps can be traced with `WP_DEBUG_LOG`.

## What's new in 1.9.1

- **Catalog search toolbar** – moved search from global sidebar navigation into the catalog itself, with an App Store-style contextual search field for plugins and themes.

## What's new in 1.7

- **App Store style interface** – sidebar navigation, large titles, featured card, app rows with one-tap *Pobierz / Aktywuj / Aktualizuj* buttons and a product sheet with details.
- **Faster updates that spare the GitHub API limit** – a background watcher (every 10–60 min, default 15) detects new releases without anyone opening wp-admin. Public repositories are checked through `github.com/<owner>/<repo>/releases/latest` (a redirect, no REST quota) and downloaded from public archive/release URLs. Private repositories use conditional requests (`ETag` / `If-None-Match`; a `304` costs nothing), per-source cooldowns and a proactive pause when the remaining quota gets low. Reading the WordPress update transients never blocks on the network.
- **Sources** – manage GitHub publishers and WordPress.org in one list, add an owner, `owner/repo` or a GitHub URL, manage encrypted tokens, choose *all repositories* or *selected repositories*, enable/disable sources and drag GitHub sources to set their precedence. WordPress.org remains the final catalog fallback.
- Optional `wp-store.json` fields `icon` and `description` customise how a repository appears.

## Features

- Fetch the initial GitHub catalog asynchronously with a centered loading state confined to the WP Store panel; reuse cached data on subsequent visits.

- Integrates directly into **Plugins → Dodaj wtyczkę**; no separate top-level WP Store menu is added.
- Keeps **Plugins → Zainstalowane wtyczki** and other plugins' submenu entries intact.

- Browse WordPress.org plugins/themes and GitHub repositories in a polished app-store interface.
- Install GitHub packages asynchronously with visible progress feedback and clear success/error states.
- Keep the native WordPress Plugins menu and third-party plugin submenus intact.
- Display normalized icons/screenshots, author, version, ratings, install counts and tags for WordPress.org listings and GitHub repositories.
- Resolve duplicate GitHub slugs by the saved source-list order; WordPress.org remains the final fallback.
- Pin an installed GitHub-managed plugin or theme to a specific matching source to control its update provider.
- Install GitHub-hosted plugins and themes after ZIP structure and metadata validation.
- Track the origin of installed resources to prevent unrelated packages taking over updates.
- Receive GitHub Release and SemVer tag updates through WordPress' native update flow, including updates to WP Store itself.
- Support public and private GitHub repositories.
- Encrypt saved GitHub tokens with AES-256-GCM.
- Keep WordPress Core updates on the official WordPress channel.

## Requirements

- WordPress 6.5 or newer.
- PHP 7.4 or newer.
- PHP extensions: OpenSSL and ZipArchive.
- HTTPS access to api.github.com and GitHub package download endpoints.

## Install

1. Download `wp-store-X.Y.Z.zip` from [GitHub Releases](https://github.com/mariuszjarota/wp-store/releases).
2. In WordPress, open **Plugins → Add New → Upload Plugin**.
3. Upload the ZIP, install and activate.
4. Open **Plugins → Dodaj wtyczkę → Źródła**.
5. The `mariuszjarota` public owner source is created automatically. Add another GitHub username or organization when needed.

## Private GitHub repositories

**Step-by-step guide (Polish, with a visual workflow): [How to create and add a GitHub token](docs/github-token-setup.md).**

1. Add the GitHub owner or organization once in **Plugins → Dodaj wtyczkę → Źródła**.
2. Create a GitHub fine-grained personal access token with repository Metadata read and **Contents: Read-only** permission.
3. Attach the token to the already-existing owner source. Do not create a second source for the private repository.
4. WP Store encrypts the token with AES-256-GCM and never prints it in the admin UI.

No `wp-store.json` is needed. A private repository is discovered, classified and described from its standard WordPress headers (`Plugin Name`, `Description`, `Author`, `Version`, `Requires at least`, `Requires PHP` in the main plugin file — which need not be named after the repository — or `Theme Name` in `style.css`). Its icon (`assets/icon.svg|png`, or `screenshot.png` for themes) is served to the admin through an authenticated endpoint of the plugin, so the token never reaches the browser. Packages and updates are downloaded through the GitHub API with the server-side token. If the token cannot read a repository, the **Źródła** screen names the repository and the permission to grant (Metadata: read, Contents: read); the other repositories keep loading.

Set an explicit encryption secret in `wp-config.php` before storing a token:

```php
define( 'WP_STORE_ENCRYPTION_KEY', 'replace-with-a-long-random-secret' );
```

Keep the secret outside source control and back it up securely. If the key changes or is lost, saved tokens cannot be decrypted and must be entered again. Existing WordPress authentication salts are used only as a compatibility fallback.

## Catalog and resource lifecycle

- Plugin and theme views are separated using an optional `wp-store.json` manifest, WordPress repository topics and the standard plugin/theme headers (a manifest is never required). Ambiguous GitHub repositories default to plugins and are never shown as themes.
- WordPress.org queries use the native `plugins_api()` and `themes_api()` APIs.
- GitHub repository lists and normalized release metadata are cached with a seven-day last-known-good fallback. Rate-limit responses trigger a per-source cooldown based on GitHub reset/retry headers, preventing request storms while the catalog continues to render cached entries. Resource icons use repository or release artwork, never the account avatar.
- Installing a GitHub resource validates the ZIP before passing it to `Plugin_Upgrader` or `Theme_Upgrader`.
- Installed source, repository, resource type, slug, plugin file or theme stylesheet and installed version are stored in the ownership manifest.
- Installed resources can be activated, updated and deleted from the WP Store interface.
- GitHub releases supply updates for resources mapped in the manifest. WordPress.org resources continue using the official update API.
- WordPress Core is never downloaded from GitHub by WP Store.

## ZIP security checks

Before installation, WP Store checks ZIP integrity, entry count, a single safe top-level directory, unsafe paths, symbolic links and special filesystem entries, expanded archive size, plugin header/theme metadata, and optional `wp-store.json` manifest data. GitHub-generated archive root names are normalized to the selected WordPress slug during extraction.

## Build plugins and themes for WP Store

A plugin or theme can be distributed through any GitHub repository accessible to the WordPress site. Follow this contract:

1. Use a stable WordPress slug and matching package root directory.
2. Plugin ZIP: `my-plugin/my-plugin.php` at the package root, with a valid Plugin Name, Version and Text Domain header. Theme ZIP: `my-theme/style.css` at the package root with valid theme metadata.
3. Publish a GitHub Release with a SemVer tag such as `v1.2.3` and attach the ZIP asset. WP Store can use a default-branch archive for installation, but release metadata and an asset are required for reliable release-based updates.
4. Optionally include a root-level `wp-store.json` manifest:

```json
{
  "type": "plugin",
  "slug": "my-plugin",
  "name": "My Plugin",
  "version": "1.2.3"
}
```

For themes, use `"type": "theme"`. Keep the manifest, plugin/theme metadata and release version aligned.
5. Add the GitHub owner once in **Plugins → Dodaj wtyczkę → Źródła**. For private repositories, attach a fine-grained token with Metadata read and Contents read-only permissions to that same owner source.
6. Test installation and a subsequent version update on a staging WordPress site.

This workflow works with hand-written code and AI coding tools such as ChatGPT, Claude and Copilot. Give the chatbot [docs/for-ai-plugin-builders.md](docs/for-ai-plugin-builders.md) as its implementation brief. It instructs the agent to generate a complete plugin/theme, package structure, metadata, manifest, release checklist and honest validation results. Never paste a GitHub token into a chatbot conversation.

## CI and release process

GitHub Actions use free GitHub-hosted `ubuntu-latest` runners and validate:

1. PHP syntax.
2. WordPress Coding Standards (WPCS).
3. PHPStan and PHPUnit.
4. Official WordPress Plugin Check (`wp plugin check wp-store`).
5. Gitleaks secret scanning.
6. Clean distributable ZIP creation and structure validation.
7. ClamAV signature update and archive scan before publication.

### Semantic versioning

WP Store uses strict SemVer: `MAJOR.MINOR.PATCH`.

- **PATCH** for backward-compatible bug and security fixes.
- **MINOR** for backward-compatible features.
- **MAJOR** for breaking changes.

Do not increment PATCH for every commit. Keep the `Version:` plugin header, `WP_STORE_VERSION`, this README's `WP_STORE_VERSION` marker and Git tag `vX.Y.Z` identical.

### Automatic release publication

A release-worthy version bump merged to `main` triggers `.github/workflows/release.yml`. It validates metadata and SemVer, compares against the latest release, runs all quality/security gates including Plugin Check and Gitleaks, builds `wp-store-X.Y.Z.zip` with a single `wp-store/` root, scans that exact ZIP with ClamAV, then creates immutable tag `vX.Y.Z` and a GitHub Release with the ZIP asset. No manual tag creation is needed. A manual `workflow_dispatch` is also available.

The workflow refuses malformed, mismatched, older or already-published versions. It does not publish a tag before the quality gates and ClamAV scan pass.

### Watchdog

`.github/workflows/release-watchdog.yml` runs on pushes to `main` and daily. It checks code quality, GPL/version consistency, Plugin Check and whether the current main version has a matching release ZIP. It maintains one consolidated `Release watchdog: repository health` issue rather than creating duplicates, and closes it when the audit is clear.

## Local development

```bash
composer install
composer lint
composer phpstan
composer test
```

The PHPUnit suite covers credential encryption/tamper rejection, source deduplication, WordPress.org pagination and API errors, and ZIP traversal/symlink/PHP syntax checks. Plugin Check is run in CI against a disposable WordPress installation. These automated checks are not a substitute for a full real-site installation test against public and private GitHub repositories.

## Security notes

- Use a least-privilege GitHub token restricted to only the repositories WP Store needs.
- Do not store the encryption key in the plugin directory or commit it to Git.
- Back up the database and `WP_STORE_ENCRYPTION_KEY` together.
- Do not install untrusted repositories. ZIP validation checks archive structure and WordPress metadata; it does not prove that PHP source code is benign.
- Keep WordPress, PHP and WP Store updated.

## License

WP Store is licensed under the GNU General Public License v2.0 or later. See [LICENSE](LICENSE).
