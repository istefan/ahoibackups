# Ahoi Backups

Ahoi Backups is a backup and restore plugin for WordPress. It backs up your files and your database on a schedule, stores the backups on your server and in your Google Drive, and restores them with a few clicks.

Ahoi Backups is a fork of [UpdraftPlus](https://wordpress.org/plugins/updraftplus/) 1.26.17, released under the GPL. It is not affiliated with, or endorsed by, the authors of UpdraftPlus.

- **Author:** [Stefan Iftimie](https://www.ahoi.ro/)
- **License:** GPL-3.0-or-later (see `gpl-3.0.txt`)
- **Requires:** WordPress 6.5 or later, PHP 7.4 or later

## What is different from UpdraftPlus

- Google Drive is the only remote storage.
- New installations back up every week and keep the last 2 backups.
- No license key, no add-ons, no advertising and no remote messages.
- No migration or cloning, no encrypted backups, no incremental backups.
- The page is under **Settings > Ahoi Backups** and follows the native WordPress design.
- Updates come from the [GitHub releases](https://github.com/istefan/ahoibackups/releases) of this repository.

## Installation

1. Download `ahoibackups.zip` from the [latest release](https://github.com/istefan/ahoibackups/releases/latest).
2. In WordPress, go to **Plugins > Add New Plugin > Upload Plugin** and choose the file.
3. Activate the plugin and open **Settings > Ahoi Backups**.

Backups are created in `wp-content/ahoi-backups`. You can change the directory in the advanced settings.

## Connecting Google Drive

Press **Connect to Google Drive** in **Settings > Ahoi Backups > Settings**, confirm the name of your site, choose your Google account and give the permission.

The connection is made through the service on [www.ahoi.ro](https://www.ahoi.ro/) (the Ahoi Connect plugin), because the shared Google client has a secret which cannot be part of a public plugin. Before each upload, download or deletion, your site asks this service for a new access token. The service passes on the tokens, does not keep them after the connection is made, and never receives your backups. If it is not available, backups are still created on your server, and the upload is tried again later.

Sites which are connected to the same Google account can see each other's backups in Google Drive. Use a separate account for each owner.

### With your own Google Cloud project

If you do not want to depend on the service, enter an OAuth client of your own under **Use your own Google Cloud project**. The plugin contains a step-by-step guide. Google then only accepts sites with a public domain name which use https. To use another installation of the service, define `AHOIBACKUPS_CONNECT_URL` in `wp-config.php`.

The plugin asks for the `drive.file` permission: it only sees the files which it has created itself.

## Moving from UpdraftPlus

Ahoi Backups uses the option names and the backup format of UpdraftPlus, so your settings and the list of your backups carry over. Encrypted backups cannot be restored, and Google Drive has to be connected again.

1. Deactivate UpdraftPlus. Do not delete its settings.
2. Install and activate Ahoi Backups.

Ahoi Backups does not start while UpdraftPlus is active.

## Releasing a new version

1. Change `Version:` and `AHOIBACKUPS_VERSION` in `ahoibackups.php`, and add the changes to `CHANGELOG.md`.
2. Push a tag with the same version, such as `v1.0.1`. The workflow builds `ahoibackups.zip` and publishes the release.
