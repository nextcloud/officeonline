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
	/** @var AppConfig|MockObject */
	private $appConfig;
	/** @var IEventDispatcher|MockObject */
	private $eventDispatcher;
	/** @var SettingsController */
	private $controller;

	public function setUp(): void {
		parent::setUp();
		$this->appConfig = $this->createMock(AppConfig::class);
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);
		$this->controller = new SettingsController(
			'officeonline',
			$this->createMock(IRequest::class),
			$this->createMock(IL10N::class),
			$this->appConfig,
			$this->createMock(DiscoveryManager::class),
			$this->createMock(LoggerInterface::class),
			$this->eventDispatcher,
		);
	}

	private function assertOperation(string $expected, CriticalActionPerformedEvent $event): void {
		if (method_exists($event, 'getOperation')) {
			$this->assertSame($expected, $event->getOperation());
		}
	}

	public function testSetSettingsIsLogged(): void {
		$this->appConfig->method('getAppValue')->willReturnMap([
			['wopi_url', 'https://office.example.com'],
			['disable_certificate_verification', 'yes'],
		]);
		$events = [];
		$this->eventDispatcher->expects($this->once())
			->method('dispatchTyped')
			->willReturnCallback(static function (CriticalActionPerformedEvent $event) use (&$events): void {
				$events[] = $event;
			});

		$this->controller->setSettings('https://office.example.com', true, null, null, null, null, null);

		$this->assertSame('Office Online settings were changed: %s; server URL %s, certificate verification disabled %s', $events[0]->getLogMessage());
		$this->assertSame([
			'changedKeys' => 'wopi_url, disable_certificate_verification',
			'wopiUrl' => 'https://office.example.com',
			'certificateVerificationDisabled' => 'yes',
		], $events[0]->getParameters());
		$this->assertOperation('officeonline.admin_settings.updated', $events[0]);
	}

	public function testSetSettingsWithoutChangesLogsNothing(): void {
		$this->eventDispatcher->expects($this->never())->method('dispatchTyped');

		$this->controller->setSettings(null, null, null, null, null, null, null);
	}
}
