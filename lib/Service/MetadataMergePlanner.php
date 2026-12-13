<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Service;

/**
 * Builds a merge plan: which metadata of the copies should be carried
 * over to the kept original, and which values conflict.
 *
 * Principles (from the specification):
 * - never overwrite conflicting values silently
 * - file-specific facts (dimensions, orientation, compression) are
 *   never copied from another variant
 * - originals stay untouched by default; extras prefer Nextcloud
 *   metadata / XMP sidecars over modifying the image bytes
 * - every applied merge is written to the audit log
 */
final class MetadataMergePlanner {
	/**
	 * @param list<ImageMetadata> $group
	 * @return array{target_file_id:?int, additions:array<string, mixed>, conflicts:list<array<string, mixed>>}
	 */
	public function plan(array $group, ?ImageMetadata $target): array {
		if ($target === null) {
			return ['target_file_id' => null, 'additions' => [], 'conflicts' => []];
		}

		$additions = [];
		$conflicts = [];

		$captureTimes = [];
		foreach ($group as $m) {
			if ($m->captureTime !== null) {
				$captureTimes[$m->fileId . ':' . $m->captureTime] = $m->captureTime;
			}
		}
		$uniqueTimes = array_values(array_unique($captureTimes));

		if ($target->captureTime === null && count($uniqueTimes) === 1) {
			$additions['capture_time'] = $uniqueTimes[0];
		} elseif (count($uniqueTimes) > 1) {
			// Any disagreement inside the group is a conflict to report,
			// even when the target itself holds one of the values.
			$conflicts[] = ['field' => 'capture_time', 'values' => $uniqueTimes];
		}

		if (!$target->hasGps()) {
			foreach ($group as $m) {
				if ($m->hasGps()) {
					$additions['gps_lat'] = $m->gpsLat;
					$additions['gps_lng'] = $m->gpsLng;
					break;
				}
			}
		} else {
			foreach ($group as $m) {
				if ($m->hasGps() && $m->fileId !== $target->fileId) {
					$distance = $this->gpsDistanceMeters($target->gpsLat, $target->gpsLng, $m->gpsLat, $m->gpsLng);
					if ($distance !== null && $distance > 1000.0) {
						$conflicts[] = ['field' => 'gps', 'distance_meters' => $distance];
					}
					break;
				}
			}
		}

		if ($target->cameraModel === null) {
			foreach ($group as $m) {
				if ($m->cameraModel !== null && $m->cameraModel !== '') {
					$additions['camera_model'] = $m->cameraModel;
					break;
				}
			}
		}
		if ($target->cameraMake === null) {
			foreach ($group as $m) {
				if ($m->cameraMake !== null && $m->cameraMake !== '') {
					$additions['camera_make'] = $m->cameraMake;
					break;
				}
			}
		}

		if ($target->description === null || $target->description === '') {
			foreach ($group as $m) {
				if ($m->description !== null && $m->description !== '') {
					$additions['description'] = $m->description;
					break;
				}
			}
		}
		if ($target->title === null || $target->title === '') {
			foreach ($group as $m) {
				if ($m->title !== null && $m->title !== '') {
					$additions['title'] = $m->title;
					break;
				}
			}
		}

		$keywords = [];
		foreach ($group as $m) {
			foreach ($m->keywords as $kw) {
				$keywords[$kw] = true;
			}
		}
		$newKeywords = array_values(array_diff(array_keys($keywords), $target->keywords));
		if ($newKeywords !== []) {
			$additions['keywords'] = $newKeywords;
		}

		return [
			'target_file_id' => $target->fileId,
			'additions' => $additions,
			'conflicts' => $conflicts,
		];
	}

	private function gpsDistanceMeters(?float $lat1, ?float $lng1, ?float $lat2, ?float $lng2): ?float {
		if ($lat1 === null || $lng1 === null || $lat2 === null || $lng2 === null) {
			return null;
		}
		$earth = 6371000.0;
		$dLat = deg2rad($lat2 - $lat1);
		$dLng = deg2rad($lng2 - $lng1);
		$a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
		return 2 * $earth * asin(min(1.0, sqrt($a)));
	}
}
