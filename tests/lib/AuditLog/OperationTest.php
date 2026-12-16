<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Tests\Officeonline\AuditLog;

use OCA\Officeonline\AuditLog\Operation;
use Test\TestCase;

class OperationTest extends TestCase {
	public function testNullParameterBecomesEmptyString(): void {
		$event = Operation::AdminSettingsUpdated->event('Settings changed: %s', ['changedKeys' => null]);

		$this->assertSame(['changedKeys' => ''], $event->getParameters());
	}
}
