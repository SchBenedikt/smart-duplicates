<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Service;

/**
 * Normalized metadata of one image file.
 *
 * Capture time, digitization time, modification time and file-system
 * timestamps are kept strictly separate. The originality scorer uses
 * only the plausible capture time; conflicting values lower confidence
 * instead of being silently trusted.
 */
final class ImageMetadata {
	/** @param array<string, mixed> $raw Extra fields kept for the detail view. */
	public function __construct(
		public readonly ?int $fileId = null,
		public readonly string $ownerId = '',
		public readonly string $path = '',
		public readonly string $name = '',
		public readonly string $mimeType = '',
		public readonly int $size = 0,
		public readonly ?int $mtime = null,
		public readonly ?int $width = null,
		public readonly ?int $height = null,
		public readonly ?string $sha256 = null,
		public readonly ?int $captureTime = null,
		public readonly bool $captureTimeHasTimezone = false,
		public readonly ?int $captureTimePrecision = null, // 0=second,1=minute,2=hour,3=day
		public readonly ?int $digitizedTime = null,
		public readonly ?int $modifyTime = null,
		public readonly ?string $imageUniqueId = null,
		public readonly ?string $cameraMake = null,
		public readonly ?string $cameraModel = null,
		public readonly ?string $lensModel = null,
		public readonly ?string $software = null,
		public readonly ?float $exposureTime = null,
		public readonly ?int $iso = null,
		public readonly ?float $fNumber = null,
		public readonly ?float $focalLength = null,
		public readonly ?float $gpsLat = null,
		public readonly ?float $gpsLng = null,
		public readonly ?int $orientation = null,
		public readonly ?string $iccProfileName = null,
		public readonly ?string $description = null,
		public readonly ?string $title = null,
		/** @var string[] */
		public readonly array $keywords = [],
		public readonly array $raw = [],
	) {
	}

	/** Aspect ratio width/height, or null when unknown or degenerate. */
	public function aspectRatio(): ?float {
		if ($this->width === null || $this->height === null || $this->height === 0 || $this->width <= 0) {
			return null;
		}
		return $this->width / $this->height;
	}

	/** Megapixels of the stored raster, or 0 when unknown. */
	public function megapixels(): float {
		if ($this->width === null || $this->height === null) {
			return 0.0;
		}
		return ($this->width * $this->height) / 1_000_000.0;
	}

	public function hasCameraMetadata(): bool {
		return ($this->cameraMake !== null && $this->cameraMake !== '')
			|| ($this->cameraModel !== null && $this->cameraModel !== '')
			|| $this->exposureTime !== null
			|| $this->iso !== null
			|| $this->fNumber !== null;
	}

	/** Number of informative camera fields (0..7). */
	public function cameraMetadataScore(): int {
		$n = 0;
		foreach ([$this->cameraMake, $this->cameraModel, $this->lensModel] as $v) {
			if ($v !== null && $v !== '') {
				$n++;
			}
		}
		if ($this->exposureTime !== null) {
			$n++;
		}
		if ($this->iso !== null) {
			$n++;
		}
		if ($this->fNumber !== null) {
			$n++;
		}
		if ($this->focalLength !== null) {
			$n++;
		}
		return $n;
	}

	public function hasGps(): bool {
		return $this->gpsLat !== null && $this->gpsLng !== null;
	}

	/** True when RAW-like mime types that must be protected are used. */
	public function isRaw(): bool {
		return in_array($this->mimeType, [
			'image/x-canon-cr2', 'image/x-nikon-nef', 'image/x-sony-arw',
			'image/x-adobe-dng', 'image/dng',
		], true);
	}

	/** @return array<string, mixed> */
	public function toArray(): array {
		return [
			'file_id' => $this->fileId,
			'owner_id' => $this->ownerId,
			'path' => $this->path,
			'name' => $this->name,
			'mime_type' => $this->mimeType,
			'size' => $this->size,
			'mtime' => $this->mtime,
			'width' => $this->width,
			'height' => $this->height,
			'sha256' => $this->sha256,
			'capture_time' => $this->captureTime,
			'capture_time_has_timezone' => $this->captureTimeHasTimezone,
			'capture_time_precision' => $this->captureTimePrecision,
			'digitized_time' => $this->digitizedTime,
			'modify_time' => $this->modifyTime,
			'image_unique_id' => $this->imageUniqueId,
			'camera_make' => $this->cameraMake,
			'camera_model' => $this->cameraModel,
			'lens_model' => $this->lensModel,
			'software' => $this->software,
			'exposure_time' => $this->exposureTime,
			'iso' => $this->iso,
			'f_number' => $this->fNumber,
			'focal_length' => $this->focalLength,
			'gps_lat' => $this->gpsLat,
			'gps_lng' => $this->gpsLng,
			'orientation' => $this->orientation,
			'icc_profile_name' => $this->iccProfileName,
			'description' => $this->description,
			'title' => $this->title,
			'keywords' => $this->keywords,
			'is_raw' => $this->isRaw(),
			'megapixels' => $this->megapixels(),
		];
	}
}
