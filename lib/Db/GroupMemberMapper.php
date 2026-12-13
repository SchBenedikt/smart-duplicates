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

class GroupMemberMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'smartdup_group_members', GroupMember::class);
	}

	/** @return GroupMember[] */
	public function findByGroup(int $groupId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('group_id', $qb->createNamedParameter($groupId, IQueryBuilder::PARAM_INT)))
			->orderBy('is_recommended', 'DESC')
			->addOrderBy('originality_score', 'DESC');
		return $this->findEntities($qb);
	}

	public function findByGroupAndImage(int $groupId, int $imageId): ?GroupMember {
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')->from($this->getTableName())
				->where($qb->expr()->eq('group_id', $qb->createNamedParameter($groupId, IQueryBuilder::PARAM_INT)))
				->andWhere($qb->expr()->eq('image_id', $qb->createNamedParameter($imageId, IQueryBuilder::PARAM_INT)));
			return $this->findEntity($qb);
		} catch (\Exception) {
			return null;
		}
	}

	/** @return GroupMember[] */
	public function findByImage(int $imageId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('image_id', $qb->createNamedParameter($imageId, IQueryBuilder::PARAM_INT)));
		return $this->findEntities($qb);
	}

	public function deleteByGroup(int $groupId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('group_id', $qb->createNamedParameter($groupId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	public function deleteByImage(int $imageId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('image_id', $qb->createNamedParameter($imageId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}
}
