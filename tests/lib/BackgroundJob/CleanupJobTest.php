<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Tests\Officeonline\BackgroundJob;

use OCA\Officeonline\BackgroundJob\CleanupJob;
use OCA\Officeonline\Db\WopiLock;
use OCA\Officeonline\Db\WopiLockMapper;
use OCA\Officeonline\Db\WopiMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use Test\TestCase;

class CleanupJobTest extends TestCase {
	/** @var WopiMapper&MockObject */
	private $wopiMapper;
	/** @var WopiLockMapper&MockObject */
	private $wopiLockMapper;
	/** @var ITimeFactory&MockObject */
	private $time;

	protected function setUp(): void {
		parent::setUp();
		$this->wopiMapper = $this->createMock(WopiMapper::class);
		$this->wopiLockMapper = $this->createMock(WopiLockMapper::class);
		$this->wopiLockMapper->method('findOld')->willReturn([]);
		$this->time = $this->createMock(ITimeFactory::class);
		$this->time->method('getTime')->willReturn(1000000);
	}

	private function runJob(CleanupJob $job): void {
		self::invokePrivate($job, 'run', [null]);
	}

	public function testRunsInTheQuietHours(): void {
		$job = new CleanupJob($this->time, $this->wopiMapper, $this->wopiLockMapper);

		$this->assertFalse($job->isTimeSensitive());
	}

	public function testDeletesExpiredTokensUntilNoneAreLeft(): void {
		$this->wopiMapper->method('getExpiredTokenIds')
			->willReturnOnConsecutiveCalls(range(1, 500), range(501, 1000), [1001], []);
		$this->wopiMapper->expects($this->exactly(3))->method('deleteByIds');

		$this->runJob(new CleanupJob($this->time, $this->wopiMapper, $this->wopiLockMapper));
	}

	public function testAsksForBatchesOf500(): void {
		$this->wopiMapper->expects($this->exactly(2))->method('getExpiredTokenIds')->with(500)
			->willReturnOnConsecutiveCalls([1, 2], []);
		$this->wopiMapper->expects($this->once())->method('deleteByIds')->with([1, 2]);

		$this->runJob(new CleanupJob($this->time, $this->wopiMapper, $this->wopiLockMapper));
	}

	public function testDoesNothingWithoutExpiredTokens(): void {
		$this->wopiMapper->method('getExpiredTokenIds')->willReturn([]);
		$this->wopiMapper->expects($this->never())->method('deleteByIds');

		$this->runJob(new CleanupJob($this->time, $this->wopiMapper, $this->wopiLockMapper));
	}

	private function lock(string $id): WopiLock {
		$lock = new WopiLock();
		$lock->setId($id);
		return $lock;
	}

	public function testDeletesExpiredLocksUntilNoneAreLeft(): void {
		$this->wopiLockMapper = $this->createMock(WopiLockMapper::class);
		$this->wopiLockMapper->expects($this->exactly(3))->method('findOld')->with(1000000, 500)
			->willReturnOnConsecutiveCalls([$this->lock('a'), $this->lock('b')], [$this->lock('c')], []);
		$deleted = [];
		$this->wopiLockMapper->method('deleteExpiredByIds')
			->willReturnCallback(function (array $ids, int $before) use (&$deleted): int {
				$deleted[] = [$ids, $before];
				return count($ids);
			});
		$this->wopiMapper->method('getExpiredTokenIds')->willReturn([]);

		$this->runJob(new CleanupJob($this->time, $this->wopiMapper, $this->wopiLockMapper));

		$this->assertSame([[['a', 'b'], 1000000], [['c'], 1000000]], $deleted);
	}
}
