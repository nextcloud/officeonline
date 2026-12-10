<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Tests\Officeonline\AuditLog;

use OCA\Officeonline\AuditLog\Operation;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use Test\TestCase;

class OperationTest extends TestCase {
	private function assertOperation(string $expected, CriticalActionPerformedEvent $event): void {
		if (method_exists($event, 'getOperation')) {
			$this->assertSame($expected, $event->getOperation());
		}
	}

	public function operations(): array {
		return array_map(static fn (Operation $operation): array => [$operation], Operation::cases());
	}

	/**
	 * @dataProvider operations
	 */
	public function testOperationIdMatchesFormat(Operation $operation): void {
		$this->assertMatchesRegularExpression('/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/', $operation->value);
	}

	public function testEventCarriesMessageParametersAndOperation(): void {
		$event = Operation::AdminSettingsUpdated->event('Settings changed: %s', ['changedKeys' => 'wopi_url']);

		$this->assertSame('Settings changed: %s', $event->getLogMessage());
		$this->assertSame(['changedKeys' => 'wopi_url'], $event->getParameters());
		$this->assertFalse($event->getObfuscateParameters());
		$this->assertOperation('officeonline.admin_settings.updated', $event);
	}

	public function testNullParameterBecomesEmptyString(): void {
		$event = Operation::AdminSettingsUpdated->event('Settings changed: %s', ['changedKeys' => null]);

		$this->assertSame(['changedKeys' => ''], $event->getParameters());
	}
}
