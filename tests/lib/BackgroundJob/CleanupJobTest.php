<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Tests\Officeonline\BackgroundJob;

use OCA\Officeonline\BackgroundJob\CleanupJob;
use OCA\Officeonline\Db\WopiMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use Test\TestCase;

class CleanupJobTest extends TestCase {
	/** @var WopiMapper&MockObject */
	private $wopiMapper;
	/** @var ITimeFactory&MockObject */
	private $time;

	protected function setUp(): void {
		parent::setUp();
		$this->wopiMapper = $this->createMock(WopiMapper::class);
		// A clock that stands still: only the number of expired rows ends a run.
		$this->time = $this->createMock(ITimeFactory::class);
		$this->time->method('getTime')->willReturn(1000000);
	}

	private function runJob(CleanupJob $job): void {
		self::invokePrivate($job, 'run', [null]);
	}

	public function testRunsInTheQuietHours(): void {
		$job = new CleanupJob($this->time, $this->wopiMapper);

		$this->assertFalse($job->isTimeSensitive());
	}

	public function testDeletesExpiredTokensUntilNoneAreLeft(): void {
		$this->wopiMapper->method('getExpiredTokenIds')
			->willReturnOnConsecutiveCalls(range(1, 500), range(501, 1000), [1001], []);
		$this->wopiMapper->expects($this->exactly(3))->method('deleteByIds');

		$this->runJob(new CleanupJob($this->time, $this->wopiMapper));
	}

	public function testKeepsDeletingPastManyBatchesWhileTimeIsLeft(): void {
		$batches = array_fill(0, 150, [1]);
		$batches[] = [];
		$this->wopiMapper->method('getExpiredTokenIds')->willReturnOnConsecutiveCalls(...$batches);
		$this->wopiMapper->expects($this->exactly(150))->method('deleteByIds');

		$this->runJob(new CleanupJob($this->time, $this->wopiMapper));
	}

	public function testStopsAfterOneBatchOnceTheTimeBudgetIsSpent(): void {
		$this->wopiMapper->method('getExpiredTokenIds')->willReturn(range(1, 500));
		$this->wopiMapper->expects($this->once())->method('deleteByIds')->with(range(1, 500));

		$this->runJob(new CleanupJob($this->time, $this->wopiMapper, 500, 0));
	}

	public function testAsksForBatchesOfTheConfiguredSize(): void {
		$this->wopiMapper->expects($this->exactly(2))->method('getExpiredTokenIds')->with(2)
			->willReturnOnConsecutiveCalls([1, 2], []);

		$this->runJob(new CleanupJob($this->time, $this->wopiMapper, 2));
	}
}
