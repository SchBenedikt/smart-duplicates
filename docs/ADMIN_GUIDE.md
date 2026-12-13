# Administration guide

Settings under **Settings → Administration → Smart Duplicates**:

- Background processing on/off, start/pause/resume a scan, full re-index (an index reset deletes index rows only, never files)
- Parallelism, batch size, max seconds per job
- Thresholds (pHash/dHash/aHash, SSIM, minimum confidence for cleanup)
- Originality weights (normalised automatically)
- Protected folders (per user through the API/UI)
- Cross-user detection (mode: own files only / + shares / opt-in group / admin analysis)
- Automation: 0 analyse only · 1 detect and recommend (default) · 2 clean exact duplicates by rule · 3 clean visual duplicates by rule — plus a dry-run switch
- Preview Generator integration: “Use previews” on/off (optional, no hard dependency)
- Metadata merging on/off

## OCC commands

```bash
occ smart_duplicates:scan --user=alice
occ smart_duplicates:status
occ smart_duplicates:analyze --user=alice
occ smart_duplicates:verify --user=alice
occ smart_duplicates:pause
occ smart_duplicates:resume
occ smart_duplicates:cleanup --user=alice --dry-run   # or --yes
occ smart_duplicates:reset-index --user=alice --yes
```

Destructive commands require `--yes`; `cleanup` supports `--dry-run`.

## Requirements
PHP ≥ 8.2 with GD (Imagick recommended for HEIC/EXIF orientation), exif; Node 20+ to build the frontend. Database: SQLite (small), MariaDB/MySQL or PostgreSQL as supported by Nextcloud.
