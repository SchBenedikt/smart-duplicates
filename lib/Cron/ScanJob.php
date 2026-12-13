<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Cron;

use OCA\SmartDuplicates\Db\SettingsMapper;
use OCA\SmartDuplicates\Service\DetectionConfig;
use OCA\SmartDuplicates\Service\ScanService;
use OCA\SmartDuplicates\Service\ScanStateService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Periodic indexing job. Runs for one user at a time (round-robin via
 * the persisted cursor), in batches, time-boxed, pausable. Rebuilds
 * duplicate groups for the processed owner afterwards.
 */
class ScanJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private readonly ScanService $scanService,
		private readonly ScanStateService $state,
		private readonly SettingsMapper $settings,
		private readonly IUserManager $userManager,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setInterval(5 * 60);
		$this->setTimeSensitivity(self::TIME_SENSITIVE);
	}

	protected function run($argument): void {
		$config = $this->settings->getAdminConfig();
		if (!$config->backgroundEnabled || $this->state->isPaused()) {
			return;
		}

		$owner = $this->nextOwner();
		if ($owner === null) {
			return;
		}

		try {
			if ($this->state->status() === 'idle' || $this->state->status() === 'done') {
				$this->state->start();
				$this->scanService->discover($owner, $config);
			}

			$processed = $this->scanService->processPending(
				$owner,
				$config,
				$config->batchSize,
				$config->maxJobSeconds,
			);

			if ($this->imageMapperPending($owner) === 0) {
				$this->scanService->rebuildGroups($owner, $config);
				$this->state->finish();
				$this->state->setCursor(null, null);
			} elseif ($processed === 0) {
				$this->state->finish();
			}
		} catch (\Throwable $e) {
			$this->logger->error('Smart Duplicates scan failed: ' . $e->getMessage(), ['exception' => $e]);
			$this->state->fail($e->getMessage());
		}
	}

	private function imageMapperPending(string $owner): int {
		// Cheap count without another mapper injection cycle.
		$mapper = \OCP\Server::get(\OCA\SmartDuplicates\Db\ImageMapper::class);
		return $mapper->countPending($owner);
	}

	private function nextOwner(): ?string {
		$last = $this->settings->getState('scan_last_owner');
		$users = [];
		$this->userManager->callForAllUsers(static function ($user) use (&$users): void {
			$users[] = $user->getUID();
		});
		if ($users === []) {
			return null;
		}
		sort($users);
		if ($last === '') {
			$next = $users[0];
		} else {
			$next = null;
			foreach ($users as $uid) {
				if ($uid > $last) {
					$next = $uid;
					break;
				}
			}
			$next ??= $users[0];
		}
		$this->settings->setState('scan_last_owner', $next);
		return $next;
	}
}
