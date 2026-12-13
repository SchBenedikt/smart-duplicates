<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Command;

use OCA\SmartDuplicates\Service\ScanStateService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class ResumeCommand extends Command {
	public function __construct(private readonly ScanStateService $state) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('smart_duplicates:resume')
			->setDescription('Resume a paused scan');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$this->state->resume();
		$output->writeln('Scan resumed.');
		return self::SUCCESS;
	}
}
