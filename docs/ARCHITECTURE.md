# Architecture

## Layers

- **Detection core** (`lib/Service`, no Nextcloud dependency, fully unit-testable): `PerceptualHash`, `StructuralSimilarity`, `DuplicateClassifier`, `OriginalityScorer`, `MetadataExtractor`/`ImageMetadata`, `MultiIndexHashing`, `CleanupPolicy`, `MetadataMergePlanner`, `DetectionConfig`.
- **Persistence** (`lib/Db`): QBMapper entities `ImageRecord`, `GroupRecord`, `GroupMember`, `UserSettingsRecord`, `ProtectedFolder`, `AuditLogRecord`. Migration in `lib/Migration/Version1000Date20261212000000.php` (portable types for SQLite/MariaDB/PostgreSQL).
- **Nextcloud integration**: `ImageAnalyzer` (preview through `OCP\IPreview` when active, otherwise GD/Imagick), `ScanService` (discovery through `searchByMime`, batches), `GroupBuilder` (SHA groups + MIH candidates + SSIM + union-find), `CleanupService` (Files API only, trash bin), `Cron\ScanJob`/`ReindexChangedJob` (`TimedJob`), `Listener\FileChangedListener` (node events), controllers/API, admin settings, OCC commands (`Symfony\Component\Console\Command`, as used in the local Nextcloud code).

## Database model

- `smartdup_images`: one index entry per file with binary hashes (8/32 bytes), pHash in 4×16-bit parts for MIH SQL lookups, `metadata_json`, status (`pending|indexed|skipped`).
- `smartdup_groups` / `smartdup_group_members`: category, confidence, recommendation, originality scores with reasons.
- `smartdup_user_settings`, `smartdup_protected_folders`, `smartdup_audit_log`.

## Key decisions

- **No O(n²) comparisons**: candidates come from equal SHA and MIH buckets (4 sub-hashes of 16 bits). Only candidates are verified with SSIM.
- **Previews preferred**: decoding through `IPreview::getPreview()` (256×256) — Preview Generator can create the files in advance, but the app does not depend on it. Preview Generator has no documented public consumer API, so the integration uses the stable core API `IPreview`. An extension proposal is in `docs/ALGORITHMS.md`.
- **No direct file system**: all changes through `OCP\Files\Node`; delete = `delete()` → trash bin app. No hard links or symlinks, no data directory access.
- **Cross-user**: the modes `own_only` (default), `own_and_shared`, `group_optin` and `admin_analysis` are enforced server-side. Without a share or opt-in the existence of foreign files is not revealed (404/FORBIDDEN, no names).

## Honestly not (fully) implemented

- **Writing XMP sidecars**: the merge plan currently stores additions as Nextcloud metadata in the target owner's user settings JSON and logs them. Writing real `.xmp` sidecars is planned as an extension (depends on write access to the original folder).
- **Files/Photos context actions**: stable public APIs for custom file context menus are not consistently available in the checked Nextcloud version; the app offers the actions in its own interface instead.
- **GPU/ML**: not implemented (deliberately: CPU/GD is enough, see PERFORMANCE.md).
- **WuHash**: not implemented (pHash-256 covers the verification role with less complexity).
- **Test with 1 million real entries**: the MIH test simulates bucket behaviour with 20k hashes plus a planted pair; a real million run needs a test Nextcloud instance.
