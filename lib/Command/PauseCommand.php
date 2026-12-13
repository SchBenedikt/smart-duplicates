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

class PauseCommand extends Command {
	public function __construct(private readonly ScanStateService $state) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('smart_duplicates:pause')
			->setDescription('Pause the running scan');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$this->state->pause();
		$output->writeln('Scan paused.');
		return self::SUCCESS;
	}
}
