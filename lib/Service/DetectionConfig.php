<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Service;

/**
 * All thresholds and weights in one place.
 *
 * Pure value object on purpose: the whole detection core can be unit
 * tested without a running Nextcloud instance. The admin settings and
 * the OCC commands only read/write these values.
 */
final class DetectionConfig {
	public const MODE_OWN_ONLY = 'own_only';
	public const MODE_OWN_AND_SHARED = 'own_and_shared';
	public const MODE_GROUP_OPTIN = 'group_optin';
	public const MODE_ADMIN_ANALYSIS = 'admin_analysis';

	public const AUTOMATION_LEVEL_ANALYZE_ONLY = 0;   // only analyse
	public const AUTOMATION_LEVEL_RECOMMEND = 1;      // detect + recommend (default)
	public const AUTOMATION_LEVEL_CLEAN_EXACT = 2;    // clean exact duplicates by rule
	public const AUTOMATION_LEVEL_CLEAN_VISUAL = 3;   // clean visual duplicates by rule

	/** @var string[] Image mime types this app knows how to hash. */
	public const SUPPORTED_MIMES = [
		'image/jpeg',
		'image/png',
		'image/webp',
		'image/heic',
		'image/heif',
		'image/avif',
		'image/tiff',
		'image/gif',
		'image/bmp',
		// Common RAW mime variants; hashing works only if the server can decode the preview.
		'image/x-canon-cr2',
		'image/x-nikon-nef',
		'image/x-sony-arw',
		'image/x-adobe-dng',
		'image/dng',
	];

	public function __construct(
		// --- pHash / dHash distances (Hamming) ---
		// pHash 64 bit: <=5 same image, 6..10 likely, >10 different (common practice).
		public readonly int $phashMaxDistance = 5,
		public readonly int $phashLikelyMaxDistance = 10,
		public readonly int $dhashMaxDistance = 5,
		public readonly int $ahashMaxDistance = 6,
		// --- verification ---
		public readonly float $ssimMinForDuplicate = 0.85,
		public readonly float $ssimMinForHighConfidence = 0.95,
		// --- aspect ratio tolerance for "same framing" (relative difference) ---
		public readonly float $aspectRatioTolerance = 0.02,
		// --- confidence needed before a group is shown as "safe to clean" ---
		public readonly float $minConfidenceForCleanup = 0.90,
		// --- automation (0..3, see constants above). Default: never delete. ---
		public readonly int $automationLevel = self::AUTOMATION_LEVEL_RECOMMEND,
		public readonly bool $dryRun = true,
		// --- cross-user mode (see DetectionConfig::MODE_*) ---
		public readonly string $crossUserMode = self::MODE_OWN_ONLY,
		// --- worker tuning ---
		public readonly int $batchSize = 200,
		public readonly int $parallelism = 1,
		public readonly int $maxJobSeconds = 240,
		public readonly bool $backgroundEnabled = true,
		public readonly bool $usePreviews = true,
		public readonly bool $mergeMetadataEnabled = true,
		// --- originality weights (must sum to 1.0, validated on save) ---
		public readonly float $weightCameraMetadata = 0.25,
		public readonly float $weightCaptureTime = 0.20,
		public readonly float $weightResolutionDetail = 0.20,
		public readonly float $weightImageQuality = 0.15,
		public readonly float $weightGps = 0.10,
		public readonly float $weightOriginalFormat = 0.05,
		public readonly float $weightFilenameOrigin = 0.05,
	) {
	}

	/** @return array<string, mixed> */
	public function toArray(): array {
		return [
			'phash_max_distance' => $this->phashMaxDistance,
			'phash_likely_max_distance' => $this->phashLikelyMaxDistance,
			'dhash_max_distance' => $this->dhashMaxDistance,
			'ahash_max_distance' => $this->ahashMaxDistance,
			'ssim_min_for_duplicate' => $this->ssimMinForDuplicate,
			'ssim_min_for_high_confidence' => $this->ssimMinForHighConfidence,
			'aspect_ratio_tolerance' => $this->aspectRatioTolerance,
			'min_confidence_for_cleanup' => $this->minConfidenceForCleanup,
			'automation_level' => $this->automationLevel,
			'dry_run' => $this->dryRun,
			'cross_user_mode' => $this->crossUserMode,
			'batch_size' => $this->batchSize,
			'parallelism' => $this->parallelism,
			'max_job_seconds' => $this->maxJobSeconds,
			'background_enabled' => $this->backgroundEnabled,
			'use_previews' => $this->usePreviews,
			'merge_metadata_enabled' => $this->mergeMetadataEnabled,
			'weight_camera_metadata' => $this->weightCameraMetadata,
			'weight_capture_time' => $this->weightCaptureTime,
			'weight_resolution_detail' => $this->weightResolutionDetail,
			'weight_image_quality' => $this->weightImageQuality,
			'weight_gps' => $this->weightGps,
			'weight_original_format' => $this->weightOriginalFormat,
			'weight_filename_origin' => $this->weightFilenameOrigin,
		];
	}

	/**
	 * Build from a plain array (admin settings / OCC). Unknown keys are
	 * ignored, invalid weights are rejected.
	 *
	 * @param array<string, mixed> $data
	 */
	public static function fromArray(array $data): self {
		$weights = [
			'weightCameraMetadata' => self::num($data['weight_camera_metadata'] ?? 0.25),
			'weightCaptureTime' => self::num($data['weight_capture_time'] ?? 0.20),
			'weightResolutionDetail' => self::num($data['weight_resolution_detail'] ?? 0.20),
			'weightImageQuality' => self::num($data['weight_image_quality'] ?? 0.15),
			'weightGps' => self::num($data['weight_gps'] ?? 0.10),
			'weightOriginalFormat' => self::num($data['weight_original_format'] ?? 0.05),
			'weightFilenameOrigin' => self::num($data['weight_filename_origin'] ?? 0.05),
		];
		$sum = array_sum($weights);
		if ($sum <= 0.0) {
			throw new \InvalidArgumentException('Originality weights must sum to more than 0.');
		}
		if (abs($sum - 1.0) > 0.001) {
			foreach ($weights as $k => $v) {
				$weights[$k] = $v / $sum;
			}
		}

		return new self(
			phashMaxDistance: self::int($data['phash_max_distance'] ?? 5, 0, 64),
			phashLikelyMaxDistance: self::int($data['phash_likely_max_distance'] ?? 10, 0, 64),
			dhashMaxDistance: self::int($data['dhash_max_distance'] ?? 5, 0, 63),
			ahashMaxDistance: self::int($data['ahash_max_distance'] ?? 6, 0, 64),
			ssimMinForDuplicate: self::float($data['ssim_min_for_duplicate'] ?? 0.85, 0.0, 1.0),
			ssimMinForHighConfidence: self::float($data['ssim_min_for_high_confidence'] ?? 0.95, 0.0, 1.0),
			aspectRatioTolerance: self::float($data['aspect_ratio_tolerance'] ?? 0.02, 0.0, 0.5),
			minConfidenceForCleanup: self::float($data['min_confidence_for_cleanup'] ?? 0.90, 0.0, 1.0),
			automationLevel: self::int($data['automation_level'] ?? self::AUTOMATION_LEVEL_RECOMMEND, 0, 3),
			dryRun: self::bool($data['dry_run'] ?? true),
			crossUserMode: self::mode($data['cross_user_mode'] ?? self::MODE_OWN_ONLY),
			batchSize: self::int($data['batch_size'] ?? 200, 1, 5000),
			parallelism: self::int($data['parallelism'] ?? 1, 1, 16),
			maxJobSeconds: self::int($data['max_job_seconds'] ?? 240, 10, 3600),
			backgroundEnabled: self::bool($data['background_enabled'] ?? true),
			usePreviews: self::bool($data['use_previews'] ?? true),
			mergeMetadataEnabled: self::bool($data['merge_metadata_enabled'] ?? true),
			weightCameraMetadata: $weights['weightCameraMetadata'],
			weightCaptureTime: $weights['weightCaptureTime'],
			weightResolutionDetail: $weights['weightResolutionDetail'],
			weightImageQuality: $weights['weightImageQuality'],
			weightGps: $weights['weightGps'],
			weightOriginalFormat: $weights['weightOriginalFormat'],
			weightFilenameOrigin: $weights['weightFilenameOrigin'],
		);
	}

	private static function int(mixed $v, int $min, int $max): int {
		$i = is_numeric($v) ? (int)$v : $min;
		return max($min, min($max, $i));
	}

	private static function float(mixed $v, float $min, float $max): float {
		$f = is_numeric($v) ? (float)$v : $min;
		return max($min, min($max, $f));
	}

	private static function num(mixed $v): float {
		return is_numeric($v) ? (float)$v : 0.0;
	}

	private static function bool(mixed $v): bool {
		if (is_bool($v)) {
			return $v;
		}
		if (is_string($v)) {
			return in_array(strtolower($v), ['1', 'true', 'yes', 'on'], true);
		}
		return (bool)$v;
	}

	private static function mode(mixed $v): string {
		$allowed = [self::MODE_OWN_ONLY, self::MODE_OWN_AND_SHARED, self::MODE_GROUP_OPTIN, self::MODE_ADMIN_ANALYSIS];
		return is_string($v) && in_array($v, $allowed, true) ? $v : self::MODE_OWN_ONLY;
	}
}
