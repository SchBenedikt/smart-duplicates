<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Listener;

use OCA\SmartDuplicates\Db\ImageMapper;
use OCA\SmartDuplicates\Db\ImageRecord;
use OCA\SmartDuplicates\Service\DetectionConfig;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\Events\Node\NodeCreatedEvent;
use OCP\Files\Events\Node\NodeDeletedEvent;
use OCP\Files\Events\Node\NodeRenamedEvent;
use OCP\Files\Events\Node\NodeWrittenEvent;
use OCP\Files\File;
use OCP\Files\FileInfo;

/**
 * Keeps the index fresh: new/changed images are queued for re-analysis,
 * renamed images update their path, deleted images leave the index.
 *
 * The listener only touches the DB (fast) and schedules the
 * ReindexChangedJob; hashing itself happens in the background.
 */
class FileChangedListener implements IEventListener {
	public function __construct(
		private readonly ImageMapper $imageMapper,
		private readonly IJobList $jobList,
	) {
	}

	public function handle(Event $event): void {
		if ($event instanceof NodeDeletedEvent) {
			$node = $event->getNode();
			$this->imageMapper->deleteByFileId($node->getId());
			return;
		}

		if ($event instanceof NodeRenamedEvent) {
			$node = $event->getTarget();
			if (!$node instanceof File) {
				return;
			}
			$record = $this->imageMapper->findByFileId($node->getId());
			if ($record !== null) {
				$record->setPath($node->getPath());
				$record->setName($node->getName());
				$this->imageMapper->update($record);
			}
			return;
		}

		if ($event instanceof NodeCreatedEvent || $event instanceof NodeWrittenEvent) {
			$node = $event->getNode();
			if (!$node instanceof File) {
				return;
			}
			$mime = (string)$node->getMimeType();
			if (!in_array($mime, DetectionConfig::SUPPORTED_MIMES, true)) {
				return;
			}
			$owner = $node->getOwner()?->getUID() ?? '';
			if ($owner === '') {
				return;
			}
			$record = $this->imageMapper->findByFileId($node->getId()) ?? new ImageRecord();
			$record->setFileId($node->getId());
			$record->setOwnerId($owner);
			$record->setPath($node->getPath());
			$record->setName($node->getName());
			$record->setMimeType($mime);
			$record->setSize((int)$node->getSize());
			$record->setMtime((int)$node->getMTime());
			$record->setStatus('pending');
			$record->setIndexedAt(time());
			if ($record->getId() > 0) {
				$this->imageMapper->update($record);
			} else {
				$this->imageMapper->insert($record);
			}
			$this->jobList->add(\OCA\SmartDuplicates\Cron\ReindexChangedJob::class, ['owner' => $owner]);
		}
	}
}
