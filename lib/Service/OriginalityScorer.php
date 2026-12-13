<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Service;

/**
 * Transparent originality scoring.
 *
 * The score answers one question: "which file is most likely the
 * original, least processed version?" It deliberately does NOT look at
 * file size alone, because upscaled or re-saved files can be larger
 * than the true original. Each criterion is scored 0..1 and weighted
 * (defaults from the specification, configurable in DetectionConfig):
 *
 *  camera metadata 25% · capture time 20% · resolution/detail 20% ·
 *  image quality 15% · GPS 10% · original format 5% · filename/origin 5%
 *
 * Every score carries written reasons so the UI can explain the
 * recommendation to the user.
 */
final class OriginalityScorer {
	/**
	 * Quality estimate from compression artefacts: compares stored raster
	 * size with the detail actually present in a downscaled copy.
	 *
	 * A heavily compressed copy has flat blocks and low local variance;
	 * a pristine original keeps fine detail. We approximate with the
	 * variance of the 64x64 grayscale thumbnail relative to its mean.
	 */
	public function qualityEstimate(ImageData $img): float {
		$g = $img->resizedGray(64, 64);
		$sum = 0.0;
		$count = 0;
		foreach ($g as $row) {
			foreach ($row as $v) {
				$sum += $v;
				$count++;
			}
		}
		$mean = $count > 0 ? $sum / $count : 0.0;
		$var = 0.0;
		foreach ($g as $row) {
			foreach ($row as $v) {
				$var += ($v - $mean) * ($v - $mean);
			}
		}
		$var = $count > 0 ? $var / $count : 0.0;
		$std = sqrt($var);
		// Typical photos: std 0.08..0.25. Map softly to 0..1.
		return max(0.0, min(1.0, $std / 0.22));
	}

	/**
	 * Score one file against the group context.
	 *
	 * @param list<ImageMetadata> $group All versions of the same shot
	 * @param array<int, float> $qualityByFileId Optional precomputed quality per file id
	 * @return array{score:float, is_recommended:bool, reasons:string[], breakdown:array<string, float>}
	 */
	public function score(ImageMetadata $meta, array $group, DetectionConfig $config, array $qualityByFileId = [], ?ImageData $img = null): array {
		$breakdown = [
			'camera' => $this->cameraScore($meta),
			'capture_time' => $this->captureTimeScore($meta, $group),
			'resolution' => $this->resolutionScore($meta, $group),
			'quality' => $this->qualityScore($meta, $qualityByFileId, $img),
			'gps' => $meta->hasGps() ? 1.0 : 0.0,
			'format' => $this->formatScore($meta),
			'origin' => $this->originScore($meta),
		];

		$score = $breakdown['camera'] * $config->weightCameraMetadata
			+ $breakdown['capture_time'] * $config->weightCaptureTime
			+ $breakdown['resolution'] * $config->weightResolutionDetail
			+ $breakdown['quality'] * $config->weightImageQuality
			+ $breakdown['gps'] * $config->weightGps
			+ $breakdown['format'] * $config->weightOriginalFormat
			+ $breakdown['origin'] * $config->weightFilenameOrigin;

		$reasons = $this->reasons($meta, $breakdown, $group);

		return [
			'score' => max(0.0, min(1.0, $score)),
			'is_recommended' => false, // set by scoreGroup()
			'reasons' => $reasons,
			'breakdown' => $breakdown,
		];
	}

	/**
	 * Score a whole group and flag the winner.
	 *
	 * RAW files always win over derived versions of themselves when both
	 * are in the same group (a RAW+JPEG pair), regardless of the numeric
	 * score, because the RAW contains strictly more information.
	 *
	 * @param list<ImageMetadata> $group
	 * @param array<int, float> $qualityByFileId
	 * @return array<int, array{score:float,is_recommended:bool,reasons:string[],breakdown:array<string,float>}>
	 *         keyed by file id (or index when fileId is null)
	 */
	public function scoreGroup(array $group, DetectionConfig $config, array $qualityByFileId = [], ?array $imagesByFileId = null): array {
		$results = [];
		foreach ($group as $i => $meta) {
			$key = $meta->fileId ?? $i;
			$img = $imagesByFileId[$meta->fileId ?? -1] ?? null;
			$results[$key] = $this->score($meta, $group, $config, $qualityByFileId, $img);
		}

		$winner = null;
		$bestScore = -1.0;
		$hasRaw = false;
		foreach ($group as $meta) {
			if ($meta->isRaw()) {
				$hasRaw = true;
				break;
			}
		}
		foreach ($group as $i => $meta) {
			$key = $meta->fileId ?? $i;
			$s = $results[$key]['score'];
			// RAW siblings always win inside their own group.
			if ($hasRaw && $meta->isRaw()) {
				$s += 10.0;
			}
			if ($s > $bestScore) {
				$bestScore = $s;
				$winner = $key;
			}
		}
		if ($winner !== null) {
			$results[$winner]['is_recommended'] = true;
		}
		return $results;
	}

	private function cameraScore(ImageMetadata $m): float {
		// 7 informative fields: make, model, lens, exposure, ISO, f-number, focal.
		return $m->cameraMetadataScore() / 7.0;
	}

	private function captureTimeScore(ImageMetadata $m, array $group): float {
		if ($m->captureTime === null) {
			return 0.0;
		}
		$score = 1.0;
		if (!$m->captureTimeHasTimezone) {
			$score -= 0.15;
		}
		$score -= match ($m->captureTimePrecision) {
			0, null => 0.0,
			1 => 0.15,
			2 => 0.35,
			default => 0.55,
		};
		// Plausibility: a capture time far before the file's own mtime
		// window or in the future is suspicious but not impossible
		// (copied files keep EXIF). Only mild penalty.
		if ($m->mtime !== null && $m->captureTime > $m->mtime + 86400) {
			$score -= 0.3;
		}
		// Being the earliest plausible capture time in the group is a
		// positive signal, worth up to +0.1 (never decisive alone).
		$times = array_filter(array_map(static fn(ImageMetadata $x): ?int => $x->captureTime, $group));
		if ($times !== [] && $m->captureTime === min($times)) {
			$score = min(1.0, $score + 0.1);
		}
		return max(0.0, min(1.0, $score));
	}

	private function resolutionScore(ImageMetadata $m, array $group): float {
		$mp = $m->megapixels();
		if ($mp <= 0.0) {
			return 0.0;
		}
		$maxMp = 0.0;
		foreach ($group as $other) {
			$maxMp = max($maxMp, $other->megapixels());
		}
		if ($maxMp <= 0.0) {
			return 0.0;
		}
		// Relative to the group's largest raster; upscaling cannot win
		// this criterion beyond the true maximum, and a slightly smaller
		// but sharper file is handled by the quality criterion.
		return min(1.0, $mp / $maxMp);
	}

	private function qualityScore(ImageMetadata $m, array $qualityByFileId, ?ImageData $img): float {
		if ($m->fileId !== null && isset($qualityByFileId[$m->fileId])) {
			return max(0.0, min(1.0, (float)$qualityByFileId[$m->fileId]));
		}
		if ($img !== null) {
			return $this->qualityEstimate($img);
		}
		// Fallback without decoded pixels: bits per pixel proxy.
		$px = ($m->width ?? 0) * ($m->height ?? 0);
		if ($px <= 0 || $m->size <= 0) {
			return 0.0;
		}
		$bpp = ($m->size * 8) / max(1, $px);
		// JPEG ~2-4 bpp is healthy; WhatsApp copies often < 0.8 bpp.
		return max(0.0, min(1.0, $bpp / 3.0));
	}

	private function formatScore(ImageMetadata $m): float {
		return match ($m->mimeType) {
			'image/jpeg' => 0.7,
			'image/tiff', 'image/x-canon-cr2', 'image/x-nikon-nef', 'image/x-sony-arw', 'image/x-adobe-dng', 'image/dng' => 1.0,
			'image/png' => 0.8,
			'image/heic', 'image/heif' => 0.85,
			'image/avif' => 0.9,
			'image/webp' => 0.6,
			'image/gif' => 0.3,
			'image/bmp' => 0.5,
			default => 0.4,
		};
	}

	private function originScore(ImageMetadata $m): float {
		$score = 0.3;
		$name = $m->name;
		// Typical camera file names (IMG_20240101_120000.jpg, DSC_1234, PXL_...).
		if (preg_match('/^(IMG|DSC|PXL|DJI|VID|MVIMG|_DSC|._DSC).*$/i', $name) === 1) {
			$score += 0.5;
		}
		// Long random names and "WhatsApp Image ..." names are copies.
		if (preg_match('/whatsapp/i', $name) === 1) {
			$score -= 0.3;
		}
		if (preg_match('/[0-9a-f]{32,}/i', $name) === 1) {
			$score -= 0.2;
		}
		// Software tag hinting at re-export (messenger apps, editors).
		$software = strtolower((string)($m->software ?? ''));
		if ($software !== '' && preg_match('/whatsapp|telegram|instagram|facebook/', $software) === 1) {
			$score -= 0.3;
		}
		if ($m->software !== null && $m->software !== '') {
			// Any stated software slightly lowers "straight from camera".
			$score -= 0.05;
		}
		return max(0.0, min(1.0, $score));
	}

	/**
	 * @param array<string, float> $breakdown
	 * @param list<ImageMetadata> $group
	 * @return string[]
	 */
	private function reasons(ImageMetadata $m, array $breakdown, array $group): array {
		$reasons = [];
		if ($breakdown['camera'] >= 0.7) {
			$reasons[] = 'complete_camera_metadata';
		} elseif ($breakdown['camera'] >= 0.3) {
			$reasons[] = 'partial_camera_metadata';
		}
		if ($m->captureTime !== null && $m->captureTimeHasTimezone) {
			$reasons[] = 'plausible_capture_time_with_timezone';
		} elseif ($m->captureTime !== null) {
			$reasons[] = 'plausible_capture_time';
		}
		if ($breakdown['resolution'] >= 0.99 && $m->megapixels() > 0) {
			$reasons[] = 'highest_resolution';
		}
		if ($breakdown['quality'] >= 0.7) {
			$reasons[] = 'high_image_quality';
		} elseif ($breakdown['quality'] <= 0.2 && $m->megapixels() > 0) {
			$reasons[] = 'low_image_quality';
		}
		if ($m->hasGps()) {
			$reasons[] = 'has_gps';
		}
		if ($m->isRaw()) {
			$reasons[] = 'raw_file';
		}
		if ($m->imageUniqueId !== null) {
			$reasons[] = 'has_image_unique_id';
		}
		if ($reasons === []) {
			$reasons[] = 'no_strong_originality_signals';
		}
		return $reasons;
	}
}
