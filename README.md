# Smart Duplicates for Nextcloud

Intelligent detection, management and cleanup of image duplicates — even when name, format, size or metadata differ (for example after sending photos through WhatsApp).

**App ID:** `smart_duplicates` · **License:** AGPL-3.0-or-later · **Target:** Nextcloud 34+ (set to 34–36 in `info.xml`)

## Principle

> Information and image quality come before disk space. Nothing is deleted automatically.

The app works in stages:

1. **Exact** — SHA-256 (byte exact, reuses Nextcloud's stored checksum when present).
2. **Visual** — pHash (64/256 bit), dHash, aHash, colour hash. Hamming distance.
3. **Verification** — SSIM, aspect ratio and metadata comparison for candidates only.
4. **Classification** — exact / compressed copy / metadata variant / edited version / independent / uncertain.

An identical pHash alone is never proof and never triggers a deletion.

## Originality recommendation

Every version gets a traceable score (camera metadata 25 %, capture time 20 %, resolution 20 %, quality 15 %, GPS 10 %, format 5 %, origin 5 % — configurable). The UI explains the recommendation in words.

## Safety

- Default: analyse and recommend, never delete automatically.
- Deletion always goes through the trash bin (Nextcloud Files API), with a re-check right before (race guard), last-copy protection, RAW/live photo protection, protected folders and share checks.
- Audit log for scans, decisions, cleanups and metadata merges.
- Fully local — no external AI services.

## Installation

See [docs/INSTALLATION.md](docs/INSTALLATION.md) · Usage: [docs/USER_GUIDE.md](docs/USER_GUIDE.md) · Administration: [docs/ADMIN_GUIDE.md](docs/ADMIN_GUIDE.md) · Architecture: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) · Algorithms: [docs/ALGORITHMS.md](docs/ALGORITHMS.md) · Privacy: [docs/PRIVACY.md](docs/PRIVACY.md) · Performance: [docs/PERFORMANCE.md](docs/PERFORMANCE.md) · API: [docs/API.md](docs/API.md)

## Development

```bash
composer install
npm ci --legacy-peer-deps   # or npm install
npm run build
vendor/bin/phpunit
npm test
```

Not implemented / clearly marked: see `docs/ARCHITECTURE.md` (among others XMP sidecar writing, Files/Photos actions as context menu, GPU acceleration).
