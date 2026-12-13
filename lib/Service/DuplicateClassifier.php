<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Service;

/**
 * Decides what a candidate pair actually is.
 *
 * Categories (from the specification):
 *  1 exact file duplicate (same SHA-256)
 *  2 compressed/resized copy of the same shot
 *  3 metadata variant of the same shot
 *  4 edited version of the same shot
 *  5 similar but independent shot
 *  6 uncertain match
 *
 * Rule of thumb, enforced in code: a perceptual hash alone is never
 * enough for categories 1-4. Verification (SSIM, aspect ratio, metadata
 * agreement) must also pass, otherwise the pair degrades to
 * "uncertain" or "independent".
 */
final class DuplicateClassifier {
	public const EXACT = 'exact';
	public const COMPRESSED_COPY = 'compressed_copy';
	public const METADATA_VARIANT = 'metadata_variant';
	public const EDITED_VERSION = 'edited_version';
	public const INDEPENDENT = 'independent';
	public const UNCERTAIN = 'uncertain';

	/**
	 * @param array{phash64:string,phash256:string,dhash64:string,ahash64:string,color_hash:string} $hashA
	 * @param array{phash64:string,phash256:string,dhash64:string,ahash64:string,color_hash:string} $hashB
	 * @param ?float $ssim SSIM at 64x64, null when not computed yet
	 * @return array{category:string, confidence:float, phash_distance:int, dhash_distance:int, ahash_distance:int, reasons:string[]}
	 */
	public function classify(
		ImageMetadata $a,
		ImageMetadata $b,
		array $hashA,
		array $hashB,
		?float $ssim,
		DetectionConfig $config,
	): array {
		$phashD = PerceptualHash::hamming($hashA['phash64'], $hashB['phash64']);
		$phash256D = PerceptualHash::hamming($hashA['phash256'], $hashB['phash256']);
		$dhashD = PerceptualHash::hamming($hashA['dhash64'], $hashB['dhash64']);
		$ahashD = PerceptualHash::hamming($hashA['ahash64'], $hashB['ahash64']);
		$colorSim = PerceptualHash::similarity($hashA['color_hash'], $hashB['color_hash']);

		$reasons = [];

		// 1) Byte-exact duplicate.
		if ($a->sha256 !== null && $b->sha256 !== null && hash_equals($a->sha256, $b->sha256)) {
			return [
				'category' => self::EXACT,
				'confidence' => 1.0,
				'phash_distance' => $phashD,
				'dhash_distance' => $dhashD,
				'ahash_distance' => $ahashD,
				'reasons' => ['identical_sha256'],
			];
		}

		// Same ImageUniqueID + strong hash agreement: same source shot.
		$sameUniqueId = $a->imageUniqueId !== null && $b->imageUniqueId !== null
			&& $a->imageUniqueId === $b->imageUniqueId;

		// Aspect ratio must agree for "same framing" copies. A crop or a
		// very different ratio points to an edited version, not a copy.
		$arA = $a->aspectRatio();
		$arB = $b->aspectRatio();
		$aspectOk = true;
		$aspectEdited = false;
		if ($arA !== null && $arB !== null && $arA > 0 && $arB > 0) {
			$relDiff = abs($arA - $arB) / max($arA, $arB);
			$aspectOk = $relDiff <= $config->aspectRatioTolerance;
			$aspectEdited = $relDiff > 0.10;
		}

		// Hash agreement levels.
		$phashStrong = $phashD <= $config->phashMaxDistance;
		$phashLikely = $phashD <= $config->phashLikelyMaxDistance;
		$dhashOk = $dhashD <= $config->dhashMaxDistance;
		$ahashOk = $ahashD <= $config->ahashMaxDistance;

		// Metadata agreement (capture time within 2 seconds with equal
		// precision, or identical unique id).
		$timeAgree = false;
		$timeConflict = false;
		if ($a->captureTime !== null && $b->captureTime !== null) {
			$delta = abs($a->captureTime - $b->captureTime);
			$timeAgree = $delta <= 2;
			$timeConflict = $delta > 120;
		}

		// Verification gate: SSIM is required for confident visual matches.
		$ssimOk = $ssim !== null && $ssim >= $config->ssimMinForDuplicate;
		$ssimHigh = $ssim !== null && $ssim >= $config->ssimMinForHighConfidence;

		// --- Decision tree ---
		if (!$phashLikely && !$sameUniqueId) {
			return $this->result(self::INDEPENDENT, 0.05, $phashD, $dhashD, $ahashD, ['phash_far']);
		}

		if ($aspectEdited && $phashLikely && !$sameUniqueId) {
			// Different framing: crop/edit of the same scene or a burst neighbor.
			$confidence = $ssim !== null ? max(0.0, $ssim * 0.6) : 0.3;
			return $this->result(self::EDITED_VERSION, $confidence, $phashD, $dhashD, $ahashD, ['aspect_ratio_differs']);
		}

		if ($phashStrong && $ssimOk && $aspectOk && ($dhashOk || $ahashOk)) {
			$confidence = 0.85 + (PerceptualHash::similarity($hashA['phash64'], $hashB['phash64']) * 0.10);
			if ($ssimHigh) {
				$confidence += 0.03;
			}
			if ($phash256D <= 20) {
				$confidence += 0.02;
			}
			$confidence = min(0.99, $confidence);
			$reasons[] = 'phash_strong';
			$reasons[] = 'ssim_ok';

			// Metadata variant: same pixels, different metadata richness.
			$metaDiffers = $a->cameraMetadataScore() !== $b->cameraMetadataScore()
				|| $a->hasGps() !== $b->hasGps()
				|| ($a->captureTime !== null) !== ($b->captureTime !== null);
			$sizeDiffers = $a->size !== $b->size && min($a->size, $b->size) > 0
				&& (max($a->size, $b->size) / max(1, min($a->size, $b->size))) > 1.5;
			if ($metaDiffers && !$sizeDiffers && $timeAgree) {
				return $this->result(self::METADATA_VARIANT, $confidence, $phashD, $dhashD, $ahashD, array_merge($reasons, ['metadata_differs']));
			}
			return $this->result(self::COMPRESSED_COPY, $confidence, $phashD, $dhashD, $ahashD, $reasons);
		}

		if ($sameUniqueId && ($phashLikely || $ssimOk)) {
			$confidence = $ssim !== null ? 0.55 + $ssim * 0.35 : 0.7;
			return $this->result(self::COMPRESSED_COPY, min(0.95, $confidence), $phashD, $dhashD, $ahashD, ['same_image_unique_id']);
		}

		// Burst / near-identical scenes: hashes close, but metadata says
		// different capture moments and SSIM is not convincing. Never
		// call these deletable duplicates.
		if ($timeConflict && $ssim !== null && $ssim < $config->ssimMinForDuplicate) {
			return $this->result(self::INDEPENDENT, 0.15, $phashD, $dhashD, $ahashD, ['capture_time_conflict', 'ssim_low']);
		}

		if ($phashLikely && $ssim !== null && $ssim < $config->ssimMinForDuplicate) {
			return $this->result(self::INDEPENDENT, 0.10, $phashD, $dhashD, $ahashD, ['ssim_low']);
		}

		// Everything else is a hint, not a result.
		$confidence = 0.3;
		if ($phashLikely) {
			$confidence += 0.1;
		}
		if ($dhashOk) {
			$reasons[] = 'dhash_ok';
		}
		if ($ahashOk) {
			$reasons[] = 'ahash_ok';
		}
		if ($colorSim > 0.8) {
			$reasons[] = 'color_similar';
			$confidence += 0.05;
		}
		if ($ssim === null) {
			$reasons[] = 'ssim_missing';
		}
		$reasons[] = 'uncertain';

		return $this->result(self::UNCERTAIN, min(0.6, $confidence), $phashD, $dhashD, $ahashD, $reasons);
	}

	/** @return array{category:string, confidence:float, phash_distance:int, dhash_distance:int, ahash_distance:int, reasons:string[]} */
	private function result(string $category, float $confidence, int $phashD, int $dhashD, int $ahashD, array $reasons): array {
		return [
			'category' => $category,
			'confidence' => max(0.0, min(1.0, $confidence)),
			'phash_distance' => $phashD,
			'dhash_distance' => $dhashD,
			'ahash_distance' => $ahashD,
			'reasons' => $reasons,
		];
	}

	/** True for categories the user may clean up (after policy checks). */
	public static function isCleanableCategory(string $category): bool {
		return in_array($category, [self::EXACT, self::COMPRESSED_COPY, self::METADATA_VARIANT], true);
	}
}
