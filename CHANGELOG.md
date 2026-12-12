# Changelog

All notable changes to WP-Edits by Tuonetti.

## [2.0.1] - 2026-12-12

### Fixed

- Admin cleanup: "Just the name in the admin bar" also removes the greeting
  from the account menu, where WordPress 7.2 moved it.
- The tests follow WordPress 7.2 and run in the published copy, so the
  release workflow passes there.

## [2.0.0] - 2026-12-07

A new core and 32 modules in five groups (speed, security, content, admin,
agency). Every module is off until it is switched on, except Admin branding
and Site health, and a module that is off loads no code.

### Added

- **Tuonetti menu** in wp-admin with a tab per group and a Tools tab for
  export, import and the detected host details.
- New modules: Admin alerts, Admin branding, Agent abilities (WordPress
  6.9), Block control, Branded login page, Client mode, Database cleanup,
  Environment badge and staging safety, Feeds off, Google Fonts, Header and
  footer code, Image settings, Login protection, Public preview links,
  Security headers, Site health, Speculative loading (WordPress 6.8), Users
  list extras, Version strings, WordPress 7 controls (WordPress 7.0).
- The 1.1.0 features continue as modules, most with more to them:
  Maintenance and coming soon, Duplicate posts, REST API access, Hardening
  (with XML-RPC), User privacy (user enumeration), SVG uploads, Comments off,
  Heartbeat and autosave, Front-end cleanup, Admin cleanup (dashboard
  widgets), Content tweaks (excerpt length, `[year]`) and Media file names.
- WP-CLI commands under `wp wp-edits` for modules, settings, export and
  import, login unlocks, site health and going back to 1.x.
- `WPE_TUO_DISABLE_MODULES` in `wp-config.php` switches modules off without
  wp-admin.
- Finnish translation.

### Changed

- Settings from 1.1.0 are moved to the new modules on update; the features
  that were on stay on with the same settings. A copy of the old settings is
  kept, and `wp wp-edits upgrade restore-1x` puts it back.
- Export and import leave out settings that belong to one site: Client
  mode's allowed users and Environment badge's production address.
- `?author=` lookups now answer 404.
- Comments off removes only WordPress's own comment REST routes, so other
  plugins' routes keep working.
- The coming soon page is Tuonetti's own design. Its logo and message
  settings are removed, and so is the login link on the page.
- Removing generator tags also removes known plugins' tags, together with
  WordPress's own.
- Requires PHP 8.2 and WordPress 6.6 or newer.

### Removed

- "Remove ?ver query strings", which broke cache busting after updates. Use
  Version strings instead: it hides the versions and keeps cache busting.

## [1.1.0] - 2026-12-05

First public release. Updates now come from the public GitHub releases of
`Tuonetti/wp-edits`; no access token is needed.

### Security

- **Duplicate Content:** a user can copy only posts they are allowed to edit,
  into a post type they are allowed to create. Before, any user who could
  write posts could copy any post by its ID, including private posts and
  other people's drafts. Each copy link now has its own nonce.
- **Coming Soon:** the access key no longer has a shared default. Sites that
  still used the old default, or an empty key, get a random key on update,
  and administrators see a notice once. An empty key no longer lets everyone
  in. The preview cookie is signed with the site's own secret salt, and the
  key is removed from the address after it is used.
- **SVG Upload Support:** every SVG is cleaned of scripts, event handlers and
  external references before it is saved; files that cannot be cleaned are
  refused. Only administrators who may post unfiltered HTML can upload SVGs
  (on multisite, super admins).
- **Disable User Enumeration:** `?author=N` is now blocked before WordPress
  redirects it to the author's archive address. The users sitemap and the
  author details in embeds are removed too. The REST users list stays
  available to people who can edit posts, so the block editor keeps working.
- **Updates:** no GitHub token is kept on sites any more; the token setting
  is gone and a stored token is deleted on update. The update check sends no
  site details, and an update is accepted only from this plugin's own
  release address.
- Settings import accepts files up to 256 KB, and export and import never
  include the Coming Soon access key.

### Fixed

- Duplicate Content kept backslashes out of copied content and meta, which
  broke some block and page builder data. Copies now keep them, and also
  keep the parent, order, password and comment settings.
- Bulk "Luo Kopio" works for every post type shown in the admin.
- Force Lowercase Upload Filenames works without the PHP mbstring extension.
- Number settings stay within sensible limits.

### Changed

- The plugin's libraries are installed with Composer and shipped in the
  release zip. Plugin Update Checker 6.0; SVG cleaning by
  enshrined/svg-sanitize 1.1.
- Requires WordPress 6.0 and PHP 7.4 or newer.
- Deleting the plugin from the Plugins screen removes its settings.
- Visitors who used a Coming Soon preview link before this update need to
  open the link again.
