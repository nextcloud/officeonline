<?php

/**
 * SPDX-FileCopyrightText: 2019 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Officeonline\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

class WopiLockMapper extends QBMapper {
	private ITimeFactory $timeFactory;

	public function __construct(IDBConnection $db, ITimeFactory $timeFactory) {
		parent::__construct($db, 'officeonline_locks');
		$this->timeFactory = $timeFactory;
	}

	/**
	 * The lock held on a file. An expired lock is deleted and treated as absent.
	 */
	public function find(int $fileId): ?WopiLock {
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from('officeonline_locks')
			->where(
				$qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT))
			);
		$items = $this->findEntities($qb);
		/** @var WopiLock|null $lock */
		$lock = array_shift($items);
		if ($lock === null) {
			return null;
		}

		$now = $this->timeFactory->getTime();
		if ($lock->getValidBy() < $now) {
			if ($this->deleteExpiredByIds([$lock->getId()], $now) === 0) {
				// Refreshed or removed since it was read
				return $this->find($fileId);
			}
			return null;
		}

		return $lock;
	}


	/**
	 * @param int $validBy
	 * @param int $limit
	 * @param int $offset
	 * @return array|WopiLock[]
	 */
	public function findOld($validBy, $limit = null, $offset = null) {
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from('officeonline_locks')
			->where($qb->expr()->lt('valid_by', $qb->createNamedParameter($validBy, IQueryBuilder::PARAM_INT)))
			->setMaxResults($limit)
			->setFirstResult($offset);

		return $this->findEntities($qb);
	}

	/**
	 * Delete the given locks if they are still expired, so a lock refreshed
	 * since it was read is kept.
	 *
	 * @param string[] $ids
	 * @return int the number of deleted locks
	 */
	public function deleteExpiredByIds(array $ids, int $before): int {
		if ($ids === []) {
			return 0;
		}
		$qb = $this->db->getQueryBuilder();
		$qb->delete('officeonline_locks')
			->where($qb->expr()->in('id', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($qb->expr()->lt('valid_by', $qb->createNamedParameter($before, IQueryBuilder::PARAM_INT)));
		return $qb->executeStatement();
	}
}
