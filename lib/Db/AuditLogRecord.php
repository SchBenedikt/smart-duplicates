<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Append-only audit trail: scans, decisions, cleanups, merges, undos.
 *
 * @method int getId()
 * @method void setId(int $id)
 * @method string getUserId()
 * @method void setUserId(string $v)
 * @method string getAction()
 * @method void setAction(string $v)
 * @method ?string getSubject()
 * @method void setSubject(?string $v)
 * @method ?string getDetailsJson()
 * @method void setDetailsJson(?string $v)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $v)
 */
class AuditLogRecord extends Entity {
	public string $userId = '';
	public string $action = '';
	public ?string $subject = null;
	public ?string $detailsJson = null;
	public int $createdAt = 0;
}
