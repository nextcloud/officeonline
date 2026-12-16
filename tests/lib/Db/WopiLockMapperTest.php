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
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\MockObject\MockObject;
use Test\TestCase;

/**
 * @group DB
 */
class WopiLockMapperTest extends TestCase {
	private const FILE_ID = 987654321;

	private int $now;
	private WopiLockMapper $mapper;

	protected function setUp(): void {
		parent::setUp();
		$this->now = time();
		/** @var ITimeFactory&MockObject $time */
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn($this->now);
		$this->mapper = new WopiLockMapper(Server::get(IDBConnection::class), $time);
		$this->deleteLocks();
	}

	protected function tearDown(): void {
		$this->deleteLocks();
		parent::tearDown();
	}

	private function deleteLocks(): void {
		$qb = Server::get(IDBConnection::class)->getQueryBuilder();
		$qb->delete('officeonline_locks')
			->where($qb->expr()->eq('file_id', $qb->createNamedParameter(self::FILE_ID)))
			->executeStatement();
	}

	private function insertLock(int $validBy, string $value = 'lock-a'): WopiLock {
		$lock = new WopiLock();
		$lock->setId(Helper::getGuid());
		$lock->setUserId('user');
		$lock->setTokenId('1');
		$lock->setFileId(self::FILE_ID);
		$lock->setValidBy($validBy);
		$lock->setValue($value);
		return $this->mapper->insert($lock);
	}

	private function countLocks(): int {
		$qb = Server::get(IDBConnection::class)->getQueryBuilder();
		$qb->select($qb->func()->count('*'))
			->from('officeonline_locks')
			->where($qb->expr()->eq('file_id', $qb->createNamedParameter(self::FILE_ID)));
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}

	public function testFindReturnsNullWithoutLock(): void {
		$this->assertNull($this->mapper->find(self::FILE_ID));
	}

	public function testFindReturnsValidLock(): void {
		$this->insertLock($this->now + 1800);

		$lock = $this->mapper->find(self::FILE_ID);

		$this->assertNotNull($lock);
		$this->assertSame('lock-a', $lock->getValue());
	}

	public function testLockExpiringNowIsStillValid(): void {
		$this->insertLock($this->now);

		$this->assertNotNull($this->mapper->find(self::FILE_ID));
		$this->assertSame(1, $this->countLocks());
	}

	public function testFindDeletesExpiredLock(): void {
		$this->insertLock($this->now - 1);

		$this->assertNull($this->mapper->find(self::FILE_ID));
		$this->assertSame(0, $this->countLocks());
	}

	public function testFindKeepsLockRefreshedBeforeTheDelete(): void {
		$lock = $this->insertLock($this->now - 1);
		/** @var ITimeFactory&MockObject $time */
		$time = $this->createMock(ITimeFactory::class);
		// find() reads the clock after loading the row, so refresh it right then.
		$time->method('getTime')->willReturnCallback(function () use ($lock): int {
			$lock->setValidBy($this->now + 1800);
			$this->mapper->update($lock);
			return $this->now;
		});
		$mapper = new WopiLockMapper(Server::get(IDBConnection::class), $time);

		$found = $mapper->find(self::FILE_ID);

		$this->assertNotNull($found);
		$this->assertSame($this->now + 1800, $found->getValidBy());
		$this->assertSame(1, $this->countLocks());
	}

	public function testExpiredLockDoesNotBlockNewLock(): void {
		$this->insertLock($this->now - 1, 'lock-a');

		$this->assertNull($this->mapper->find(self::FILE_ID));
		$this->insertLock($this->now + 1800, 'lock-b');

		$this->assertSame('lock-b', $this->mapper->find(self::FILE_ID)->getValue());
	}
}
