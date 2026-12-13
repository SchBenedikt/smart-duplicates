# Privacy concept

- **Everything stays local**: images, hashes and metadata are processed only on the Nextcloud server. No data is sent to external AI services or third parties.
- **What is stored**: per image the file name/path (visible to the owner only), size, timestamps, SHA-256, binary perceptual hashes, camera/GPS metadata as JSON, quality and originality scores. Never the image content itself.
- **Cross-user**: the default mode `own_only` sees own files only. The share mode respects Nextcloud shares; the group mode requires an explicit opt-in; admin analysis mode is for administrators only. The mere existence of private images of other users is not revealed (foreign groups/images return 404 or access only through visible shares). No deletion or metadata change on foreign files without permission and consent.
- **GPS**: stored only in the own index and shown in the detail view to the owner or a share recipient. For the recommendation GPS counts as one criterion among several.
- **Audit log**: records user, action, subject and details (scan, decisions, cleanup, merge, admin actions) — no image data.
- **Deletion**: through the trash bin only; index rows are removed on deletion. An index reset (`occ smart_duplicates:reset-index --yes`) removes all index data of one user without touching files.
