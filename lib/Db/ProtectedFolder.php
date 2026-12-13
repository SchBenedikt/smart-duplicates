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
 * @method string getPath()
 * @method void setPath(string $v)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $v)
 */
class ProtectedFolder extends Entity {
	public string $userId = '';
	public string $path = '';
	public int $createdAt = 0;
}
