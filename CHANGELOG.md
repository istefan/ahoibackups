# Changelog

All notable changes to Ahoi Backups are listed here. Versions follow [Semantic Versioning](https://semver.org/).

## 1.1.0

- Google Drive is connected with one click, through www.ahoi.ro. Your own Google Cloud client is now optional.
- The plugin checks that the permission for Google Drive was given, and explains what to do if it was not.
- Disconnecting or reconnecting a site no longer disconnects other sites which use the same Google account.
- Only the permission for Google Drive is requested.

## 1.0.2

- Fixed a fatal error when connecting to Google Drive (class "Ahoi_Google_Config" not found).
- Added a step-by-step guide for connecting Google Drive to the Settings tab.

## 1.0.1

- Added the Romanian translation, and the template for other languages.
- Dates are shown in the language of the site.

## 1.0.0

First release of Ahoi Backups, a GPL fork of UpdraftPlus 1.26.17.

- Renamed and rebranded the plugin as Ahoi Backups. Logos, advertising, and requests for reviews are removed.
- Moved the page to Settings > Ahoi Backups, and rebuilt it in the native WordPress design.
- Google Drive is the only remote storage. It connects directly to Google with your own OAuth client.
- New installations back up every week and keep the last 2 backups, in `wp-content/ahoi-backups`.
- The retention limits also apply when backups are only stored on the web server.
- Updates come from the GitHub releases of this repository.
- Removed licensing, add-ons, migration and cloning, encryption, incremental backups, the other remote storages, remote control of the site, and remote messages.
- An About tab replaces the help pages.
- Kept the option names and the backup format of UpdraftPlus. Ahoi Backups does not start while UpdraftPlus is active.
