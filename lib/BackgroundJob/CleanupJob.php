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

	private WopiMapper $wopiMapper;

	public function __construct(ITimeFactory $time, WopiMapper $wopiMapper) {
		parent::__construct($time);
		$this->wopiMapper = $wopiMapper;

		$this->setInterval(3600);
		// The first run on an existing install may clear a large backlog.
		$this->setTimeSensitivity(self::TIME_INSENSITIVE);
	}

	/**
	 * Delete expired tokens a batch at a time until none are left.
	 */
	protected function run($argument): void {
		while (($ids = $this->wopiMapper->getExpiredTokenIds(self::BATCH_SIZE)) !== []) {
			$this->wopiMapper->deleteByIds($ids);
		}
	}
}
