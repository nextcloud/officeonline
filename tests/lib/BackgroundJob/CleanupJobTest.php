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

	public function testAsksForBatchesOf500(): void {
		$this->wopiMapper->expects($this->exactly(2))->method('getExpiredTokenIds')->with(500)
			->willReturnOnConsecutiveCalls([1, 2], []);
		$this->wopiMapper->expects($this->once())->method('deleteByIds')->with([1, 2]);

		$this->runJob(new CleanupJob($this->time, $this->wopiMapper));
	}

	public function testDoesNothingWithoutExpiredTokens(): void {
		$this->wopiMapper->method('getExpiredTokenIds')->willReturn([]);
		$this->wopiMapper->expects($this->never())->method('deleteByIds');

		$this->runJob(new CleanupJob($this->time, $this->wopiMapper));
	}
}
