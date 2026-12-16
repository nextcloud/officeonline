<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Tests\Officeonline\Controller;

use OCA\Officeonline\AppConfig;
use OCA\Officeonline\Controller\SettingsController;
use OCA\Officeonline\WOPI\DiscoveryManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IL10N;
use OCP\IRequest;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Test\TestCase;

class SettingsControllerTest extends TestCase {
	/** @var array<string, string> */
	private array $stored = [];
	/** @var IEventDispatcher|MockObject */
	private $eventDispatcher;
	/** @var SettingsController */
	private $controller;

	public function setUp(): void {
		parent::setUp();
		$appConfig = $this->createMock(AppConfig::class);
		$appConfig->method('getAppValue')
			->willReturnCallback(fn (string $key): string => $this->stored[$key] ?? '');
		$appConfig->method('setAppValue')
			->willReturnCallback(function (string $key, string $value): void {
				$this->stored[$key] = $value;
			});
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);
		$this->controller = new SettingsController(
			'officeonline',
			$this->createMock(IRequest::class),
			$this->createMock(IL10N::class),
			$appConfig,
			$this->createMock(DiscoveryManager::class),
			$this->createMock(LoggerInterface::class),
			$this->eventDispatcher,
		);
	}

	public function testOnlyChangedKeysAreLogged(): void {
		$this->stored = ['wopi_url' => 'https://old.example.com', 'disable_certificate_verification' => ''];
		$events = [];
		$this->eventDispatcher->expects($this->once())
			->method('dispatchTyped')
			->willReturnCallback(static function (CriticalActionPerformedEvent $event) use (&$events): void {
				$events[] = $event;
			});

		$this->controller->setSettings('https://new.example.com', false, null, null, null, null, null);

		$this->assertSame('wopi_url', $events[0]->getParameters()['changedKeys']);
	}

	public function testUnchangedSaveLogsNothing(): void {
		$this->stored = ['wopi_url' => 'https://office.example.com', 'disable_certificate_verification' => 'yes'];
		$this->eventDispatcher->expects($this->never())->method('dispatchTyped');

		$this->controller->setSettings('https://office.example.com', true, null, null, null, null, null);
	}
}
