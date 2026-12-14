<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Officeonline\BackgroundJob;

use OCA\Officeonline\Db\WopiLock;
use OCA\Officeonline\Db\WopiLockMapper;
use OCA\Officeonline\Db\WopiMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;

class CleanupJob extends TimedJob {
	private const BATCH_SIZE = 500;

	private WopiMapper $wopiMapper;
	private WopiLockMapper $wopiLockMapper;

	public function __construct(ITimeFactory $time, WopiMapper $wopiMapper, WopiLockMapper $wopiLockMapper) {
		parent::__construct($time);
		$this->wopiMapper = $wopiMapper;
		$this->wopiLockMapper = $wopiLockMapper;

		$this->setInterval(3600);
		// The first run on an existing install may clear a large backlog.
		$this->setTimeSensitivity(self::TIME_INSENSITIVE);
	}

	/**
	 * Delete expired locks, then expired tokens, a batch at a time until none
	 * are left.
	 */
	protected function run($argument): void {
		$now = $this->time->getTime();
		while (($locks = $this->wopiLockMapper->findOld($now, self::BATCH_SIZE)) !== []) {
			$ids = array_map(static fn (WopiLock $lock): string => $lock->getId(), $locks);
			$this->wopiLockMapper->deleteExpiredByIds($ids, $now);
		}

		while (($ids = $this->wopiMapper->getExpiredTokenIds(self::BATCH_SIZE)) !== []) {
			$this->wopiMapper->deleteByIds($ids);
		}
	}
}
