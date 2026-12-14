<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Tests\Officeonline\Db;

use OCA\Officeonline\Db\Wopi;
use OCA\Officeonline\Db\WopiMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDBConnection;
use OCP\Security\ISecureRandom;
use OCP\Server;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Test\TestCase;

/**
 * @group DB
 */
class WopiMapperTest extends TestCase {
	private int $now;
	private WopiMapper $mapper;
	/** @var int[] */
	private array $createdIds = [];

	protected function setUp(): void {
		parent::setUp();
		$this->now = time();
		/** @var ITimeFactory&MockObject $time */
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn($this->now);
		$this->mapper = new WopiMapper(
			Server::get(IDBConnection::class),
			Server::get(ISecureRandom::class),
			$this->createMock(LoggerInterface::class),
			$time,
		);
	}

	protected function tearDown(): void {
		$this->mapper->deleteByIds($this->createdIds);
		parent::tearDown();
	}

	private function insertToken(int $expiry): Wopi {
		$wopi = $this->mapper->generateFileToken(1, 'owner', 'editor', 0, true, 'http://localhost/', null);
		$wopi->setExpiry($expiry);
		$this->mapper->update($wopi);
		$this->createdIds[] = $wopi->getId();
		return $wopi;
	}

	private function exists(Wopi $wopi): bool {
		$qb = Server::get(IDBConnection::class)->getQueryBuilder();
		$qb->select('id')
			->from('officeonline_wopi')
			->where($qb->expr()->eq('id', $qb->createNamedParameter($wopi->getId())));
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();
		return $row !== false;
	}

	public function testGetExpiredTokenIdsSkipsTokensInTheGracePeriodAndValidOnes(): void {
		$expired = $this->insertToken($this->now - 61);
		$inGracePeriod = $this->insertToken($this->now - 30);
		$valid = $this->insertToken($this->now + 3600);

		$ids = $this->mapper->getExpiredTokenIds(PHP_INT_MAX);

		$this->assertContains($expired->getId(), $ids);
		$this->assertNotContains($inGracePeriod->getId(), $ids);
		$this->assertNotContains($valid->getId(), $ids);
	}

	public function testGetExpiredTokenIdsHonorsTheLimit(): void {
		$this->insertToken($this->now - 3600);
		$this->insertToken($this->now - 3600);

		$this->assertCount(1, $this->mapper->getExpiredTokenIds(1));
	}

	public function testGetWopiForTokenRejectsExpiredTokenWithoutDeletingRows(): void {
		$expired = $this->insertToken($this->now - 3600);
		$otherExpired = $this->insertToken($this->now - 3600);

		$this->assertNull($this->mapper->getWopiForToken($expired->getToken()));
		$this->assertTrue($this->exists($expired));
		$this->assertTrue($this->exists($otherExpired));
	}

	public function testGetWopiForTokenReturnsValidToken(): void {
		$valid = $this->insertToken($this->now + 3600);

		$this->assertSame($valid->getId(), $this->mapper->getWopiForToken($valid->getToken())->getId());
	}

	public function testDeleteByIdsRemovesOnlyTheGivenTokens(): void {
		$expired = $this->insertToken($this->now - 3600);
		$valid = $this->insertToken($this->now + 3600);

		$this->mapper->deleteByIds([$expired->getId()]);

		$this->assertFalse($this->exists($expired));
		$this->assertTrue($this->exists($valid));
	}
}
