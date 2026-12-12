<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Officeonline\BackgroundJob;

use OCA\Officeonline\Db\WopiMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;

class CleanupJob extends TimedJob {
	private const BATCH_SIZE = 500;
	// Seconds one run may spend deleting. Rows left over are picked up next hour.
	private const TIME_BUDGET = 15;

	private WopiMapper $wopiMapper;
	private int $batchSize;
	private int $timeBudget;

	public function __construct(
		ITimeFactory $time,
		WopiMapper $wopiMapper,
		int $batchSize = self::BATCH_SIZE,
		int $timeBudget = self::TIME_BUDGET,
	) {
		parent::__construct($time);
		$this->wopiMapper = $wopiMapper;
		$this->batchSize = $batchSize;
		$this->timeBudget = $timeBudget;

		$this->setInterval(3600);
		$this->setTimeSensitivity(self::TIME_INSENSITIVE);
	}

	/**
	 * Delete expired tokens a batch at a time until none are left or the time
	 * budget is spent. At least one batch is deleted per run.
	 */
	protected function run($argument): void {
		$deadline = $this->time->getTime() + $this->timeBudget;
		do {
			$ids = $this->wopiMapper->getExpiredTokenIds($this->batchSize);
			if ($ids === []) {
				return;
			}
			$this->wopiMapper->deleteByIds($ids);
		} while ($this->time->getTime() < $deadline);
	}
}
