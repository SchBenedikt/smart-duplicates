<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Cron;

use OCA\SmartDuplicates\Db\SettingsMapper;
use OCA\SmartDuplicates\Service\ScanService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Re-analyses files that changed since the last scan (queued by the
 * file-event listener) and rebuilds the owner's groups when the queue
 * is drained.
 */
class ReindexChangedJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private readonly ScanService $scanService,
		private readonly SettingsMapper $settings,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setInterval(60);
		$this->setTimeSensitivity(self::TIME_SENSITIVE);
	}

	protected function run($argument): void {
		$owner = is_array($argument) && isset($argument['owner']) ? (string)$argument['owner'] : '';
		if ($owner === '') {
			return;
		}
		$config = $this->settings->getAdminConfig();
		if (!$config->backgroundEnabled) {
			return;
		}
		try {
			$this->scanService->processPending($owner, $config, $config->batchSize, $config->maxJobSeconds);
			$mapper = \OCP\Server::get(\OCA\SmartDuplicates\Db\ImageMapper::class);
			if ($mapper->countPending($owner) === 0) {
				$this->scanService->rebuildGroups($owner, $config);
			}
		} catch (\Throwable $e) {
			$this->logger->warning('Smart Duplicates reindex failed: ' . $e->getMessage(), ['exception' => $e]);
		}
	}
}
