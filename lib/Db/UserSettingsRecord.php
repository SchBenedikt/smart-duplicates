<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Db;

use OCP\AppFramework\Db\Entity;

/**
 * @method int getId()
 * @method void setId(int $id)
 * @method string getUserId()
 * @method void setUserId(string $v)
 * @method string getSettingsJson()
 * @method void setSettingsJson(string $v)
 */
class UserSettingsRecord extends Entity {
	public string $userId = '';
	public string $settingsJson = '{}';
}
