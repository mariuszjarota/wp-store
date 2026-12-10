# Contributing to WP-Store

1. Read [AGENTS.md](AGENTS.md) before starting.
2. Use a feature/fix branch and open a pull request against `main`.
3. Add tests for behavior changes and preserve WordPress/PHP compatibility.
4. Run `composer lint`, `composer phpstan`, `composer test`, PHP syntax checks, Gitleaks and the official WordPress Plugin Check.
5. Keep all distributed code GPL-2.0-or-later.
6. Do not change the version for every commit. Apply strict SemVer only when preparing a release-worthy change:
   - PATCH for backward-compatible fixes,
   - MINOR for backward-compatible features,
   - MAJOR for breaking changes.
7. A release-worthy PR must update `Version:` in `wp-store.php`, `WP_STORE_VERSION`, and the README version reference together. The release workflow creates the matching `vX.Y.Z` tag only after all checks and the ClamAV archive scan pass.
8. After merge, verify the GitHub Release and its `wp-store-X.Y.Z.zip` asset. See [Release process](README.md#release-process).
\n\n## Catalog behavior and source precedence\n\nWhen changing catalog code, preserve the normalized WordPress.org plugin/theme model and source-priority rules documented in [AGENTS.md](AGENTS.md). Add regression tests for both API response shapes. Lower numeric source priority wins slug collisions; the installed manifest remains the source of truth for updates.\n