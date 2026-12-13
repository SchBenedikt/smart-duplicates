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

class ImageMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'smartdup_images', ImageRecord::class);
	}

	public function findByFileId(int $fileId): ?ImageRecord {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)));
		try {
			return $this->findEntity($qb);
		} catch (\Exception) {
			return null;
		}
	}

	public function findById(int $id): ?ImageRecord {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		try {
			return $this->findEntity($qb);
		} catch (\Exception) {
			return null;
		}
	}

	/**
	 * Images that still need indexing for one owner, oldest file first.
	 * Keyset pagination on (mtime, file_id) keeps this O(batch) even for
	 * million-file instances; no full table loads.
	 *
	 * @return ImageRecord[]
	 */
	public function findPendingByOwner(string $ownerId, int $limit, ?int $afterMtime = null, ?int $afterFileId = null): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('owner_id', $qb->createNamedParameter($ownerId)))
			->andWhere($qb->expr()->eq('status', $qb->createNamedParameter('pending')))
			->orderBy('mtime', 'ASC')
			->addOrderBy('file_id', 'ASC')
			->setMaxResults($limit);
		if ($afterMtime !== null && $afterFileId !== null) {
			$qb->andWhere($qb->expr()->orX(
				$qb->expr()->gt('mtime', $qb->createNamedParameter($afterMtime, IQueryBuilder::PARAM_INT)),
				$qb->expr()->andX(
					$qb->expr()->eq('mtime', $qb->createNamedParameter($afterMtime, IQueryBuilder::PARAM_INT)),
					$qb->expr()->gt('file_id', $qb->createNamedParameter($afterFileId, IQueryBuilder::PARAM_INT)),
				),
			));
		}
		return $this->findEntities($qb);
	}

	/** @return ImageRecord[] */
	public function findByOwner(string $ownerId, int $limit = 1000, int $offset = 0): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('owner_id', $qb->createNamedParameter($ownerId)))
			->orderBy('file_id', 'ASC')
			->setMaxResults($limit)->setFirstResult($offset);
		return $this->findEntities($qb);
	}

	/**
	 * All indexed images of an owner that carry a pHash, streamed in
	 * pages. Callers must process page by page (never load everything).
	 *
	 * @return ImageRecord[]
	 */
	public function findHashedByOwner(string $ownerId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('owner_id', $qb->createNamedParameter($ownerId)))
			->andWhere($qb->expr()->isNotNull('phash64'))
			->orderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	/**
	 * MIH bucket lookup in SQL: images sharing one whole 16-bit pHash part.
	 *
	 * @return ImageRecord[]
	 */
	public function findByPhashPart(string $ownerId, int $part, int $value): array {
		$column = 'phash_part_' . $part;
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('owner_id', $qb->createNamedParameter($ownerId)))
			->andWhere($qb->expr()->eq($column, $qb->createNamedParameter($value, IQueryBuilder::PARAM_INT)));
		return $this->findEntities($qb);
	}

	/** @return ImageRecord[] */
	public function findBySha256(string $sha256, ?string $ownerId = null): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('sha256', $qb->createNamedParameter($sha256)));
		if ($ownerId !== null) {
			$qb->andWhere($qb->expr()->eq('owner_id', $qb->createNamedParameter($ownerId)));
		}
		return $this->findEntities($qb);
	}

	public function countByOwner(string $ownerId, ?string $status = null): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'cnt'))
			->from($this->getTableName())
			->where($qb->expr()->eq('owner_id', $qb->createNamedParameter($ownerId)));
		if ($status !== null) {
			$qb->andWhere($qb->expr()->eq('status', $qb->createNamedParameter($status)));
		}
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();
		return (int)($row['cnt'] ?? 0);
	}

	public function countPending(string $ownerId): int {
		return $this->countByOwner($ownerId, 'pending');
	}

	public function countIndexed(string $ownerId): int {
		return $this->countByOwner($ownerId, 'indexed');
	}

	public function countSkipped(string $ownerId): int {
		return $this->countByOwner($ownerId, 'skipped');
	}

	public function deleteByFileId(int $fileId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	public function deleteAllForOwner(string $ownerId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('owner_id', $qb->createNamedParameter($ownerId)));
		$qb->executeStatement();
	}
}
