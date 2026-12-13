<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Service;

use OCA\SmartDuplicates\Db\AuditLogMapper;
use OCA\SmartDuplicates\Db\GroupMapper;
use OCA\SmartDuplicates\Db\GroupMemberMapper;
use OCA\SmartDuplicates\Db\ImageMapper;
use OCA\SmartDuplicates\Db\ImageRecord;
use OCA\SmartDuplicates\Db\ProtectedFolderMapper;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Share\IManager as IShareManager;
use OCP\Share\IShare;
use Psr\Log\LoggerInterface;

/**
 * Executes cleanups through the public Files API only.
 *
 * Deleting = moving to the trash bin via Node::delete() (the trashbin
 * app intercepts it), so every cleanup is recoverable. Before anything
 * is deleted the file is re-verified: it must still exist, still be
 * owned by the same user, and its size/mtime must match the index row
 * (race-condition guard). Shares and album references are checked via
 * the share manager; files with shares are skipped and reported.
 *
 * No direct data-directory access, no hardlinks, no symlinks.
 */
final class CleanupService {
	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly ImageMapper $imageMapper,
		private readonly GroupMapper $groupMapper,
		private readonly GroupMemberMapper $memberMapper,
		private readonly ProtectedFolderMapper $protectedFolders,
		private readonly CleanupPolicy $policy,
		private readonly AuditLogMapper $auditLog,
		private readonly ?IShareManager $shareManager = null,
		private readonly ?LoggerInterface $logger = null,
	) {
	}

	/**
	 * Clean one group: trash all non-recommended, policy-approved members.
	 *
	 * @param int[] $explicitImageIds Image ids the user selected (empty = all non-recommended)
	 * @return array{trashed:int[], skipped:array<int, array{image_id:int, reasons:string[]}>, dry_run:bool}
	 */
	public function cleanupGroup(int $groupId, string $userId, DetectionConfig $config, bool $userConfirmed, bool $dryRun, array $explicitImageIds = []): array {
		$group = $this->groupMapper->findById($groupId);
		if ($group === null || $group->getOwnerId() !== $userId) {
			throw new \InvalidArgumentException('Group not found');
		}
		$members = $this->memberMapper->findByGroup($groupId);
		$names = [];
		$records = [];
		foreach ($members as $member) {
			$record = $this->imageMapper->findById($member->getImageId());
			if ($record !== null) {
				$records[$record->id] = $record;
				$names[] = $record->getName();
			}
		}

		$remainingCopies = 0;
		foreach ($members as $member) {
			if ($member->getIsRecommended()) {
				$remainingCopies++;
			}
		}

		$trashed = [];
		$skipped = [];
		$effectiveDryRun = $dryRun || $config->dryRun && !$userConfirmed;

		foreach ($members as $member) {
			$record = $records[$member->getImageId()] ?? null;
			if ($record === null) {
				continue;
			}
			if ($explicitImageIds !== [] && !in_array($record->id, $explicitImageIds, true)) {
				continue;
			}

			$ctx = [
				'category' => $group->getCategory(),
				'confidence' => (float)$group->getConfidence(),
				'is_recommended' => (bool)$member->getIsRecommended(),
				'is_last_copy' => $remainingCopies <= 0 && !$member->getIsRecommended() && count($members) <= 1,
				'is_raw' => $this->isRawRecord($record),
				'is_live_photo_partner' => CleanupPolicy::isLivePhotoPartner($record->getName(), $names),
				'is_protected' => $this->protectedFolders->isProtected($userId, $record->getPath()),
				'automation_level' => $config->automationLevel,
				'dry_run' => $effectiveDryRun,
				'user_confirmed' => $userConfirmed,
				're_verified' => false, // filled below before the policy runs
			];

			// Fresh verification at deletion time (race guard).
			$node = $this->resolveNode($record, $userId);
			$ctx['re_verified'] = $node !== null
				&& $node->getMTime() === $record->getMtime()
				&& $node->getSize() === $record->getSize()
				&& ($node->getOwner()?->getUID() ?? '') === $userId;

			$decision = $this->policy->evaluate($ctx, $config);
			if (!$decision['allowed']) {
				$skipped[] = ['image_id' => $record->id, 'reasons' => $decision['reasons']];
				continue;
			}

			// Share / album reference guard.
			if ($node !== null && $this->hasShares($node)) {
				$this->logger?->warning('Smart Duplicates: cleanup skipped shared file', ['image_id' => $record->id, 'group_id' => $groupId]);
				$skipped[] = ['image_id' => $record->id, 'reasons' => ['file_is_shared']];
				continue;
			}

			if ($decision['dry_run'] || $effectiveDryRun) {
				$trashed[] = $record->id; // would be trashed
				continue;
			}

			assert($node instanceof File);
			$node->delete(); // trashbin app moves it to the trash
			$this->imageMapper->deleteByFileId($record->getFileId());
			$this->memberMapper->deleteByImage($record->id);
			$trashed[] = $record->id;
			$remainingCopies++;
		}

		$this->auditLog->log($userId, $effectiveDryRun ? 'cleanup.dry_run' : 'cleanup.execute', 'group:' . $groupId, [
			'trashed' => $trashed,
			'skipped' => $skipped,
			'category' => $group->getCategory(),
		]);

		if (!$effectiveDryRun && $trashed !== [] && $group->getState() === 'open') {
			$group->setState('cleaned');
			$group->setUpdatedAt(time());
			$this->groupMapper->update($group);
		}

		return ['trashed' => $trashed, 'skipped' => $skipped, 'dry_run' => $effectiveDryRun];
	}

	private function isRawRecord(ImageRecord $record): bool {
		return in_array($record->getMimeType(), [
			'image/x-canon-cr2', 'image/x-nikon-nef', 'image/x-sony-arw',
			'image/x-adobe-dng', 'image/dng',
		], true);
	}

	private function resolveNode(ImageRecord $record, string $userId): ?Node {
		try {
			$userFolder = $this->rootFolder->getUserFolder($userId);
			return $userFolder->getFirstNodeById($record->getFileId());
		} catch (\Throwable) {
			return null;
		}
	}

	private function hasShares(Node $node): bool {
		if ($this->shareManager === null) {
			return false;
		}
		try {
			$owner = $node->getOwner()?->getUID() ?? '';
			if ($owner === '') {
				return false;
			}
			// IManager::getSharesBy(user, type, node) — public API since NC 31.
			foreach ([IShare::TYPE_USER, IShare::TYPE_GROUP, IShare::TYPE_LINK, IShare::TYPE_CIRCLE, IShare::TYPE_ROOM] as $type) {
				$shares = $this->shareManager->getSharesBy($owner, $type, $node, false, 1, 0, true);
				if ($shares !== []) {
					return true;
				}
			}
		} catch (\Throwable) {
			return false;
		}
		return false;
	}
}
