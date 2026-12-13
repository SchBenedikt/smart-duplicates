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

class GroupMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'smartdup_groups', GroupRecord::class);
	}

	public function findById(int $id): ?GroupRecord {
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')->from($this->getTableName())
				->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
			return $this->findEntity($qb);
		} catch (\Exception) {
			return null;
		}
	}

	/**
	 * Paged group list for one owner.
	 *
	 * @return GroupRecord[]
	 */
	public function findByOwner(string $ownerId, int $limit = 50, int $offset = 0, ?string $category = null, ?string $state = null, string $search = ''): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('owner_id', $qb->createNamedParameter($ownerId)))
			->orderBy('confidence', 'DESC')
			->addOrderBy('id', 'ASC')
			->setMaxResults($limit)->setFirstResult($offset);
		if ($category !== null && $category !== '') {
			$qb->andWhere($qb->expr()->eq('category', $qb->createNamedParameter($category)));
		}
		if ($state !== null && $state !== '') {
			$qb->andWhere($qb->expr()->eq('state', $qb->createNamedParameter($state)));
		}
		return $this->findEntities($qb);
	}

	public function countByOwner(string $ownerId, ?string $category = null, ?string $state = null): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'cnt'))->from($this->getTableName())
			->where($qb->expr()->eq('owner_id', $qb->createNamedParameter($ownerId)));
		if ($category !== null && $category !== '') {
			$qb->andWhere($qb->expr()->eq('category', $qb->createNamedParameter($category)));
		}
		if ($state !== null && $state !== '') {
			$qb->andWhere($qb->expr()->eq('state', $qb->createNamedParameter($state)));
		}
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();
		return (int)($row['cnt'] ?? 0);
	}

	/**
	 * Sum of sizes of all non-recommended members of open groups.
	 * Done in SQL via a join so the dashboard stays cheap.
	 */
	public function reclaimableBytes(string $ownerId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->func()->sum('i.size'), 'total')
			->from('smartdup_groups', 'g')
			->innerJoin('g', 'smartdup_group_members', 'm', $qb->expr()->eq('m.group_id', 'g.id'))
			->innerJoin('m', 'smartdup_images', 'i', $qb->expr()->eq('i.id', 'm.image_id'))
			->where($qb->expr()->eq('g.owner_id', $qb->createNamedParameter($ownerId)))
			->andWhere($qb->expr()->eq('g.state', $qb->createNamedParameter('open')))
			->andWhere($qb->expr()->eq('m.is_recommended', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();
		return (int)($row['total'] ?? 0);
	}

	public function deleteAllForOwner(string $ownerId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('owner_id', $qb->createNamedParameter($ownerId)));
		$qb->executeStatement();
	}
}
