<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Command;

use OCA\SmartDuplicates\Db\GroupMapper;
use OCA\SmartDuplicates\Db\GroupMemberMapper;
use OCA\SmartDuplicates\Db\ImageMapper;
use OCA\SmartDuplicates\Service\ScanStateService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class ResetIndexCommand extends Command {
	public function __construct(
		private readonly ImageMapper $imageMapper,
		private readonly GroupMapper $groupMapper,
		private readonly GroupMemberMapper $memberMapper,
		private readonly ScanStateService $state,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('smart_duplicates:reset-index')
			->setDescription('Delete the hash index and groups of a user (requires --yes)')
			->addOption('user', null, InputOption::VALUE_REQUIRED, 'Nextcloud user id')
			->addOption('yes', null, InputOption::VALUE_NONE, 'Confirm deletion of the index (files are NOT touched)');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$user = (string)$input->getOption('user');
		if ($user === '') {
			$output->writeln('<error>--user is required</error>');
			return self::INVALID;
		}
		if (!(bool)$input->getOption('yes')) {
			$output->writeln('<error>Refusing without --yes. This only deletes index rows, never files.</error>');
			return self::FAILURE;
		}
		$this->groupMapper->deleteAllForOwner($user);
		$this->imageMapper->deleteAllForOwner($user);
		$this->state->setCursor(null, null);
		$output->writeln("Index reset for {$user}. Files were not touched.");
		return self::SUCCESS;
	}
}
