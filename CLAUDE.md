# Ahoi Backups: notes for Claude

Ahoi Backups is a GPL fork of UpdraftPlus 1.26.17, maintained by Stefan Iftimie (https://www.ahoi.ro/).
Repository: https://github.com/istefan/ahoibackups. Local test site: https://wp.test (Laragon, `C:\laragon\www\wp`).
The owner writes in Romanian; answer in Romanian. Everything inside the plugin is written in English.

## Rules that must not be broken

- **Names in the database stay those of UpdraftPlus**: options (`updraft_*`, `updraftplus_version`), job data, transients, cron hooks, and the form fields with the same names. Existing installations and backups depend on them. Everything else (classes, functions, filters, handles, CSS) uses `ahoi` / `ahoibackups`.
- **No UpdraftPlus branding.** "UpdraftPlus" is allowed only in the fork mention, the conflict guard, and where backup headers are read.
- **No licensing, advertising, telemetry or remote calls**, except Google (Drive), GitHub (updates) and the connection service on www.ahoi.ro (`AHOIBACKUPS_CONNECT_URL`; only for connecting to Google and for new access tokens, never for backups or site data).
- **Google Drive is the only remote storage.** Never print the token or log the client secret.
- **Never revoke a token at Google**: that disconnects every site with the same client and Google account. Disconnecting only forgets the token.
- **Native WordPress admin design**: core `.wrap`, nav tabs, form tables, notices, buttons and dialogs. `assets/css/ahoibackups-admin.css` contains only what core does not provide.
- **Commits**: the only author is Stefan (git identity `istefan`). Do not add `Co-Authored-By` or any other attribution line to commits or pull requests.
- Commit and push only when Stefan asks.

## Where things are

| Area | File |
| --- | --- |
| Bootstrap, constants, defaults, conflict guard with UpdraftPlus | `ahoibackups.php` |
| Menu, settings registration, capabilities | `options.php` |
| Scheduling, jobs, resumption, analysis of backups | `class-ahoibackups.php` |
| Creating the archives, retention | `backup.php` |
| Restoring | `restorer.php` |
| Admin page, AJAX handlers, tabs | `admin.php`, `includes/class-commands.php`, `includes/class-wpadmin-commands.php` |
| Templates of the tabs | `templates/wp-admin/` |
| Scripts | `includes/ahoi-admin-common.js`, `js/ahoi-admin-restore.js` |
| Google Drive | `methods/googledrive.php` (never edit the library in `includes/Google/`) |
| Connection service (a separate plugin, only for www.ahoi.ro) | `../ahoi-connect/` |
| Updates from GitHub releases | `includes/class-updater.php` |
| Translations: template, Romanian and the build scripts | `languages/`, `bin/` |
| Release workflow (tag `v*` → `ahoibackups.zip` release) | `.github/workflows/release.yml` |

## Translations

- Romanian lives in `languages/ahoibackups-ro_RO.po`, with the compiled `.mo` and `.l10n.php` next to it.
- After any change to visible strings, run in this order:
  1. `php bin/make-pot.php`
  2. `php bin/update-po.php`
  3. translate the empty strings in the `.po`
  4. `php bin/compile-translations.php`
- The scripts get their strings from PHP (the `ahoilion` object in `admin.php`).
- Show dates with `AhoiBackups::format_date()`: its formats are translatable.
- Romanian style, the same as WordPress core in Romanian: informal "tu", comma-below diacritics (ș, ț), plugin = modul, folder = director, restore = restaurează. "Backup" stays (backupul, backupuri).
- Never change placeholders (`%s`, `%1$s`) or HTML tags in a translation.

## Checks before committing

- `php -l` on every changed PHP file, `node --check` on every changed script.
- On https://wp.test: open every tab, save the settings, run "Backup Now", download, restore files and database, delete.
- The admin page must not add anything to `wp-content/debug.log`.
- Dump the database before testing a restore.
