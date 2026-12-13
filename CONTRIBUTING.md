# Contributing

Welcome! Please follow the steps below.

## Development

```bash
composer install
npm install           # (on peer conflicts: npm install --legacy-peer-deps)
npm run build
vendor/bin/phpunit    # PHP unit tests (detection core, without Nextcloud)
npm test              # frontend tests (Vitest)
npm run lint          # ESLint
npx vue-tsc --noEmit  # TypeScript check
```

## Rules

- PHP ≥ 8.2, `declare(strict_types=1)`, SPDX header (AGPL-3.0-or-later) in every file.
- The detection core in `lib/Service` stays free of Nextcloud dependencies so it can be tested without a server. New algorithms get unit tests with synthetic images (`tests/unit/Helper/ImageFactory.php`).
- Do not change Nextcloud core files; use public `OCP` APIs only (verify them in `lib/public` or the developer documentation before use).
- Never add delete logic that bypasses `CleanupPolicy`.
- New UI texts use `t('smart_duplicates', '…')` from `@nextcloud/l10n`. Keep the German and English translations in sync (`l10n/de.json`, `l10n/en.json`). All documentation and code comments are in English.
- Before a pull request: `composer lint`, `vendor/bin/phpunit`, `npm test` and `npm run build` must be green.

## Release (for the app store)

1. Increase the version in `appinfo/info.xml` and `package.json`, update `CHANGELOG.md`.
2. Run `npm run build` and `composer install --no-dev`.
3. Create a signed tarball (`occ app:sign` / app store packaging) and submit it to the app store.
