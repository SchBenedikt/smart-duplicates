# API documentation

Base: `/apps/smart_duplicates/api/...` (Nextcloud session and CSRF token required; `axios` from `@nextcloud/axios` sends it automatically).

## User (owner-checked)

| Method | Path | Description |
|---|---|---|
| GET | `/api/dashboard` | Counters, reclaimable space, last scan |
| GET/POST | `/api/scan/status`, `/api/scan/start`, `/pause`, `/resume` | Scan control |
| GET | `/api/groups?category=&state=&search=&limit=&offset=` | Group list (paginated) |
| GET | `/api/groups/{id}` | Group with all members |
| POST | `/api/groups/{id}/ignore`, `/keep-all`, `/report` | Set the state |
| POST | `/api/groups/{id}/recommended` `{imageId}` | Change the recommendation |
| POST | `/api/cleanup`, `/api/cleanup/dry-run` `{groupId, imageIds[], confirm, dryRun}` | Cleanup through the cleanup policy (trash bin) |
| POST | `/api/groups/{id}/merge-metadata` `{apply}` | Merge plan / apply |
| GET | `/api/images/{imageId}/preview` | Preview (owner/share checked) |
| GET/POST | `/api/settings/user` | User settings |
| GET/POST/DELETE | `/api/protected-folders[/{id}]` | Protected folders |
| POST | `/api/decisions/{id}/undo` | Undo a decision (re-open the group) |

## Administration (administrators only)

| Method | Path | Description |
|---|---|---|
| GET/POST | `/api/admin/config` | Read/save the whole `DetectionConfig` |
| POST | `/api/admin/reset-index` `{userId, confirm:true}` | Delete one user's index (never files) |

## OCC

`smart_duplicates:scan|status|analyze|verify|pause|resume|cleanup (|reset-index)` — destructive variants require `--yes`, `cleanup` supports `--dry-run`.
