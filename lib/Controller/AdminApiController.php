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
use OCA\SmartDuplicates\Db\ImageMapper;
use OCA\SmartDuplicates\Db\SettingsMapper;
use OCA\SmartDuplicates\Service\ScanStateService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Admin-only API (no @NoAdminRequired attribute = admin required,
 * enforced by the AppFramework dispatcher).
 */
class AdminApiController extends Controller {
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly SettingsMapper $settings,
		private readonly ImageMapper $imageMapper,
		private readonly GroupMapper $groupMapper,
		private readonly AuditLogMapper $auditLog,
		private readonly ScanStateService $scanState,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	public function getConfig(): DataResponse {
		return new DataResponse([
			'config' => $this->settings->getAdminConfig()->toArray(),
			'scan' => $this->scanState->snapshot(),
		]);
	}

	public function saveConfig(array $config): DataResponse {
		try {
			$saved = $this->settings->saveAdminConfig($config);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
		$this->auditLog->log($this->userSession->getUser()?->getUID() ?? 'admin', 'admin.config.save', null, $saved->toArray());
		return new DataResponse(['config' => $saved->toArray()]);
	}

	public function resetIndex(string $userId, bool $confirm = false): DataResponse {
		if (!$confirm) {
			return new DataResponse(['error' => 'confirmation_required'], Http::STATUS_BAD_REQUEST);
		}
		$this->groupMapper->deleteAllForOwner($userId);
		$this->imageMapper->deleteAllForOwner($userId);
		$this->auditLog->log($this->userSession->getUser()?->getUID() ?? 'admin', 'admin.index.reset', $userId);
		return new DataResponse(['reset' => true, 'user_id' => $userId]);
	}
}
