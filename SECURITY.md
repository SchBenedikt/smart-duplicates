# Security

Please report security issues **not** in public. Send them to the maintainers (GitHub Security Advisories or the contact form listed in the repository). We usually answer within 7 days.

## Protections in this app

- By default nothing is deleted automatically (automation level 1: detect and recommend).
- Every cleanup passes `CleanupPolicy`, is verified again right before (mtime/size/owner) and only moves files to the trash bin.
- Protected folders, RAW/live photo protection, last-copy protection, share checks.
- All endpoints are owner-checked; admin endpoints require administrator rights. CSRF protection through `@nextcloud/axios`.
- Decompression guard: images above 100 megapixels are not decoded.
- A perceptual hash alone never triggers a deletion.
