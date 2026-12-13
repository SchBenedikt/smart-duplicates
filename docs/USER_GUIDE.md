# User guide

## Overview
The app shows a dashboard (analysed/pending/skipped images, duplicate groups, exact vs. visual, reclaimable space, scan progress with speed and time left, errors, last scan) and the duplicate groups with preview images, recommendation, safety, space saved, owner, locations and category. Filters, search, sorting (by confidence) and pagination are available.

## Comparing groups
“Compare” opens the detail view with several versions side by side: preview (with synchronised zoom), file name, size, resolution, format, capture time, camera, GPS, metadata, quality, originality score, visual similarity and a reason for the recommendation (“This file is recommended because …”). Differences are highlighted; the recommended version is marked.

## Actions
- Keep the recommended version / choose another one (“Keep this one”)
- Keep all versions, ignore the group, report a false match
- Move selected files to the trash bin (with confirmation; protected files are skipped and listed with a reason)
- Merge metadata (view the plan first, conflicts are never overwritten automatically)
- Undo decisions (re-open the group; restore from trash through Nextcloud Files)
- Set protected folders (API/UI settings)

## Important
Trashed files go to the Nextcloud trash bin and can be restored there. RAW files, live photo pairs and the last copy are never deleted.
