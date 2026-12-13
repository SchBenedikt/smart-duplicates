<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Command;

use OCA\SmartDuplicates\Db\SettingsMapper;
use OCA\SmartDuplicates\Service\ScanService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class AnalyzeCommand extends Command {
	public function __construct(
		private readonly ScanService $scanService,
		private readonly SettingsMapper $settings,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('smart_duplicates:analyze')
			->setDescription('Analyse pending images of a user and rebuild groups (no discovery)')
			->addOption('user', null, InputOption::VALUE_REQUIRED, 'Nextcloud user id');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$user = (string)$input->getOption('user');
		if ($user === '') {
			$output->writeln('<error>--user is required</error>');
			return self::INVALID;
		}
		$config = $this->settings->getAdminConfig();
		$total = 0;
		do {
			$n = $this->scanService->processPending($user, $config, $config->batchSize, $config->maxJobSeconds);
			$total += $n;
		} while ($n > 0);
		$groups = $this->scanService->rebuildGroups($user, $config);
		$output->writeln("Analysed {$total} images, {$groups} groups for {$user}.");
		return self::SUCCESS;
	}
}
