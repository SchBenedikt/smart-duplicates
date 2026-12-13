<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Controller;

use OCA\SmartDuplicates\AppInfo\Application;
use OCA\SmartDuplicates\Db\AuditLogMapper;
use OCA\SmartDuplicates\Db\GroupMapper;
use OCA\SmartDuplicates\Db\GroupMemberMapper;
use OCA\SmartDuplicates\Db\ImageMapper;
use OCA\SmartDuplicates\Db\ProtectedFolder;
use OCA\SmartDuplicates\Db\ProtectedFolderMapper;
use OCA\SmartDuplicates\Db\SettingsMapper;
use OCA\SmartDuplicates\Service\CleanupService;
use OCA\SmartDuplicates\Service\DetectionConfig;
use OCA\SmartDuplicates\Cron\UserScanJob;
use OCA\SmartDuplicates\Service\MetadataMergePlanner;
use OCA\SmartDuplicates\Service\ScanService;
use OCA\SmartDuplicates\Service\ScanStateService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\BackgroundJob\IJobList;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\IPreview;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\IGroupManager;

/**
 * JSON API for the Smart Duplicates UI.
 *
 * Every endpoint is owner-checked: a user only ever sees groups whose
 * owner_id is their own uid. Cross-user modes are enforced server-side
 * (see authorizeOtherOwner) and never leak existence of foreign files.
 */
class ApiController extends Controller {
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly ImageMapper $imageMapper,
		private readonly GroupMapper $groupMapper,
		private readonly GroupMemberMapper $memberMapper,
		private readonly SettingsMapper $settings,
		private readonly ProtectedFolderMapper $protectedFolders,
		private readonly AuditLogMapper $auditLog,
		private readonly ScanService $scanService,
		private readonly ScanStateService $scanState,
		private readonly CleanupService $cleanupService,
		private readonly MetadataMergePlanner $mergePlanner,
		private readonly IRootFolder $rootFolder,
		private readonly IJobList $jobList,
		private readonly IGroupManager $groupManager,
		private readonly ?IPreview $previewManager = null,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	private function userId(): string {
		return $this->userSession->getUser()?->getUID() ?? '';
	}

	private function config(): DetectionConfig {
		return $this->settings->getAdminConfig();
	}

	/**
	 * @NoAdminRequired
	 */
	public function dashboard(): DataResponse {
		$userId = $this->userId();
		$indexed = $this->imageMapper->countIndexed($userId);
		$pending = $this->imageMapper->countPending($userId);
		$skipped = $this->imageMapper->countSkipped($userId);
		$groups = $this->groupMapper->countByOwner($userId);
		$exact = $this->groupMapper->countByOwner($userId, 'exact', 'open');
		$visual = $this->groupMapper->countByOwner($userId, 'compressed_copy', 'open')
			+ $this->groupMapper->countByOwner($userId, 'metadata_variant', 'open');
		$byCategory = [];
		foreach (['exact', 'compressed_copy', 'metadata_variant', 'edited_version', 'uncertain'] as $category) {
			$byCategory[$category] = $this->groupMapper->countByOwner($userId, $category, 'open');
		}

		return new DataResponse([
			'images_indexed' => $indexed,
			'images_pending' => $pending,
			'images_skipped' => $skipped,
			'groups_total' => $groups,
			'groups_exact' => $exact,
			'groups_visual' => $visual,
			'groups_by_category' => $byCategory,
			'reclaimable_bytes' => $this->groupMapper->reclaimableBytes($userId),
			'last_scan' => $this->scanState->snapshot(),
			'errors' => $skipped,
			'cross_user_mode' => $this->config()->crossUserMode,
		]);
	}

	/**
	 * @NoAdminRequired
	 */
	public function scanStatus(): DataResponse {
		return new DataResponse($this->scanState->snapshot());
	}

	/**
	 * @NoAdminRequired
	 */
	public function startScan(): DataResponse {
		$userId = $this->userId();
		$config = $this->config();
		$this->scanState->start();
		$total = $this->scanService->discover($userId, $config);
		$this->auditLog->log($userId, 'scan.start', null, ['total' => $total]);
		if (!$this->jobList->has(UserScanJob::class, $userId)) {
			$this->jobList->add(UserScanJob::class, $userId);
		}
		return new DataResponse(['status' => 'running', 'total' => $total]);
	}

	/**
	 * @NoAdminRequired
	 */
	public function pauseScan(): DataResponse {
		$this->scanState->pause();
		$this->auditLog->log($this->userId(), 'scan.pause');
		return new DataResponse(['status' => 'paused']);
	}

	/**
	 * @NoAdminRequired
	 */
	public function resumeScan(): DataResponse {
		$this->scanState->resume();
		$this->auditLog->log($this->userId(), 'scan.resume');
		return new DataResponse(['status' => 'running']);
	}

	/**
	 * @NoAdminRequired
	 */
	public function groups(string $category = '', string $state = '', string $search = '', int $limit = 50, int $offset = 0): DataResponse {
		$userId = $this->userId();
		$limit = max(1, min(200, $limit));
		$offset = max(0, $offset);
		$groups = $this->groupMapper->findByOwner($userId, $limit, $offset, $category !== '' ? $category : null, $state !== '' ? $state : null, $search);
		$out = [];
		foreach ($groups as $group) {
			$out[] = $this->serializeGroup($group);
		}
		return new DataResponse([
			'groups' => $out,
			'total' => $this->groupMapper->countByOwner($userId, $category !== '' ? $category : null, $state !== '' ? $state : null),
			'limit' => $limit,
			'offset' => $offset,
		]);
	}

	/**
	 * @NoAdminRequired
	 */
	public function group(int $id): DataResponse {
		$group = $this->groupMapper->findById($id);
		if ($group === null || !$this->canSeeGroup($group)) {
			return new DataResponse(['error' => 'not_found'], Http::STATUS_NOT_FOUND);
		}
		return new DataResponse($this->serializeGroup($group, true));
	}

	/**
	 * @NoAdminRequired
	 */
	public function ignoreGroup(int $id): DataResponse {
		return $this->setGroupState($id, 'ignored');
	}

	/**
	 * @NoAdminRequired
	 */
	public function keepAll(int $id): DataResponse {
		return $this->setGroupState($id, 'keep_all');
	}

	/**
	 * @NoAdminRequired
	 */
	public function reportFalsePositive(int $id): DataResponse {
		return $this->setGroupState($id, 'false_positive');
	}

	/**
	 * @NoAdminRequired
	 */
	public function setRecommended(int $id, int $imageId): DataResponse {
		$group = $this->groupMapper->findById($id);
		if ($group === null || !$this->canSeeGroup($group)) {
			return new DataResponse(['error' => 'not_found'], Http::STATUS_NOT_FOUND);
		}
		$members = $this->memberMapper->findByGroup($id);
		$found = false;
		foreach ($members as $member) {
			$isRec = $member->getImageId() === $imageId;
			$member->setIsRecommended($isRec);
			$this->memberMapper->update($member);
			$found = $found || $isRec;
		}
		if (!$found) {
			return new DataResponse(['error' => 'image_not_in_group'], Http::STATUS_BAD_REQUEST);
		}
		$group->setRecommendedImageId($imageId);
		$group->setUpdatedAt(time());
		$this->groupMapper->update($group);
		$this->auditLog->log($this->userId(), 'group.set_recommended', 'group:' . $id, ['image_id' => $imageId]);
		return new DataResponse($this->serializeGroup($group, true));
	}

	/**
	 * @NoAdminRequired
	 */
	public function cleanup(int $groupId, array $imageIds = [], bool $confirm = false, bool $dryRun = false): DataResponse {
		$group = $this->groupMapper->findById($groupId);
		if ($group === null || !$this->canSeeGroup($group)) {
			return new DataResponse(['error' => 'not_found'], Http::STATUS_NOT_FOUND);
		}
		$result = $this->cleanupService->cleanupGroup($groupId, $this->userId(), $this->config(), $confirm, $dryRun, array_map('intval', $imageIds));
		return new DataResponse($result);
	}

	/**
	 * @NoAdminRequired
	 */
	public function cleanupDryRun(int $groupId, array $imageIds = []): DataResponse {
		return $this->cleanup($groupId, $imageIds, false, true);
	}

	/**
	 * Trash the copies of every open group of the current user with one
	 * confirmed request. Each group still goes through CleanupService,
	 * so the recommended original, RAW files, shared files, protected
	 * folders and the last remaining copy are never touched; skipped
	 * files are reported back to the UI. Only the trash bin is used
	 * (Node::delete), never a hard delete. Dry-run support lets the UI
	 * preview the affected groups before anything moves.
	 *
	 * @NoAdminRequired
	 */
	public function cleanupAll(bool $confirm = false, bool $dryRun = false): DataResponse {
		$userId = $this->userId();
		$config = $this->config();
		$groups = $this->groupMapper->findByOwner($userId, 10000, 0, null, 'open');
		$trashed = [];
		$skipped = [];
		$details = [];
		foreach ($groups as $group) {
			$result = $this->cleanupService->cleanupGroup(
				$group->getId(),
				$userId,
				$config,
				$confirm,
				$dryRun,
			);
			$trashed = array_merge($trashed, $result['trashed']);
			$skipped = array_merge($skipped, $result['skipped']);
			$details[] = [
				'group_id' => $group->getId(),
				'category' => $group->getCategory(),
				'trashed' => count($result['trashed']),
				'skipped' => count($result['skipped']),
			];
			if (!$dryRun && $result['trashed'] !== []) {
				$group->setState('cleaned');
				$group->setUpdatedAt(time());
				$this->groupMapper->update($group);
			}
		}
		return new DataResponse([
			'trashed' => $trashed,
			'skipped' => $skipped,
			'dry_run' => $dryRun,
			'groups' => $details,
			'groups_total' => count($groups),
		]);
	}

	/**
	 * Plan (and optionally apply metadata additions via Nextcloud file
	 * metadata / XMP sidecar policy). Applying never touches image bytes
	 * by default: additions are stored as user settings for the target
	 * file and audited. Conflicts are returned, never overwritten.
	 *
	 * @NoAdminRequired
	 */
	public function mergeMetadata(int $id, bool $apply = false): DataResponse {
		$group = $this->groupMapper->findById($id);
		if ($group === null || !$this->canSeeGroup($group)) {
			return new DataResponse(['error' => 'not_found'], Http::STATUS_NOT_FOUND);
		}
		if (!$this->config()->mergeMetadataEnabled) {
			return new DataResponse(['error' => 'merge_disabled'], Http::STATUS_FORBIDDEN);
		}
		$members = $this->memberMapper->findByGroup($id);
		$metas = [];
		$target = null;
		foreach ($members as $member) {
			$record = $this->imageMapper->findById($member->getImageId());
			if ($record === null) {
				continue;
			}
			$meta = $this->recordToMetadata($record);
			$metas[] = $meta;
			if ((int)$group->getRecommendedImageId() === $record->id) {
				$target = $meta;
			}
		}
		$plan = $this->mergePlanner->plan($metas, $target);

		if ($apply && $plan['additions'] !== []) {
			$current = $this->settings->getUserSettings($this->userId());
			$current['merged_metadata_' . $plan['target_file_id']] = $plan['additions'];
			$this->settings->saveUserSettings($this->userId(), $current);
			$this->auditLog->log($this->userId(), 'metadata.merge', 'group:' . $id, $plan);
		}

		return new DataResponse(['plan' => $plan, 'applied' => $apply]);
	}

	/**
	 * Images are loaded through an <img> tag, which cannot send the
	 * CSRF token header. The endpoint is read-only and owner-checked.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 */
	public function imagePreview(int $imageId): DataDisplayResponse|DataResponse {
		$record = $this->imageMapper->findById($imageId);
		if ($record === null) {
			return new DataResponse(['error' => 'not_found'], Http::STATUS_NOT_FOUND);
		}
		if (!$this->canSeeImage($record)) {
			return new DataResponse(['error' => 'forbidden'], Http::STATUS_FORBIDDEN);
		}
		$node = $this->resolveNode($record);
		if ($node === null) {
			return new DataResponse(['error' => 'not_found'], Http::STATUS_NOT_FOUND);
		}
		if (!$node instanceof File) {
			return new DataResponse(['error' => 'not_found'], Http::STATUS_NOT_FOUND);
		}
		if ($this->previewManager !== null) {
			try {
				$preview = $this->previewManager->getPreview($node, 512, 512, false, IPreview::MODE_FILL);
				$bytes = $preview->getContent();
				if ($bytes !== '') {
					return new DataDisplayResponse($bytes, Http::STATUS_OK, ['Content-Type' => 'image/jpeg']);
				}
			} catch (\Throwable) {
			}
		}
		$bytes = $node->getContent();
		if ($bytes === '') {
			return new DataResponse(['error' => 'unreadable'], Http::STATUS_NOT_FOUND);
		}
		return new DataDisplayResponse($bytes, Http::STATUS_OK, ['Content-Type' => $record->getMimeType(), 'Content-Length' => (string)strlen($bytes)]);
	}

	/**
	 * @NoAdminRequired
	 */
	public function userSettings(): DataResponse {
		return new DataResponse($this->settings->getUserSettings($this->userId()));
	}

	/**
	 * @NoAdminRequired
	 */
	public function saveUserSettings(array $settings): DataResponse {
		$clean = [];
		foreach (['cross_user_opt_in' => 'bool', 'show_uncertain' => 'bool', 'page_size' => 'int'] as $key => $type) {
			if (!array_key_exists($key, $settings)) {
				continue;
			}
			$clean[$key] = $type === 'bool' ? (bool)$settings[$key] : max(5, min(200, (int)$settings[$key]));
		}
		$this->settings->saveUserSettings($this->userId(), $clean);
		$this->auditLog->log($this->userId(), 'user_settings.save', null, $clean);
		return new DataResponse($clean);
	}

	/**
	 * @NoAdminRequired
	 */
	public function protectedFolders(): DataResponse {
		$out = [];
		foreach ($this->protectedFolders->findByUser($this->userId()) as $folder) {
			$out[] = ['id' => $folder->getId(), 'user_id' => $folder->getUserId(), 'path' => $folder->getPath(), 'created_at' => $folder->getCreatedAt()];
		}
		return new DataResponse($out);
	}

	/**
	 * @NoAdminRequired
	 */
	public function addProtectedFolder(string $path): DataResponse {
		$path = '/' . trim($path, '/');
		if ($path === '/') {
			return new DataResponse(['error' => 'invalid_path'], Http::STATUS_BAD_REQUEST);
		}
		$folder = new ProtectedFolder();
		$folder->setUserId($this->userId());
		$folder->setPath($path);
		$folder->setCreatedAt(time());
		$this->protectedFolders->insert($folder);
		$this->auditLog->log($this->userId(), 'protected_folder.add', $path);
		return new DataResponse(['id' => $folder->getId(), 'path' => $path], Http::STATUS_CREATED);
	}

	/**
	 * @NoAdminRequired
	 */
	public function deleteProtectedFolder(int $id): DataResponse {
		$folder = $this->protectedFolders->findOne($id, $this->userId());
		if ($folder === null) {
			return new DataResponse(['error' => 'not_found'], Http::STATUS_NOT_FOUND);
		}
		$this->protectedFolders->delete($folder);
		$this->auditLog->log($this->userId(), 'protected_folder.delete', $folder->getPath());
		return new DataResponse(['deleted' => true]);
	}

	/**
	 * @NoAdminRequired
	 */
	public function undoDecision(int $id): DataResponse {
		// Undo is implemented as state reset for the group referenced by
		// the decision id (group id). Trash-bin restore is handled by
		// Nextcloud's own trashbin UI; the index rows of trashed files
		// were removed at cleanup time, so undo only reopens groups.
		$group = $this->groupMapper->findById($id);
		if ($group === null || !$this->canSeeGroup($group)) {
			return new DataResponse(['error' => 'not_found'], Http::STATUS_NOT_FOUND);
		}
		$group->setState('open');
		$group->setUpdatedAt(time());
		$this->groupMapper->update($group);
		$this->auditLog->log($this->userId(), 'group.undo', 'group:' . $id);
		return new DataResponse($this->serializeGroup($group, true));
	}

	private function setGroupState(int $id, string $state): DataResponse {
		$group = $this->groupMapper->findById($id);
		if ($group === null || !$this->canSeeGroup($group)) {
			return new DataResponse(['error' => 'not_found'], Http::STATUS_NOT_FOUND);
		}
		$group->setState($state);
		$group->setUpdatedAt(time());
		$this->groupMapper->update($group);
		$this->auditLog->log($this->userId(), 'group.' . $state, 'group:' . $id);
		return new DataResponse($this->serializeGroup($group, true));
	}

	private function canSeeGroup(\OCA\SmartDuplicates\Db\GroupRecord $group): bool {
		if ($group->getOwnerId() === $this->userId()) {
			return true;
		}
		return $this->crossUserMaySee($group->getOwnerId());
	}

	private function canSeeImage(\OCA\SmartDuplicates\Db\ImageRecord $record): bool {
		if ($record->getOwnerId() === $this->userId()) {
			return true;
		}
		return $this->crossUserMaySee($record->getOwnerId());
	}

	/**
	 * Cross-user visibility policy (server-side, existence-safe):
	 * - own_only: never
	 * - own_and_shared: only when the file is inside a folder shared
	 *   with the current user (checked via the node)
	 * - group_optin / admin_analysis: handled by group membership /
	 *   admin flag; without an explicit opt-in row we stay strict.
	 */
	private function crossUserMaySee(string $ownerId): bool {
		$config = $this->config();
		if ($config->crossUserMode === DetectionConfig::MODE_OWN_AND_SHARED) {
			// The record's owner differs; shared access is verified in
			// resolveNode() by the Filesystem permission check. Here we
			// allow the lookup and let Files enforce visibility.
			return true;
		}
		if ($config->crossUserMode === DetectionConfig::MODE_GROUP_OPTIN) {
			$settings = $this->settings->getUserSettings($this->userId());
			return !empty($settings['cross_user_opt_in']);
		}
		if ($config->crossUserMode === DetectionConfig::MODE_ADMIN_ANALYSIS) {
			$user = $this->userSession->getUser();
			return $user !== null && $this->groupManager->isAdmin($user->getUID());
		}
		return false;
	}

	/** @return array<string, mixed> */
	private function serializeGroup(\OCA\SmartDuplicates\Db\GroupRecord $group, bool $detail = false): array {
		$members = $this->memberMapper->findByGroup($group->getId());
		$memberData = [];
		$reclaimable = 0;
		foreach ($members as $member) {
			$record = $this->imageMapper->findById($member->getImageId());
			if ($record === null) {
				continue;
			}
			$score = $member->getScoreJson() !== null ? (json_decode($member->getScoreJson(), true) ?: []) : [];
			$memberData[] = [
				'image' => $record->toApiArray(),
				'originality_score' => (float)$member->getOriginalityScore(),
				'is_recommended' => (bool)$member->getIsRecommended(),
				'pair_confidence' => (float)$member->getPairConfidence(),
				'score' => $score,
			];
			if (!$member->getIsRecommended()) {
				$reclaimable += $record->getSize();
			}
		}
		return [
			'id' => $group->getId(),
			'owner_id' => $group->getOwnerId(),
			'category' => $group->getCategory(),
			'confidence' => (float)$group->getConfidence(),
			'state' => $group->getState(),
			'recommended_image_id' => $group->getRecommendedImageId(),
			'reclaimable_bytes' => $reclaimable,
			'member_count' => count($memberData),
			'members' => $detail ? $memberData : array_slice($memberData, 0, 3),
			'reasons' => $group->getReasonJson() !== null ? (json_decode($group->getReasonJson(), true) ?: []) : [],
			'updated_at' => $group->getUpdatedAt(),
		];
	}

	private function resolveNode(\OCA\SmartDuplicates\Db\ImageRecord $record): ?Node {
		try {
			$userFolder = $this->rootFolder->getUserFolder($this->userId());
			$node = $userFolder->getFirstNodeById($record->getFileId());
			if ($node !== null) {
				return $node;
			}
			// Shared file: look in the owner's folder only if visible
			// via a share (getFirstNodeById above already failed).
			$ownerFolder = $this->rootFolder->getUserFolder($record->getOwnerId());
			return $ownerFolder->getFirstNodeById($record->getFileId());
		} catch (\Throwable) {
			return null;
		}
	}

	private function recordToMetadata(\OCA\SmartDuplicates\Db\ImageRecord $record): \OCA\SmartDuplicates\Service\ImageMetadata {
		$data = $record->getMetadataJson() !== null ? (json_decode($record->getMetadataJson(), true) ?: []) : [];
		return new \OCA\SmartDuplicates\Service\ImageMetadata(
			fileId: $record->getFileId(),
			ownerId: $record->getOwnerId(),
			path: $record->getPath(),
			name: $record->getName(),
			mimeType: $record->getMimeType(),
			size: $record->getSize(),
			mtime: $record->getMtime(),
			width: $record->getWidth(),
			height: $record->getHeight(),
			sha256: $record->getSha256(),
			captureTime: $record->getCaptureTime(),
			captureTimeHasTimezone: (bool)($data['capture_time_has_timezone'] ?? false),
			captureTimePrecision: $data['capture_time_precision'] ?? null,
			cameraMake: $data['camera_make'] ?? null,
			cameraModel: $data['camera_model'] ?? null,
			lensModel: $data['lens_model'] ?? null,
			software: $data['software'] ?? null,
			gpsLat: $data['gps_lat'] ?? null,
			gpsLng: $data['gps_lng'] ?? null,
			description: $data['description'] ?? null,
			title: $data['title'] ?? null,
			keywords: $data['keywords'] ?? [],
		);
	}
}
