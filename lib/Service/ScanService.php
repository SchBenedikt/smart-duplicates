<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Service;

use OCA\SmartDuplicates\Db\GroupMapper;
use OCA\SmartDuplicates\Db\ImageMapper;
use OCA\SmartDuplicates\Db\ImageRecord;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;

/**
 * Orchestrates indexing: discovers image files of a user, analyses them
 * in batches, then rebuilds duplicate groups.
 *
 * Discovery uses Nextcloud's file search (IUserFolder::search) with a
 * mime-type filter, paged by file id. Files already indexed with the
 * same mtime+size are skipped, so re-runs are incremental.
 */
final class ScanService {
	/** @var string[] */
	private const SEARCH_TERMS = ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif', 'image/avif', 'image/tiff', 'image/gif', 'image/bmp'];

	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly ImageMapper $imageMapper,
		private readonly ImageAnalyzer $analyzer,
		private readonly GroupBuilder $groupBuilder,
		private readonly ScanStateService $state,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
	) {
	}

	/**
	 * Analyse pending images of one owner (batch, time boxed).
	 * Returns the number processed in this call.
	 */
	public function processPending(string $ownerId, DetectionConfig $config, int $limit, int $maxSeconds): int {
		$deadline = $this->time->getTime() + $maxSeconds;
		$done = 0;

		while ($done < $limit && $this->time->getTime() < $deadline && !$this->state->isPaused()) {
			$batch = $this->imageMapper->findPendingByOwner($ownerId, min(100, $limit - $done));
			if ($batch === []) {
				break;
			}
			foreach ($batch as $record) {
				if ($this->state->isPaused() || $this->time->getTime() >= $deadline) {
					break 2;
				}
				$this->processRecord($record, $ownerId, $config);
				$done++;
				$this->state->addProcessed(1);
			}
			if (count($batch) < min(100, $limit - $done)) {
				break;
			}
		}
		return $done;
	}

	private function processRecord(ImageRecord $record, string $ownerId, DetectionConfig $config): void {
		try {
			$userFolder = $this->rootFolder->getUserFolder($ownerId);
			$node = $userFolder->getFirstNodeById($record->getFileId());
			if (!$node instanceof File) {
				$record->setStatus('skipped');
				$this->imageMapper->update($record);
				return;
			}
			$analysis = $this->analyzer->analyzeFile($node, $ownerId, $config);
			if ($analysis === null) {
				$record->setStatus('skipped');
				$record->setIndexedAt($this->time->getTime());
				$this->imageMapper->update($record);
				$this->state->addError();
				return;
			}
			$this->analyzer->applyToRecord($record, $analysis);
			$this->imageMapper->update($record);
		} catch (\Throwable $e) {
			$this->logger->warning('Smart Duplicates: failed to analyse file ' . $record->getFileId(), ['exception' => $e]);
			$record->setStatus('skipped');
			$this->imageMapper->update($record);
			$this->state->addError();
		}
	}

	/**
	 * Discover all image files of a user and queue unknown/changed ones.
	 * Existing rows with identical (mtime,size) are kept as-is.
	 * Returns total image count seen.
	 */
	public function discover(string $ownerId, DetectionConfig $config): int {
		$userFolder = $this->rootFolder->getUserFolder($ownerId);
		$total = 0;
		foreach (self::SEARCH_TERMS as $mime) {
			$results = $userFolder->searchByMime($mime);
			foreach ($results as $node) {
				if (!$node instanceof File) {
					continue;
				}
				$total++;
				$this->queueFile($node, $ownerId);
			}
		}
		$this->state->setTotal($total);
		return $total;
	}

	private function queueFile(File $file, string $ownerId): void {
		$mtime = (int)$file->getMTime();
		$size = (int)$file->getSize();
		$existing = $this->imageMapper->findByFileId($file->getId());
		if ($existing !== null
			&& $existing->getMtime() === $mtime
			&& $existing->getSize() === $size
			&& $existing->getStatus() === 'indexed') {
			return; // unchanged
		}
		$record = $existing ?? new ImageRecord();
		$record->setFileId($file->getId());
		$record->setOwnerId($ownerId);
		$record->setPath($file->getPath());
		$record->setName($file->getName());
		$record->setMimeType((string)$file->getMimeType());
		$record->setSize($size);
		$record->setMtime($mtime);
		$record->setStatus('pending');
		$record->setIndexedAt($this->time->getTime());
		if ($existing === null) {
			$this->imageMapper->insert($record);
		} else {
			$this->imageMapper->update($record);
		}
	}

	/** Run group building for one owner after indexing finished. */
	public function rebuildGroups(string $ownerId, DetectionConfig $config): int {
		return $this->groupBuilder->rebuildForOwner($ownerId, $config);
	}
}
