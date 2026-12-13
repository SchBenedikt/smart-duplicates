<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\AppInfo;

use OCA\SmartDuplicates\Listener\FileChangedListener;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Files\Events\Node\NodeCreatedEvent;
use OCP\Files\Events\Node\NodeDeletedEvent;
use OCP\Files\Events\Node\NodeRenamedEvent;
use OCP\Files\Events\Node\NodeWrittenEvent;

class Application extends App {
	public const APP_ID = 'smart_duplicates';

	public function __construct() {
		parent::__construct(self::APP_ID);
	}

	public function register(IRegistrationContext $context): void {
		$context->registerEventListener(NodeCreatedEvent::class, FileChangedListener::class);
		$context->registerEventListener(NodeWrittenEvent::class, FileChangedListener::class);
		$context->registerEventListener(NodeRenamedEvent::class, FileChangedListener::class);
		$context->registerEventListener(NodeDeletedEvent::class, FileChangedListener::class);
	}

	public function boot(IBootContext $context): void {
	}
}
