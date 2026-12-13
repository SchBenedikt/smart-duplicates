<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

class ProtectedFolderMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'smartdup_protected_folders', ProtectedFolder::class);
	}

	/** @return ProtectedFolder[] */
	public function findByUser(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->orderBy('path', 'ASC');
		return $this->findEntities($qb);
	}

	public function findOne(int $id, string $userId): ?ProtectedFolder {
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')->from($this->getTableName())
				->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
				->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
			return $this->findEntity($qb);
		} catch (\Exception) {
			return null;
		}
	}

	/** True when $path is inside (or equals) any protected folder of the user. */
	public function isProtected(string $userId, string $path): bool {
		$normalized = '/' . trim($path, '/');
		foreach ($this->findByUser($userId) as $folder) {
			$prefix = '/' . trim($folder->path, '/');
			if ($normalized === $prefix || str_starts_with($normalized, $prefix . '/')) {
				return true;
			}
		}
		return false;
	}
}
