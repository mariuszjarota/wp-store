# GitHub Copilot instructions

Read the repository-root `AGENTS.md` before making changes. It is the authoritative workflow and release policy.

- Follow strict SemVer; do not increment PATCH for every commit.
- Keep `wp-store.php` header version, `WP_STORE_VERSION`, README and `vX.Y.Z` release tag identical.
- A release-worthy change is complete only after merge, green CI, automatic tag/release publication, ClamAV scan and verification of the `wp-store-X.Y.Z.zip` asset.
- If you cannot call GitHub's tag/release API, merge the correct version bump after checks. The main-branch release workflow creates the tag and release automatically after validation.
- Run PHP syntax, WPCS, PHPStan, PHPUnit, Gitleaks and official `wp plugin check wp-store`.
- Keep GPL-2.0-or-later metadata consistent.
- Include runtime assets in the distributable; exclude developer/test tooling.
- Do not bypass failing security or quality checks. Do not claim a release exists until it is visible in GitHub Releases.
