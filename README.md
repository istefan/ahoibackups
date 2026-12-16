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

The plugin talks to Google directly, with your own OAuth client. Nothing passes through another server.

1. In the [Google Cloud console](https://console.cloud.google.com/), create a project and turn on the **Google Drive API**.
2. Set up the OAuth consent screen and publish the app ("In production"). While it is in testing, Google ends the connection after 7 days.
3. Create an OAuth client ID of the type **Web application**. Add the redirect URI shown in **Settings > Ahoi Backups > Settings**.
4. Copy the client ID and the client secret into the plugin, save, and press **Connect to Google Drive**.

Google only accepts sites with a public domain name which use https, so this does not work on a local site such as `example.test`. The same client can be used for several sites: add the redirect URI of each one.

The plugin asks for the `drive.file` permission: it only sees the files which it has created itself.

## Moving from UpdraftPlus

Ahoi Backups uses the option names and the backup format of UpdraftPlus, so your settings and the list of your backups carry over. Encrypted backups cannot be restored, and Google Drive has to be connected again with your own client.

1. Deactivate UpdraftPlus. Do not delete its settings.
2. Install and activate Ahoi Backups.

Ahoi Backups does not start while UpdraftPlus is active.

## Releasing a new version

1. Change `Version:` and `AHOIBACKUPS_VERSION` in `ahoibackups.php`, and add the changes to `CHANGELOG.md`.
2. Push a tag with the same version, such as `v1.0.1`. The workflow builds `ahoibackups.zip` and publishes the release.
