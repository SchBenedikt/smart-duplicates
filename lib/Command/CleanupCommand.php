<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Command;

use OCA\SmartDuplicates\Db\GroupMapper;
use OCA\SmartDuplicates\Db\SettingsMapper;
use OCA\SmartDuplicates\Service\CleanupService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class CleanupCommand extends Command {
	public function __construct(
		private readonly CleanupService $cleanupService,
		private readonly GroupMapper $groupMapper,
		private readonly SettingsMapper $settings,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('smart_duplicates:cleanup')
			->setDescription('Trash duplicates of all open groups of a user (requires --yes, honour --dry-run)')
			->addOption('user', null, InputOption::VALUE_REQUIRED, 'Nextcloud user id')
			->addOption('yes', null, InputOption::VALUE_NONE, 'Actually trash files (without this, nothing happens)')
			->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only report what would be trashed');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$user = (string)$input->getOption('user');
		if ($user === '') {
			$output->writeln('<error>--user is required</error>');
			return self::INVALID;
		}
		$yes = (bool)$input->getOption('yes');
		$dryRun = (bool)$input->getOption('dry-run');
		if (!$yes && !$dryRun) {
			$output->writeln('<error>Refusing to delete without --yes. Use --dry-run to preview.</error>');
			return self::FAILURE;
		}
		$config = $this->settings->getAdminConfig();
		$groups = $this->groupMapper->findByOwner($user, 10000, 0, null, 'open');
		$totalTrashed = 0;
		foreach ($groups as $group) {
			$result = $this->cleanupService->cleanupGroup(
				$group->getId(),
				$user,
				$config,
				$yes,
				$dryRun,
			);
			$totalTrashed += count($result['trashed']);
			$output->writeln("Group {$group->getId()} ({$group->getCategory()}): " . count($result['trashed']) . ' trashed, ' . count($result['skipped']) . ' skipped');
			foreach ($result['skipped'] as $skip) {
				$output->writeln('  skipped image ' . $skip['image_id'] . ': ' . implode(', ', $skip['reasons']));
			}
		}
		$output->writeln($dryRun ? "Dry run: {$totalTrashed} files would be trashed." : "Done: {$totalTrashed} files trashed.");
		return self::SUCCESS;
	}
}
