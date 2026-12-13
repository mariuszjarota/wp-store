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


## Catalog behavior and source ownership

When changing catalog code, preserve the normalized WordPress.org plugin/theme model and the source-ordering and ownership rules documented in [AGENTS.md](AGENTS.md). Add regression tests for both API response shapes. The saved GitHub source order resolves catalog slug collisions; installed resource ownership must never be inferred from a matching slug. The installed manifest remains authoritative for GitHub updates.
