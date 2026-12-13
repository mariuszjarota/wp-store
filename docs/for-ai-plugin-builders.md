# Build a WordPress plugin or theme for WP-Store

Give this guide to ChatGPT, Claude, Copilot or another coding agent when asking it to create a plugin/theme intended for distribution through WP-Store.

## What the agent must deliver

Generate the actual complete source code, not just a plan. The result must be installable as a normal WordPress plugin/theme ZIP and compatible with WP-Store's GitHub source catalog and release updater. Also return a concise deployment checklist identifying any repository, release, manifest or WP-Store configuration steps still required.

## Repository and ZIP contract

- Publish the project in a GitHub repository accessible to the WordPress site. Public repositories need no token; private repositories require a fine-grained GitHub token with repository Metadata read and Contents read-only permissions, entered into the existing owner source in WP-Store.
- Publish a GitHub Release with a SemVer tag such as `v1.2.3` and attach a ZIP asset.
- The ZIP must contain one root directory named exactly after the WordPress slug:
  - plugin: `my-plugin/my-plugin.php`, with a valid WordPress plugin header;
  - theme: `my-theme/style.css`, with valid Theme Name, Version, and required metadata.
- Avoid nested ZIPs, ambiguous root folders, absolute paths, symlinks, traversal entries, and development-only files.
- For a plugin, the main PHP file must be at the top level of the ZIP root directory. For a theme, `style.css` must be at the top level.
- Use stable slug, plugin file/theme stylesheet and version across releases. Do not rename a project casually after users have installed it.

## Optional WP-Store manifest

Include `wp-store.json` in the project root when useful:

```json
{
  "type": "plugin",
  "slug": "my-plugin",
  "name": "My Plugin",
  "version": "1.2.3"
}
```

For a theme, set `"type": "theme"`. The manifest is optional; when present, its type and slug must match the package. Keep its version aligned with the WordPress plugin/theme metadata.

## Code quality and security

- Target the WordPress and PHP versions agreed in the task; state them explicitly.
- Follow WordPress Coding Standards (WPCS) and pass the official WordPress Plugin Check for plugins (`wp plugin check my-plugin`). Run PHP syntax checks and automated tests.
- Sanitize input, validate capabilities and nonces, escape output at the point of output, use prepared SQL queries, and use WordPress APIs rather than custom replacements.
- Never hard-code secrets, tokens, private keys or credentials. Use least privilege and document configuration.
- Internationalize user-facing strings with a text domain matching the plugin/theme slug. Include a Polish and English translation approach when requested.
- Declare a compatible GPL license and include the full license text when distributing derivative WordPress code.
- Do not claim Plugin Check compliance without actually running it; report warnings and unresolved findings honestly.

## Connect it to WP-Store

1. Add the GitHub owner/organization in **WP-Store → Sources** (one source per owner).
2. For a private repository, attach a fine-grained token to that existing owner source. Do not create duplicate sources for each repository.
3. Make the repository discoverable in the configured owner catalog or add an explicit repository mapping when the site's source configuration supports it.
4. Ensure the repository has a valid GitHub Release and downloadable ZIP asset. WP-Store uses GitHub release metadata for automatic updates; a default-branch archive may be usable for installation but is not a substitute for a release asset/update metadata.
5. Install from WP-Store, then test update detection and installation using a higher SemVer release on a staging WordPress site.

## What the AI must tell the requester

At completion, list:
- generated file tree and exact ZIP root;
- plugin/theme slug, metadata version and text domain;
- GitHub repository visibility and required token scope (never ask the user to paste a token into chat);
- tag and release asset naming;
- whether a manifest is included;
- WPCS, Plugin Check, PHP syntax and test results, including any unverified checks;
- exact steps still needed in WP-Store's Sources screen and staging verification.

If repository access or credentials are unavailable, still generate the full source and packaging instructions. Never fabricate a release, a repository configuration change or a successful validation.


## Source ordering and installation ownership

WP-Store manages GitHub publishers and WordPress.org from the Sources screen. The saved order of GitHub sources is the deterministic tie-breaker when multiple repositories expose the same slug and resource type; WordPress.org remains the final fallback. Do not introduce numeric priority fields or infer an installed resource's origin from its slug, directory name, title or a matching catalog entry. Only explicit installation or administrator pinning metadata may assign GitHub ownership. Preserve the manifest's `source_id` and `repo_full_name` during discovery, update checks and package downloads so an installed resource can only receive packages from its recorded provider and repository.
