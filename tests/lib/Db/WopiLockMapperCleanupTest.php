<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Tests\Officeonline\Db;

use OCA\Officeonline\Db\WopiLock;
use OCA\Officeonline\Db\WopiLockMapper;
use OCA\Officeonline\Helper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Server;
use Test\TestCase;

/**
 * @group DB
 */
class WopiLockMapperCleanupTest extends TestCase {
	private int $now;
	private WopiLockMapper $mapper;
	/** @var string[] */
	private array $createdIds = [];

	protected function setUp(): void {
		parent::setUp();
		$this->now = time();
		$this->mapper = Server::get(WopiLockMapper::class);
	}

	protected function tearDown(): void {
		$qb = Server::get(IDBConnection::class)->getQueryBuilder();
		$qb->delete('officeonline_locks')
			->where($qb->expr()->in('id', $qb->createNamedParameter($this->createdIds, IQueryBuilder::PARAM_STR_ARRAY)));
		$qb->executeStatement();
		parent::tearDown();
	}

	private function insertLock(int $validBy): WopiLock {
		$lock = new WopiLock();
		$lock->setId(Helper::getGuid());
		$lock->setTokenId('token');
		$lock->setUserId('user');
		$lock->setFileId(1);
		$lock->setValue('lock');
		$lock->setValidBy($validBy);
		$lock = $this->mapper->insert($lock);
		$this->createdIds[] = $lock->getId();
		return $lock;
	}

	private function exists(WopiLock $lock): bool {
		$qb = Server::get(IDBConnection::class)->getQueryBuilder();
		$qb->select('id')
			->from('officeonline_locks')
			->where($qb->expr()->eq('id', $qb->createNamedParameter($lock->getId())));
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();
		return $row !== false;
	}

	public function testDeletesExpiredLocks(): void {
		$expired = $this->insertLock($this->now - 60);

		$this->mapper->deleteExpiredByIds([$expired->getId()], $this->now);

		$this->assertFalse($this->exists($expired));
	}

	public function testKeepsALockRefreshedSinceItWasRead(): void {
		$refreshed = $this->insertLock($this->now + 1800);

		$this->mapper->deleteExpiredByIds([$refreshed->getId()], $this->now);

		$this->assertTrue($this->exists($refreshed));
	}
}
