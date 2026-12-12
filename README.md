# WP-Edits by Tuonetti

[Tuonetti](https://tuonetti.fi)'s toolkit for the WordPress sites it builds
and maintains: speed, cleanup, security and agency modules in one plugin.
Every module is off until it is switched on, and a module that is off loads
no code at all. Settings are under the **Tuonetti** menu in wp-admin.

## Requirements

- PHP 8.2 or newer
- WordPress 6.6 or newer (a few modules need a newer WordPress and say so)

## Modules

**Speed**

| Module | What it does |
| --- | --- |
| Comments off | Closes comments and pings everywhere and hides the comment screens. Existing comments are kept. |
| Database cleanup | Weekly removal of old revisions, auto-drafts, old trash, expired transients and orphaned post meta. Shows the largest autoloaded options. |
| Feeds off | Closes the RSS and Atom feeds, answering "not found" or sending visitors to the front page. |
| Front-end cleanup | Removes emoji, embed, head link and generator tags, jQuery Migrate, Dashicons for visitors, block styles and global styles, one tick each. |
| Google Fonts | Removes Google Fonts stylesheets and connections. |
| Heartbeat and autosave | Fewer background requests, a chosen autosave interval and revision limits. |
| Speculative loading | Sets how eagerly browsers load the next page in advance, or turns it off (WordPress 6.8). |
| Version strings | Replaces version numbers in CSS and JavaScript addresses with a short code. |

**Security**

| Module | What it does |
| --- | --- |
| Admin alerts | Email and optional webhook when an administrator is created, a plugin is installed or activated, the theme changes or WP-Edits settings change. |
| Hardening | File editor off, XML-RPC off, application passwords, WordPress version hidden, shorter "Remember me". |
| Login protection | Locks addresses after failed logins, slows down attacks on one account, logs failures for fail2ban. |
| REST API access | Lets visitors use only the REST API routes a site needs; new plugin routes wait for a decision. |
| Security headers | Adds the security headers the server or CDN does not already send, Content Security Policy in report-only mode first. |
| Site health | Daily hosting checks (PHP, database, speed, HTTPS, cron, disk, email, exposed files) with advice for the detected host. On by default. |
| SVG uploads | SVG uploads for chosen roles; every file is cleaned. |
| User privacy | Keeps login names hidden: author lookups, author archives, the users REST route and sitemap, author details in embeds. |

**Content**

| Module | What it does |
| --- | --- |
| Block control | Hides chosen blocks from the inserter; classic editor and widgets where wanted. |
| Content tweaks | Excerpt length and "read more" link, `[year]`, `[site_name]` and `[copyright]` shortcodes, no attachment pages, no remote editor extras. |
| Duplicate posts | Copies posts, pages and other content as drafts. |
| Header and footer code | Adds tags such as analytics to the head, body or footer. |
| Image settings | Scaling limit, JPEG and WebP quality, WebP or AVIF output, image sizes not to make. |
| Media file names | Lower case, plain-letter, dash-separated names for uploads. |
| Public preview links | Expiring links that show a draft to people without an account. |

**Admin**

| Module | What it does |
| --- | --- |
| Admin cleanup | Hides unused dashboard widgets, "Howdy" and notices for non-administrators. |
| Agent abilities | WP-Edits actions for the WordPress Abilities API, so AI agents can read and change settings within the same rules (WordPress 6.9). |
| Users list extras | "Last login" and "Registered" columns and views for unused accounts. |
| WordPress 7 controls | Turns off WordPress 7's AI features and keeps the Connectors screen for the Tuonetti allow-list (WordPress 7.0). |

**Agency**

| Module | What it does |
| --- | --- |
| Admin branding | The Tuonetti logo, support links and a help box in wp-admin. On by default. |
| Branded login page | The Tuonetti logo and colours on the login page. |
| Client mode | Only the Tuonetti allow-list may install, update or edit plugins and themes and change WP-Edits; listed accounts are protected. |
| Environment badge and staging safety | Shows which copy of the site this is; off production, search engines are kept out and email is held. |
| Maintenance and coming soon | A Tuonetti page with status 503 for visitors, with an access link for people without an account. |

## Turning modules off from wp-config.php

If a module ever stops a site from working, switch it off without wp-admin
by adding this line to `wp-config.php`, with one or more module ids:

```php
define( 'WPE_TUO_DISABLE_MODULES', 'login_protection,security_headers' );
```

`'all'` switches every module off. The settings stay as they are.

## WP-CLI

```bash
wp wp-edits module list
wp wp-edits module on feeds_off --mode=redirect
wp wp-edits module off feeds_off
wp wp-edits settings get db_cleanup
wp wp-edits settings set db_cleanup keep_revisions 10
wp wp-edits settings export --file=wp-edits.json
wp wp-edits settings import wp-edits.json
wp wp-edits login unlock 203.0.113.7
wp wp-edits health --refresh
wp wp-edits upgrade restore-1x
```

Turning on a module that shows a risk (such as Maintenance) needs `--yes`.

## Install and updates

1. Download `wp-edits-by-tuonetti.zip` from the
   [latest release](https://github.com/Tuonetti/wp-edits/releases/latest).
2. In WordPress, go to **Plugins → Add New → Upload Plugin** and upload it.
3. Activate it and open the **Tuonetti** menu.

The plugin checks the latest release of this repository and offers new
versions on the Plugins screen, like any other plugin. Automatic updates can
be turned on there. No account or key is needed, the check sends no site
details, and only packages from this repository's releases are accepted.

Updating from 1.x keeps the features that were on, as modules with the same
settings. A copy of the 1.x settings is kept, and
`wp wp-edits upgrade restore-1x` puts it back before going back to 1.1.0.

## Development

```bash
composer install
php scripts/build-lib.php
bash tests/bin/install-wp.sh latest
composer lint
composer stan
composer checks
composer test
```

`composer checks` includes the translation check: after changing any text,
run `wp i18n make-pot`, update `languages/wpe-tuo-fi.po`, then
`wp i18n make-mo` and `wp i18n make-php` (the check prints the commands).

To release, set the version in `wp-edits-by-tuonetti.php` (header and
`WPE_TUO_VERSION`), add its section to `CHANGELOG.md`, merge to `main`, then
run the **Release** workflow from the Actions tab with that version.

## Security

Please report security problems privately, as described in
[SECURITY.md](SECURITY.md).

## License

GPL-2.0-or-later. Copyright © Tuonetti Oy. Bundled libraries keep their own
licenses: Plugin Update Checker (MIT) and svg-sanitize (GPL-2.0-or-later).
