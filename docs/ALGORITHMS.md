# Detection algorithms

## Stage 1 — Exact
SHA-256 over the original bytes (streaming, in chunks). If Nextcloud already stored a `SHA256:` checksum (`File::getChecksum()`), it is reused — no unnecessary second read of large files.

## Stage 2 — Visual
All hashes are computed from a small decoded version (64×64, EXIF oriented through Imagick `autoOrient()` when available):

- **pHash-64**: 32×32 DCT, 8×8 low frequencies, bit = coefficient > median (DC excluded). Robust against JPEG/WhatsApp compression, resizing and format changes. Primary hash.
- **pHash-256**: 64×64 DCT, 16×16. Verifies close candidates.
- **dHash-64**: 9×8, bit = pixel brighter than the right neighbour. Very fast, supporting.
- **aHash-64**: 8×8 against the mean. Cheap extra signal.
- **Colour hash**: 4×4 grid, hue bucket (12 = achromatic). Weak extra signal only.

Distance = Hamming distance (popcount). Default thresholds: pHash ≤5 “same”, ≤10 “likely” (configurable).

## Stage 3 — Verification (candidates only)
SSIM (global, 64×64, greyscale) plus normalised MSE; aspect ratio (2 % tolerance for “same composition”, >10 % difference ⇒ edited version/suspected crop); capture time agreement (≤2 s), `ImageUniqueID`, camera metadata. Burst shots (same look, different capture time, SSIM not convincing) are classified as independent.

## Stage 4 — Classification (`DuplicateClassifier`)
- `exact`: same SHA-256 (confidence 1.0).
- `compressed_copy`: strong pHash + SSIM ≥ threshold + aspect ratio ok + dHash/aHash ok.
- `metadata_variant`: as above, but metadata richness differs, file sizes are similar, capture time equal.
- `edited_version`: composition clearly different (crop) with otherwise similar content.
- `independent`: far pHash, or low SSIM, or capture time conflict without SSIM proof.
- `uncertain`: the rest — always a hint only, never deletable.

## Multi-index hashing
pHash-64 is split into 4×16-bit parts. Pairs with distance ≤3 always share one identical part; in addition, 1-bit variants per part are enumerated. Buckets are indexed in SQL (`phash_part0..3`) and in memory (`MultiIndexHashing`). A final Hamming check always follows.

## Originality (`OriginalityScorer`)
Weighted sum (default): camera metadata 25 %, plausible capture time 20 % (time zone/precision/plausibility, earliest date = small bonus), resolution relative to the group 20 %, image quality 15 % (detail variance or bits/pixel as fallback), GPS 10 %, format 5 %, file name/origin 5 %. RAW always wins within its group. Upscaled files do not win automatically (quality + metadata count). Every score provides reasons for the UI.

## Metadata (`MetadataExtractor`)
EXIF (DateTimeOriginal/SubSecTimeOriginal/OffsetTimeOriginal, CreateDate, ModifyDate kept separate), Make/Model/Lens, exposure/ISO/F-number/focal length, GPS (rational pairs, N/S/E/W), orientation, ImageUniqueID, software; XMP from the file header (dc:title/description/subject, CreateDate); IPTC through `iptcparse()` when present. Missing ≠ contradictory.

## Preview Generator extension (proposal)
A public consumer API (“return a decoded 256×256 raster version for file X”) would save apps like this one the second decoding. Until then the app uses `OCP\IPreview` and falls back to GD/Imagick.

## Formats
JPEG, PNG, WebP, HEIC/HEIF, AVIF, TIFF, GIF, BMP and RAW MIME types, as far as the server can decode a preview. Decompression guard: files above 100 megapixels are rejected before decoding. Animated images are hashed through the first frame preview and marked as GIF in the UI; live photos/RAW+JPEG pairs are protected by the cleanup policy.
