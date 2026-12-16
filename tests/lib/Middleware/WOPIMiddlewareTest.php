<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Tests\Officeonline\Middleware;

use OCA\Officeonline\Controller\WopiController;
use OCA\Officeonline\Db\Wopi;
use OCA\Officeonline\Db\WopiMapper;
use OCA\Officeonline\Middleware\WOPIMiddleware;
use OCP\AppFramework\Http;
use OCP\IConfig;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Test\TestCase;

class WOPIMiddlewareTest extends TestCase {
	/** @var IConfig&MockObject */
	private $config;
	/** @var IRequest&MockObject */
	private $request;
	/** @var WopiMapper&MockObject */
	private $wopiMapper;
	/** @var WopiController&MockObject */
	private $controller;
	private WOPIMiddleware $middleware;

	protected function setUp(): void {
		parent::setUp();
		$this->config = $this->createMock(IConfig::class);
		$this->config->method('getAppValue')->willReturn('');
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParam')->willReturnMap([
			['fileId', null, '42_instance'],
			['access_token', null, 'token'],
		]);
		$this->wopiMapper = $this->createMock(WopiMapper::class);
		$this->controller = $this->createMock(WopiController::class);
		$this->middleware = new WOPIMiddleware($this->config, $this->request, $this->wopiMapper, $this->createMock(LoggerInterface::class));
	}

	private function wopiForFile(int $fileId): Wopi {
		return Wopi::fromParams(['fileid' => $fileId]);
	}

	/**
	 * The status code the middleware answers with, or null if the request passes.
	 */
	private function statusFor(): ?int {
		try {
			$this->middleware->beforeController($this->controller, 'checkFileInfo');
			return null;
		} catch (\Exception $e) {
			return $this->middleware->afterException($this->controller, 'checkFileInfo', $e)->getStatus();
		}
	}

	public function testUnknownTokenAnswers401(): void {
		$this->wopiMapper->method('getWopiForToken')->willReturn(null);

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->statusFor());
	}

	public function testTokenForAnotherFileAnswers403(): void {
		$this->wopiMapper->method('getWopiForToken')->willReturn($this->wopiForFile(7));

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->statusFor());
	}

	public function testAddressOutsideTheAllowlistAnswers403(): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getAppValue')->willReturn('10.0.0.0/8');
		$this->request->method('getRemoteAddress')->willReturn('192.168.1.1');
		$this->wopiMapper->method('getWopiForToken')->willReturn($this->wopiForFile(42));
		$this->middleware = new WOPIMiddleware($config, $this->request, $this->wopiMapper, $this->createMock(LoggerInterface::class));

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->statusFor());
	}

	public function testValidTokenForTheFilePasses(): void {
		$this->wopiMapper->method('getWopiForToken')->willReturn($this->wopiForFile(42));

		$this->assertNull($this->statusFor());
	}
}
