# Changelog

All notable changes to WP-Edits by Tuonetti.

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
