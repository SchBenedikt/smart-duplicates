<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Controller;

use OCA\SmartDuplicates\AppInfo\Application;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IInitialStateService;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Util;

class PageController extends Controller {
	public function __construct(
		IRequest $request,
		private readonly IInitialStateService $initialState,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 */
	public function index(): TemplateResponse {
		Util::addScript(Application::APP_ID, 'smart_duplicates-main');
		Util::addStyle(Application::APP_ID, 'smart_duplicates-main');
		$this->initialState->provideInitialState(Application::APP_ID, 'userId', $this->userSession->getUser()?->getUID() ?? '');
		return new TemplateResponse(Application::APP_ID, 'main');
	}
}
