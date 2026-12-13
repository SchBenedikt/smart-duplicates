<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Command;

use OCA\SmartDuplicates\Db\SettingsMapper;
use OCA\SmartDuplicates\Service\ScanService;
use OCA\SmartDuplicates\Service\ScanStateService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class ScanCommand extends Command {
	public function __construct(
		private readonly ScanService $scanService,
		private readonly SettingsMapper $settings,
		private readonly ScanStateService $state,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('smart_duplicates:scan')
			->setDescription('Index images and rebuild duplicate groups')
			->addOption('user', null, InputOption::VALUE_REQUIRED, 'Nextcloud user id');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$user = (string)$input->getOption('user');
		if ($user === '') {
			$output->writeln('<error>--user is required</error>');
			return self::INVALID;
		}
		$config = $this->settings->getAdminConfig();
		$this->state->start();
		$total = $this->scanService->discover($user, $config);
		$output->writeln("Discovered {$total} images for {$user}");
		$processed = 0;
		do {
			$n = $this->scanService->processPending($user, $config, $config->batchSize, $config->maxJobSeconds);
			$processed += $n;
			$output->writeln("Batch analysed: {$n} (total {$processed})");
		} while ($n > 0 && !$this->state->isPaused());
		$groups = $this->scanService->rebuildGroups($user, $config);
		$this->state->finish();
		$output->writeln("Done. {$groups} duplicate groups for {$user}.");
		return self::SUCCESS;
	}
}
