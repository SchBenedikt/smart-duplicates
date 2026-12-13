<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Service;

/**
 * Safety policy for every destructive action.
 *
 * This is the last line of defense: even if a group was classified as a
 * duplicate, a file is only moved to the trash bin when ALL checks pass:
 * - category is cleanable (exact / compressed copy / metadata variant)
 * - confidence >= configured minimum
 * - the file is not the last remaining copy
 * - the file is not RAW / live-photo / protected
 * - the file is not inside a protected folder
 * - the file was re-verified right before deletion (hash still matches,
 *   mtime/size unchanged, still exists and owned by the same user)
 * - a human confirmed, unless an explicit automation rule allows it
 *
 * A perceptual hash alone can therefore never trigger a deletion.
 */
final class CleanupPolicy {
	/**
	 * @param array<string, mixed> $ctx Context with keys:
	 *   category, confidence, is_recommended, is_last_copy, is_raw,
	 *   is_live_photo_partner, is_protected, file_names_in_group,
	 *   automation_level, dry_run, user_confirmed, re_verified
	 */
	public function evaluate(array $ctx, DetectionConfig $config): array {
		$reasons = [];
		$allowed = true;

		if (!DuplicateClassifier::isCleanableCategory((string)($ctx['category'] ?? ''))) {
			$allowed = false;
			$reasons[] = 'category_not_cleanable';
		}
		if ((float)($ctx['confidence'] ?? 0.0) < $config->minConfidenceForCleanup) {
			$allowed = false;
			$reasons[] = 'confidence_too_low';
		}
		if (!empty($ctx['is_recommended'])) {
			$allowed = false;
			$reasons[] = 'is_recommended_original';
		}
		if (!empty($ctx['is_last_copy'])) {
			$allowed = false;
			$reasons[] = 'last_remaining_copy';
		}
		if (!empty($ctx['is_raw'])) {
			$allowed = false;
			$reasons[] = 'raw_file_protected';
		}
		if (!empty($ctx['is_live_photo_partner'])) {
			$allowed = false;
			$reasons[] = 'live_photo_partner_protected';
		}
		if (!empty($ctx['is_protected'])) {
			$allowed = false;
			$reasons[] = 'protected_folder_or_file';
		}
		if (empty($ctx['re_verified'])) {
			$allowed = false;
			$reasons[] = 'not_reverified';
		}

		$category = (string)($ctx['category'] ?? '');
		$automationAllows = match ((int)($ctx['automation_level'] ?? $config->automationLevel)) {
			DetectionConfig::AUTOMATION_LEVEL_CLEAN_EXACT => $category === DuplicateClassifier::EXACT,
			DetectionConfig::AUTOMATION_LEVEL_CLEAN_VISUAL => in_array($category, [DuplicateClassifier::EXACT, DuplicateClassifier::COMPRESSED_COPY, DuplicateClassifier::METADATA_VARIANT], true),
			default => false,
		};
		$confirmed = !empty($ctx['user_confirmed']);
		if (!$confirmed && !$automationAllows) {
			$allowed = false;
			$reasons[] = 'needs_user_confirmation';
		}

		return [
			'allowed' => $allowed,
			'dry_run' => $allowed && (!empty($ctx['dry_run']) || !empty($config->dryRun) && !$confirmed),
			'reasons' => $reasons,
			'automation_allows' => $automationAllows,
		];
	}

	/**
	 * True when a filename hints at a RAW+JPEG pair or live photo pair
	 * that must be kept together. Pairs share the base name with
	 * different extensions (.heic/.mov, .cr2/.jpg, .dng/.jpg).
	 *
	 * @param string[] $groupNames
	 */
	public static function isLivePhotoPartner(string $name, array $groupNames): bool {
		$base = pathinfo($name, PATHINFO_FILENAME);
		$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
		if (in_array($ext, ['mov', 'mp4', 'm4v'], true)) {
			// Video sidecar of a live photo.
			foreach ($groupNames as $other) {
				if (pathinfo($other, PATHINFO_FILENAME) === $base
					&& in_array(strtolower(pathinfo($other, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'heic', 'heif'], true)) {
					return true;
				}
			}
		}
		if (in_array($ext, ['heic', 'heif', 'jpg', 'jpeg'], true)) {
			foreach ($groupNames as $other) {
				if (pathinfo($other, PATHINFO_FILENAME) === $base
					&& in_array(strtolower(pathinfo($other, PATHINFO_EXTENSION)), ['mov', 'mp4'], true)) {
					return true;
				}
			}
		}
		// RAW + JPEG pair with identical base name.
		$rawExts = ['cr2', 'nef', 'arw', 'dng', 'orf', 'rw2'];
		if (in_array($ext, $rawExts, true)) {
			foreach ($groupNames as $other) {
				if (pathinfo($other, PATHINFO_FILENAME) === $base
					&& in_array(strtolower(pathinfo($other, PATHINFO_EXTENSION)), ['jpg', 'jpeg'], true)) {
					return true;
				}
			}
		}
		return false;
	}
}
