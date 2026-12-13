<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Service;

use OCA\SmartDuplicates\Db\GroupMember;
use OCA\SmartDuplicates\Db\GroupMemberMapper;
use OCA\SmartDuplicates\Db\GroupMapper;
use OCA\SmartDuplicates\Db\GroupRecord;
use OCA\SmartDuplicates\Db\ImageMapper;
use OCA\SmartDuplicates\Db\ImageRecord;
use OCP\Files\IRootFolder;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Turns candidate pairs into persisted duplicate groups.
 *
 * Pipeline per owner:
 *  1. exact stage: identical SHA-256 → one group
 *  2. visual stage: MIH bucket candidates (no O(n²)) → verify with
 *     SSIM on a 64x64 thumbnail → classify
 *  3. union-find connects verified pairs into groups
 *  4. originality scoring picks the recommended version per group
 *
 * Groups with confidence below the display threshold are still stored
 * as "uncertain" so the user can inspect them, but they never become
 * cleanable (CleanupPolicy enforces this again at deletion time).
 */
final class GroupBuilder {
	public function __construct(
		private readonly ImageMapper $imageMapper,
		private readonly GroupMapper $groupMapper,
		private readonly GroupMemberMapper $memberMapper,
		private readonly DuplicateClassifier $classifier,
		private readonly OriginalityScorer $scorer,
		private readonly ImageAnalyzer $analyzer,
		private readonly IRootFolder $rootFolder,
		private readonly ITimeFactory $time,
	) {
	}

	/**
	 * Rebuild all groups for one owner. Returns group count.
	 * Only the given owner's scope is touched.
	 */
	public function rebuildForOwner(string $ownerId, DetectionConfig $config): int {
		$images = $this->imageMapper->findHashedByOwner($ownerId);
		if ($images === []) {
			$this->groupMapper->deleteAllForOwner($ownerId);
			return 0;
		}

		// Union-find over image ids.
		$parent = [];
		foreach ($images as $img) {
			$parent[$img->id] = $img->id;
		}
		$find = static function (int $x) use (&$parent, &$find): int {
			while ($parent[$x] !== $x) {
				$parent[$x] = $find($parent[$x]);
				$x = $parent[$x];
			}
			return $x;
		};
		$union = static function (int $a, int $b) use (&$parent, $find): void {
			$ra = $find($a);
			$rb = $find($b);
			if ($ra !== $rb) {
				$parent[$rb] = $ra;
			}
		};

		$pairResults = []; // "a:b" => classification array
		$bySha = [];
		foreach ($images as $img) {
			if ($img->sha256 !== null && $img->sha256 !== '') {
				$bySha[$img->sha256][] = $img;
			}
		}
		foreach ($bySha as $sameSha) {
			if (count($sameSha) < 2) {
				continue;
			}
			for ($i = 1; $i < count($sameSha); $i++) {
				$union($sameSha[0]->id, $sameSha[$i]->id);
			}
			for ($i = 0; $i < count($sameSha); $i++) {
				for ($j = $i + 1; $j < count($sameSha); $j++) {
					$pairResults[$this->pairKey($sameSha[$i]->id, $sameSha[$j]->id)] = [
						'category' => DuplicateClassifier::EXACT,
						'confidence' => 1.0,
					];
				}
			}
		}

		// Visual candidates via MIH in-memory index (per owner page).
		$hashMap = [];
		foreach ($images as $img) {
			if ($img->phash64 !== null) {
				$hashMap[$img->id] = $img->phash64;
			}
		}
		$pairs = MultiIndexHashing::pairsWithin($hashMap, $config->phashLikelyMaxDistance);
		$imageById = [];
		foreach ($images as $img) {
			$imageById[$img->id] = $img;
		}
		$decoded = [];

		foreach ($pairs as [$aId, $bId]) {
			$a = $imageById[(int)$aId];
			$b = $imageById[(int)$bId];
			$key = $this->pairKey((int)$aId, (int)$bId);
			if (isset($pairResults[$key])) {
				continue;
			}
			$ssim = null;
			$imgA = $this->decodeCached($a, $ownerId, $config, $decoded);
			$imgB = $this->decodeCached($b, $ownerId, $config, $decoded);
			if ($imgA !== null && $imgB !== null) {
				$ssim = StructuralSimilarity::compare($imgA, $imgB, 64);
			}
			$metaA = $this->toMetadata($a);
			$metaB = $this->toMetadata($b);
			$hashesA = $this->hashesOf($a);
			$hashesB = $this->hashesOf($b);
			$result = $this->classifier->classify($metaA, $metaB, $hashesA, $hashesB, $ssim, $config);
			$pairResults[$key] = $result;
			if (DuplicateClassifier::isCleanableCategory($result['category']) || $result['category'] === DuplicateClassifier::EDITED_VERSION) {
				$union((int)$aId, (int)$bId);
			}
		}

		// Build clusters.
		$clusters = [];
		foreach ($images as $img) {
			$clusters[$find($img->id)][] = $img;
		}
		$clusters = array_filter($clusters, static fn(array $c): bool => count($c) >= 2);

		// Persist: drop old groups of this owner, write new ones.
		$this->groupMapper->deleteAllForOwner($ownerId);

		$count = 0;
		foreach ($clusters as $members) {
			$count += $this->persistCluster($ownerId, $members, $pairResults, $config) ? 1 : 0;
		}
		return $count;
	}

	/**
	 * @param ImageRecord[] $members
	 * @param array<string, array<string, mixed>> $pairResults
	 */
	private function persistCluster(string $ownerId, array $members, array $pairResults, DetectionConfig $config): bool {
		// Worst (lowest) cleanable confidence inside the cluster decides.
		$category = DuplicateClassifier::UNCERTAIN;
		$confidence = 0.0;
		$hasEdited = false;
		$hasExact = false;
		$minConfidence = 1.0;
		foreach ($members as $i => $a) {
			foreach ($members as $j => $b) {
				if ($i >= $j) {
					continue;
				}
				$key = $this->pairKey($a->id, $b->id);
				$res = $pairResults[$key] ?? null;
				if ($res === null) {
					continue;
				}
				$minConfidence = min($minConfidence, (float)$res['confidence']);
				if ($res['category'] === DuplicateClassifier::EXACT) {
					$hasExact = true;
				}
				if ($res['category'] === DuplicateClassifier::EDITED_VERSION) {
					$hasEdited = true;
				}
			}
		}
		if ($hasExact) {
			$category = DuplicateClassifier::EXACT;
			$confidence = 1.0;
		} elseif ($hasEdited) {
			$category = DuplicateClassifier::EDITED_VERSION;
			$confidence = $minConfidence;
		} else {
			// Metadata variant if any classified pair says so.
			foreach ($members as $i => $a) {
				foreach ($members as $j => $b) {
					if ($i >= $j) {
						continue;
					}
					$res = $pairResults[$this->pairKey($a->id, $b->id)] ?? null;
					if ($res !== null && $res['category'] === DuplicateClassifier::METADATA_VARIANT) {
						$category = DuplicateClassifier::METADATA_VARIANT;
						break 2;
					}
				}
			}
			if ($category === DuplicateClassifier::UNCERTAIN) {
				$category = DuplicateClassifier::COMPRESSED_COPY;
			}
			$confidence = $minConfidence;
		}
		if ($confidence === 1.0 && $minConfidence < 1.0 && $category !== DuplicateClassifier::EXACT) {
			$confidence = $minConfidence;
		}

		$metas = array_map(fn(ImageRecord $r): ImageMetadata => $this->toMetadata($r), $members);
		$qualityByFileId = [];
		foreach ($members as $r) {
			if ($r->quality !== null) {
				$qualityByFileId[(int)$r->fileId] = (float)$r->quality;
			}
		}
		$scores = $this->scorer->scoreGroup($metas, $config, $qualityByFileId);

		$group = new GroupRecord();
		$group->setOwnerId($ownerId);
		$group->setCategory($category);
		$group->setConfidence($confidence);
		$group->setState('open');
		$group->setCreatedAt($this->time->getTime());
		$group->setUpdatedAt($this->time->getTime());
		$group->setReasonJson(json_encode([
			'category' => $category,
			'confidence' => $confidence,
			'member_count' => count($members),
		]));
		$this->groupMapper->insert($group);

		$recommendedImageId = null;
		foreach ($members as $idx => $record) {
			$key = $metas[$idx]->fileId ?? $idx;
			$score = $scores[$key] ?? ['score' => 0.0, 'is_recommended' => false, 'reasons' => [], 'breakdown' => []];
			$member = new GroupMember();
			$member->setGroupId($group->id);
			$member->setImageId($record->id);
			$member->setOriginalityScore((float)$score['score']);
			$member->setScoreJson(json_encode($score));
			$member->setIsRecommended((bool)$score['is_recommended']);
			// Pair confidence for the member = min confidence to others.
			$member->setPairConfidence($confidence);
			$this->memberMapper->insert($member);
			if (!empty($score['is_recommended'])) {
				$recommendedImageId = $record->id;
			}
		}
		if ($recommendedImageId !== null) {
			$group->setRecommendedImageId($recommendedImageId);
			$this->groupMapper->update($group);
		}
		return true;
	}

	private function decodeCached(ImageRecord $record, string $ownerId, DetectionConfig $config, array &$cache): ?ImageData {
		if (isset($cache[$record->id])) {
			return $cache[$record->id];
		}
		$cache[$record->id] = null;
		try {
			$userFolder = $this->rootFolder->getUserFolder($ownerId);
			$node = $userFolder->getFirstNodeById($record->fileId);
			if ($node instanceof \OCP\Files\File) {
				$cache[$record->id] = $this->analyzer->decode($node, $config);
			}
		} catch (\Throwable) {
			$cache[$record->id] = null;
		}
		return $cache[$record->id];
	}

	private function toMetadata(ImageRecord $r): ImageMetadata {
		$data = $r->metadataJson !== null ? (json_decode($r->metadataJson, true) ?: []) : [];
		return new ImageMetadata(
			fileId: $r->fileId,
			ownerId: $r->ownerId,
			path: $r->path,
			name: $r->name,
			mimeType: $r->mimeType,
			size: $r->size,
			mtime: $r->mtime,
			width: $r->width,
			height: $r->height,
			sha256: $r->sha256,
			captureTime: $r->captureTime,
			captureTimeHasTimezone: (bool)($data['capture_time_has_timezone'] ?? false),
			captureTimePrecision: $data['capture_time_precision'] ?? null,
			digitizedTime: $data['digitized_time'] ?? null,
			modifyTime: $data['modify_time'] ?? null,
			imageUniqueId: $data['image_unique_id'] ?? null,
			cameraMake: $data['camera_make'] ?? null,
			cameraModel: $data['camera_model'] ?? null,
			lensModel: $data['lens_model'] ?? null,
			software: $data['software'] ?? null,
			exposureTime: $data['exposure_time'] ?? null,
			iso: $data['iso'] ?? null,
			fNumber: $data['f_number'] ?? null,
			focalLength: $data['focal_length'] ?? null,
			gpsLat: $data['gps_lat'] ?? null,
			gpsLng: $data['gps_lng'] ?? null,
			orientation: $data['orientation'] ?? null,
			iccProfileName: $data['icc_profile_name'] ?? null,
			description: $data['description'] ?? null,
			title: $data['title'] ?? null,
			keywords: $data['keywords'] ?? [],
			raw: $data['raw'] ?? [],
		);
	}

	/** @return array{phash64:string,phash256:string,dhash64:string,ahash64:string,color_hash:string} */
	private function hashesOf(ImageRecord $r): array {
		return [
			'phash64' => $r->phash64 ?? '',
			'phash256' => $r->phash256 ?? '',
			'dhash64' => $r->dhash64 ?? '',
			'ahash64' => $r->ahash64 ?? '',
			'color_hash' => $r->colorHash ?? '',
		];
	}

	private function pairKey(int $a, int $b): string {
		return min($a, $b) . ':' . max($a, $b);
	}
}
