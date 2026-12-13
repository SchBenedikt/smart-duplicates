<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Command;

use OCA\SmartDuplicates\Db\GroupMapper;
use OCA\SmartDuplicates\Db\ImageMapper;
use OCA\SmartDuplicates\Service\ScanStateService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class StatusCommand extends Command {
	public function __construct(
		private readonly ScanStateService $state,
		private readonly ImageMapper $imageMapper,
		private readonly GroupMapper $groupMapper,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('smart_duplicates:status')
			->setDescription('Show scan status and index statistics');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$snap = $this->state->snapshot();
		$output->writeln('Scan status: ' . $snap['status']);
		$output->writeln("Processed: {$snap['processed']} / {$snap['total']}");
		$output->writeln("Errors: {$snap['errors']}");
		$output->writeln('Rate: ' . $snap['rate_per_second'] . ' files/s, ETA ' . $snap['eta_seconds'] . 's');
		if (($snap['error_message'] ?? null) !== null) {
			$output->writeln('Error: ' . $snap['error_message']);
		}
		return self::SUCCESS;
	}
}
