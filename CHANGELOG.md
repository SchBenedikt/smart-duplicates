# Changelog

## 0.1.0 — 2026-12-12

First working version of Smart Duplicates:

- Multi-stage duplicate detection (SHA-256 exact; pHash-64/256, dHash, aHash and colour hash visual; SSIM verification; classification into exact/compressed/metadata variant/edited/independent/uncertain)
- Multi-index hashing for efficient candidate lookup (no O(n²))
- EXIF/XMP/IPTC metadata extraction with separate timestamps (capture/digitised/modified/file system) and time zone normalisation
- Transparent originality scoring with reasons (configurable weights)
- Metadata merge planning (conflicts are reported and never overwritten silently)
- Incremental indexing, batched background jobs, file events, pause/resume, progress/ETA
- Safe cleanup through the Nextcloud trash bin with policy checks, dry run and audit log
- Dashboard, group list, detail comparison with synchronised zoom, admin settings
- OCC commands: scan, status, analyze, verify, pause, resume, cleanup, reset-index
- Cross-user modes with server-side checks (default: own files only)
- 44 PHPUnit tests + frontend tests (Vitest), PHP lint and production build green
- Documentation: README, installation, user and admin guides, architecture, algorithms, privacy, performance, API

Known limitations: see `docs/ARCHITECTURE.md` (among others XMP sidecar writing and Files context menus as later extensions).
