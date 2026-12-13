<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\IDBConnection;

class AuditLogMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'smartdup_audit_log', AuditLogRecord::class);
	}

	/** @param array<string, mixed>|null $details */
	public function log(string $userId, string $action, ?string $subject = null, ?array $details = null): void {
		$record = new AuditLogRecord();
		$record->setUserId($userId);
		$record->setAction($action);
		$record->setSubject($subject);
		$record->setDetailsJson($details !== null ? json_encode($details) : null);
		$record->setCreatedAt(time());
		$this->insert($record);
	}
}
