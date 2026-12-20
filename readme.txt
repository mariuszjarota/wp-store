=== WP Store ===
Contributors: mariuszjarota
Tags: plugin-installer, plugin-updates, theme-installer, github
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.0.4
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Install and update WordPress plugins and themes from WordPress.org and GitHub, including private repositories.

== Description ==

WP Store provides a WordPress administration catalog for WordPress.org and GitHub-hosted plugins and themes. Install GitHub release packages, track their source and receive updates from GitHub Releases.

Features:
* Browse WordPress.org plugins and themes.
* See transparent, cross-source featured picks, each with a visible reason.
* Discover GitHub repositories from configured owners.
* Install GitHub-hosted plugins and themes after ZIP validation.
* Track installed source ownership and receive GitHub Release updates.
* Support public and private GitHub repositories.
* Encrypt saved GitHub tokens with AES-256-GCM.
* Keep WordPress Core updates on the official WordPress channel.

WP Store is distributed through GitHub Releases. Its GitHub release updater is an intentional core feature; it is not intended for submission to the WordPress.org plugin directory.

== Installation ==

1. Download the latest ZIP from https://github.com/mariuszjarota/wp-store/releases.
2. In WordPress, go to Plugins > Add New > Upload Plugin.
3. Upload the ZIP, install and activate it.
4. Open WP Store > Sources and configure GitHub owners.
5. For private repositories, attach a fine-grained GitHub token with Metadata read and Contents read-only permissions to the owner source.

== Frequently Asked Questions ==

= Does WP Store require a GitHub token? =

No token is needed for public repositories. Private repositories require a fine-grained token with read-only repository access.

= Does WP Store replace WordPress Core updates? =

No. WordPress Core updates continue to use the official WordPress update channel.

= Where are releases published? =

Releases and clean installable ZIP packages are published at https://github.com/mariuszjarota/wp-store/releases.

== Changelog ==

= 2.0.4 =
* Remove the redundant native Plugins item from the site-name admin-bar dropdown; keep the primary Plugins entry routed to WP Store.

= 2.0.2 =
* Route the WordPress admin-bar Plugins link to WP Store on frontend and dashboard requests.
* Preserve access to the native Plugins screen through a dedicated admin-bar route.

= 2.0.1 =
* Rebuild the interface: grouped navigation, marketplace style, source switcher with an optional GitHub publisher drop-down.
* Add a full-screen operation overlay with progress and recoverable errors for installs, updates and Update all.
* Add catalog categories and sorting, a redesigned app details panel, Installed filters and a live Updates status panel.
* Fix the WordPress.org source switch, which previously showed GitHub entries only.
* Breaking: interface markup, CSS classes and some query arguments changed; update custom CSS or bookmarks that relied on them.

= 1.13.1 =
* Fix WP Store self-update detection using the exact installed plugin basename and plugin-header version.
* Resolve the self repository, icon and release package consistently across Installed and Updates.
* Refresh update metadata after successful self-upgrades and prevent stale offers from surviving version convergence.


= 1.13.0 =
* Add explicit source assignment and discovery for installed themes from GitHub and WordPress.org.
* Match reliable theme identity using Text Domain, name and author; support manual selection from validated theme repositories.
* Revalidate the selected GitHub repository's live style.css headers and theme structure before persisting ownership.
* Preserve source-bound theme updates and keep WordPress.org update offers separate from GitHub-owned themes.


= 1.12.1 =
* Show GitHub repository and WordPress.org source labels consistently without conflating source identity with the administrator's WordPress.org update-block policy.
* Preserve blocked-plugin update behavior while removing the redundant "bez WordPress.org" suffix.


= 1.11.6 =
* Reconcile stale manifest ownership when assigning an installed plugin to its matching GitHub repository.
* Preserve genuine ownership conflicts, normalize repository and plugin-file identities, and remove duplicate manifest aliases on plugin deletion.

= 1.11.5 =
* Match GitHub catalog entries to installed plugins by canonical source/repository identity, including validated header matches when installation and repository paths differ.
* Require explicit source assignment for unassigned matches; block duplicate downloads for ambiguous, conflicting and same-slug installations.
* Revalidate GitHub release metadata whenever the installed and cached catalog versions differ.

= 1.11.4 =
* Recover and reattach to active manual update checks before applying the new-check cooldown.
* Use a longer owner-checked step lease and bounded exponential retry/recovery in the admin UI.
* Return partial source failures as a terminal JSON result rather than HTTP 502, preserving successful source updates. Save an explicit partial outcome without advancing the last-successful-check timestamp.

= 1.11.3 =
* Make manual update checks resumable across bounded AJAX requests, with ownership-safe job locks and stale-job recovery.
* Preserve the last successful check state when a source fails; report sanitized source errors and retry transient gateway/step-lock failures.


= 1.11.1 =
* Fix: only list repositories with validated WordPress plugin or theme files and metadata; reject generic projects and stale unvalidated catalog entries.
* Fix: revalidate GitHub repository identity and type before package installation.


= 1.10.2 =
* Fix manual GitHub update checks so incomplete, throttled and failed source verification cannot be reported as a successful up-to-date result.
* Force release revalidation, preserve the last successful check timestamp, and rebuild WordPress update transients after manual checks.


= 1.10.0 =
* New: the featured section now recommends plugins and themes from every enabled source (GitHub publishers and WordPress.org) using explicit, deterministic rules: editorial picks, popularity, rating, recent maintenance and a matching common site need.
* New: each featured pick, list row and product sheet shows why it is recommended.
* New: `wp_store_featured_editorial` filter for maintainer picks.
* GitHub catalog entries now carry the repository star count (older cached catalogs keep working).

= 1.9.9 =
* Fix: automatically refresh stale GitHub catalog data when an administrator opens the catalog, even if a scheduled WP-Cron refresh was missed.

= 1.9.8 =
* Preserve legacy GitHub source precedence when migrating away from numeric priorities.


= 1.9.7 =
* Unify GitHub and WordPress.org source management and remove numeric priority controls.
* Preserve plugin update origin; do not infer GitHub ownership from a matching slug.


= 1.9.6 =
* Fix: refresh WordPress.org and GitHub update state after single and bulk updates without reloading the admin page; keep the Updates list and sidebar count synchronized.

= 1.9.5 =
* Fix: refresh stale GitHub catalog versions after updates, show the installed version instead of a lower cached version, and reject regressing stable release tags.

= 1.9.4 =
* Improve admin notifications with status-aware messages, accessible announcements, hover pause, bounded queue and responsive styling.


= 1.9.3 =
* Fix: the catalog search is now a compact, rounded App Store-style field aligned to the right of the source filters instead of an oversized full-width bar; it stacks full width on narrow screens.

= 1.9.2 =
* Fix: an active plugin is reactivated after an update even when the update fails, and WP Store updating itself no longer risks landing in a different directory and leaving its entry file missing. Update steps can be logged with WP_DEBUG_LOG (action `wp_store_update_event`).

= 1.9.1 =
* Move catalog search from the global sidebar into an App Store-style contextual catalog toolbar.

= 1.9.0 =
* New: the catalog source filter is now All / GitHub / WordPress.org. GitHub accounts are no longer top-level tabs; with several GitHub sources an optional publisher dropdown narrows results by the profile's full name (login as fallback). Old account links keep working.

= 1.8.0 =
* New: private GitHub repositories are discovered from standard WordPress headers (no wp-store.json); icons and theme screenshots are served through an authenticated endpoint; inaccessible repositories are reported with the permission to grant.
* New: WordPress Core update row and plugin/theme icons and compatibility notes in the Updates screen, with a link to the native update screen.
* Fix: Update All reports each plugin's result with real error details, and uses a per-resource offer cache so repositories with several plugins no longer install the wrong package.
* Fix: Plugins submenu pages added by other plugins stay reachable; the Core notice banner was removed; the release watchdog reads the version correctly.

= 1.7.2 =
* Fix: a custom plugin whose slug matches an unrelated WordPress.org plugin no longer gets that plugin's updates. Use "To moja wtyczka" on the Updates tab or the plugin menu on the Installed tab to block WordPress.org updates for it.

= 1.7.1 =
* Catalog loading now retries automatically after an error with a growing delay (3 s up to 3 minutes) and shows a countdown.
* Clearer error screen for the initial catalog sync with Retry now and Close buttons.

= 1.7.0 =
* New App Store style interface: sidebar, featured card, one-tap install/activate/update buttons and product sheet.
* Faster updates: background release watcher with configurable interval; public repositories are checked without using the GitHub REST API quota.
* Private repositories use conditional requests, cooldowns and a proactive pause to avoid rate limits.
* Reworked sources: add an owner, repository or URL, manage encrypted tokens per source, select repositories, enable, remove and drag to reorder priorities.
* Fix: private repositories of personal accounts are now listed when a token is attached.

= 1.6.2 =
* Fix WP Store self-update version validation so valid GitHub SemVer releases are recognized.
* Cache GitHub update offers and retain the last known-good offer during temporary API failures.
* Reduce inconsistent update results across WordPress transient reads.


= 1.6.1 =
* Open WP Store directly when clicking the top-level Plugins menu.
* Remove the native Installed Plugins and Add Plugin submenu entries.


= 1.6.0 =
* Load the GitHub catalog asynchronously on first visit with a centered WP Store-only loading screen.
* Reuse cached catalog data on subsequent visits and refresh catalogs in the background.


= 1.4.5 =
* Respect GitHub rate-limit reset and retry headers and pause requests until the limit resets.
* Preserve the last known-good GitHub repository catalog and metadata for seven days during API outages and rate limits.
* Fall back to cached catalog data instead of showing an empty catalog when GitHub temporarily limits API access.

= 1.4.4 =
* Automatically map installed plugins to exact matching configured GitHub repositories so local ZIP installs can receive updates.
* Surface GitHub source API errors instead of silently rendering an empty catalog.


= 1.4.3 =
* Detect GitHub updates from SemVer tags when a repository has no published GitHub Release.
* Select the highest stable SemVer tag rather than relying on GitHub tag listing order.
* Preserve an explicitly selected tag when resolving a package download.


= 1.4.2 =
* Add a dedicated GitHub Release update offer for WP Store itself, independent of the installed-resource manifest.
* Prefer the validated, version-matched clean release ZIP when WordPress updates WP Store.


= 1.4.1 =
* Remove the standalone WP Store admin menu and integrate the catalog into Plugins > Add Plugin.
* Preserve the native Installed Plugins screen and third-party plugin submenus; make the Plugins parent navigate normally.
* Use the product name WP Store consistently, distinct from the wp-store repository slug.

= 1.4.0 =
* Redesign the WP Store catalog with responsive app cards, polished navigation and accessible toggle switches.
* Restore the native WordPress Plugins menu and plugin-provided submenus.
* Add asynchronous GitHub installation feedback and an explicit refresh for plugin and theme updates.
* Improve GitHub release cache freshness and update transient handling.


= 1.1.2 =
* Add a WordPress.org-format readme for official Plugin Check metadata.
* Exclude developer-only files from the release package and Plugin Check scan.
* Clarify that GitHub release updating is an intentional feature for GitHub distribution.

= 1.1.1 =
* Show the local WP Store logo on the repository's catalog card.

= 1.1.0 =
* Add release-first SemVer automation, agent instructions and watchdog checks.
* Add local WP Store admin branding and the AI plugin builder guide.
* Add official WordPress Plugin Check to CI and release validation.
