<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Settings;

use OCA\SmartDuplicates\AppInfo\Application;
use OCA\SmartDuplicates\Db\SettingsMapper;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IInitialStateService;
use OCP\Settings\ISettings;
use OCP\Util;

class AdminSettings implements ISettings {
	public function __construct(
		private readonly SettingsMapper $settings,
		private readonly IInitialStateService $initialState,
	) {
	}

	public function getForm(): TemplateResponse {
		Util::addScript(Application::APP_ID, 'smart_duplicates-admin');
		Util::addStyle(Application::APP_ID, 'smart_duplicates-admin');
		$this->initialState->provideInitialState(
			Application::APP_ID,
			'admin_config',
			$this->settings->getAdminConfig()->toArray(),
		);
		return new TemplateResponse(Application::APP_ID, 'admin', [], TemplateResponse::RENDER_AS_BLANK);
	}

	public function getSection(): string {
		return 'smart_duplicates';
	}

	public function getPriority(): int {
		return 10;
	}
}
