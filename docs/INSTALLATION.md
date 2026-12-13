# Installation

## From source (recommended for this version)

The app lives in the Nextcloud apps directory, for example:

```
/var/www/html/nextcloud/apps/smart_duplicates
```

1. Requirements: PHP 8.2+ with `gd`, `exif`, `hash`, `json` (Imagick recommended), Node 20+ and npm.
2. Dependencies and build:

```bash
cd apps/smart_duplicates
composer install --no-dev --optimize-autoloader
npm ci --legacy-peer-deps   # use npm install if the lock file does not match
npm run build
```

3. Enable the app:

```bash
occ app:enable smart_duplicates
occ smart_duplicates:status
```

4. Start the first scan (UI: “Check all images for duplicates”, or `occ smart_duplicates:scan --user=<uid>`). Background jobs run through the regular Nextcloud cron.

## Notes

- No changes to Nextcloud core files are needed.
- Uninstall: `occ app:disable smart_duplicates`; the `smartdup_*` tables can be removed manually afterwards.
- For the app store, the `js/` build artefacts must be signed and a release tarball must be created (see CONTRIBUTING.md).
