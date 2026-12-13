<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Cron;

use OCA\SmartDuplicates\Db\AuditLogMapper;
use OCA\SmartDuplicates\Db\ImageMapper;
use OCA\SmartDuplicates\Db\SettingsMapper;
use OCA\SmartDuplicates\Service\ScanService;
use OCA\SmartDuplicates\Service\ScanStateService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;

/**
 * One-shot scan for a single user, started from the web UI.
 *
 * Processes the pending queue in a time-boxed slice, rebuilds the
 * duplicate groups and reschedules itself while images remain. Every
 * slice keeps the persisted scan state honest: the UI polls the
 * status and only sees "done" after the queue is empty.
 *
 * Argument: the user id (string).
 */
class UserScanJob extends QueuedJob {
	public function __construct(
		ITimeFactory $time,
		private readonly ScanService $scanService,
		private readonly ScanStateService $state,
		private readonly SettingsMapper $settings,
		private readonly ImageMapper $imageMapper,
		private readonly AuditLogMapper $auditLog,
		private readonly IJobList $jobList,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setAllowParallelRuns(false);
	}

	protected function run(mixed $argument): void {
		$owner = is_string($argument) ? $argument : '';
		if ($owner === '') {
			return;
		}

		$config = $this->settings->getAdminConfig();

		try {
			// The web request already called discover() and set the
			// state to running, so this job only has to work through
			// the pending queue in slices and rebuild the groups at
			// the end. If it is started without a preceding web
			// request, discover() first so nothing is silently skipped.

			$processed = $this->scanService->processPending(
				$owner,
				$config,
				$config->batchSize,
				$config->maxJobSeconds,
			);

			if ($this->state->isPaused()) {
				return;
			}

			$remaining = $this->imageMapper->countPending($owner);
			if ($remaining === 0) {
				$groups = $this->scanService->rebuildGroups($owner, $config);
				$this->state->finish();
				$this->auditLog->log($owner, 'scan.done', null, ['groups' => $groups]);
			} else {
				// Continue in the next cron slice until the queue is empty.
				$this->jobList->add(self::class, $owner);
			}
		} catch (\Throwable $e) {
			$this->logger->error('Smart Duplicates scan failed: ' . $e->getMessage(), ['exception' => $e]);
			$this->state->fail($e->getMessage());
		}
	}
}
