# WP-Edits by Tuonetti

Modular WordPress site tweaks with per-feature toggles, made by
[Tuonetti](https://tuonetti.fi) for the sites it builds and maintains. Every
feature is off until you switch it on under **Settings → WP-Edits by
Tuonetti**.

## Features

| Feature | What it does |
| --- | --- |
| Coming Soon Mode | Shows a branded "under construction" page to visitors. Administrators pass; a secret link gives others a preview cookie. |
| Duplicate Content | "Luo Kopio" copies a post, page or custom post type as a draft, one at a time or in bulk. |
| Restrict REST API | Limits the REST API to administrators or to logged-in users. |
| Disable XML-RPC | Turns off XML-RPC and the X-Pingback header. |
| Security Hardening | Disables the file editor, user enumeration, the version in feeds and application passwords, each on its own. |
| SVG Upload Support | Lets administrators upload SVG files, cleaned before they are saved. |
| Disable Comments | Turns off comments and trackbacks everywhere. |
| Performance Tweaks | Heartbeat, version query strings, self-pingbacks, block CSS, global styles and revision limits. |
| Remove Frontend & Dashboard Bloat | Removes unneeded head tags, emoji and embed scripts, and dashboard widgets. |
| Custom Excerpt Length | Sets the excerpt length in words. |
| Force Lowercase Upload Filenames | Lowercases uploaded file names. |
| [year] Shortcode | Prints the current year. |

Settings can be exported as JSON and imported on another site.

## Install

1. Download `wp-edits-by-tuonetti.zip` from the
   [latest release](https://github.com/Tuonetti/wp-edits/releases/latest).
2. In WordPress, go to **Plugins → Add New → Upload Plugin** and upload it.
3. Activate it and open **Settings → WP-Edits by Tuonetti**.

Requires WordPress 6.0 and PHP 7.4 or newer.

## Updates

The plugin checks the latest release here twice a day and offers new
versions on the Plugins screen, like any other plugin. You can also turn on
automatic updates for it there. No account or key is needed.

## Development

```bash
composer install
bash scripts/php-lint.sh
php tests/smoke-structure.php
php tests/updater-url.php
```

To release, set the new version in `wp-edits-by-tuonetti.php` (header and
`WPE_TUO_VERSION`), add its section to `CHANGELOG.md`, merge to `main`, then
run the **Release** workflow from the Actions tab with that version. It builds
the zip and the update metadata and publishes them as release `vX.Y.Z`.

## Security

Please report security problems privately, as described in
[SECURITY.md](SECURITY.md).

## License

GPL-2.0-or-later. Copyright © Tuonetti Oy. Bundled libraries keep their own
licenses: Plugin Update Checker (MIT) and svg-sanitize (GPL-2.0-or-later).
