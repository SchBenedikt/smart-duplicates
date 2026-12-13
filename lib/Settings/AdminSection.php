<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Settings;

use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Settings\IIconSection;

class AdminSection implements IIconSection {
	public function __construct(
		private readonly IL10N $l10n,
		private readonly IURLGenerator $url,
	) {
	}

	public function getID(): string {
		return 'smart_duplicates';
	}

	public function getName(): string {
		return $this->l10n->t('Smart Duplicates');
	}

	public function getPriority(): int {
		return 50;
	}

	public function getIcon(): string {
		// The settings navigation shows the icon as a plain image and inverts
		// it in dark mode. A black icon stays visible in the light theme.
		return $this->url->imagePath('smart_duplicates', 'settings.svg');
	}
}
