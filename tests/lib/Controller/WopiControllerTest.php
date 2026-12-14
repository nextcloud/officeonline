<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Tests\Officeonline\Controller;

use OCA\Officeonline\AppConfig;
use OCA\Officeonline\Controller\WopiController;
use OCA\Officeonline\Db\Wopi;
use OCA\Officeonline\Db\WopiLock;
use OCA\Officeonline\Db\WopiLockMapper;
use OCA\Officeonline\Db\WopiMapper;
use OCA\Officeonline\Hooks\WopiLockHooks;
use OCA\Officeonline\Service\UserScopeService;
use OCA\Officeonline\TemplateManager;
use OCA\Officeonline\TokenManager;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Lock\ILockManager;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\Share\IManager;
use Psr\Log\LoggerInterface;
use Test\TestCase;

class WopiControllerTest extends TestCase {
	public function testRenameFileWithLockMismatchReturnsConflict(): void {
		$wopi = new Wopi();
		$wopi->setFileid(42);
		$wopi->setCanwrite(true);
		$wopi->setOwnerUid('user1');
		$wopi->setEditorUid('user1');

		$wopiMapper = $this->createMock(WopiMapper::class);
		$wopiMapper->method('getWopiForToken')->with('token')->willReturn($wopi);

		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnMap([
			['X-WOPI-Override', 'RENAME_FILE'],
			['X-WOPI-Lock', 'other-lock'],
		]);

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->with(42)->willReturn([$this->createMock(File::class)]);
		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->willReturn($userFolder);

		$lock = new WopiLock();
		$lock->setValue('current-lock');
		$lockMapper = $this->createMock(WopiLockMapper::class);
		$lockMapper->method('find')->with(42)->willReturn($lock);

		$controller = new WopiController(
			'officeonline',
			$request,
			$rootFolder,
			$this->createMock(IURLGenerator::class),
			$this->createMock(IConfig::class),
			$this->createMock(AppConfig::class),
			$this->createMock(TokenManager::class),
			$this->createMock(IUserManager::class),
			$wopiMapper,
			$this->createMock(LoggerInterface::class),
			$this->createMock(TemplateManager::class),
			$this->createMock(IManager::class),
			$this->createMock(UserScopeService::class),
			$lockMapper,
			$this->createMock(ITimeFactory::class),
			$this->createMock(WopiLockHooks::class),
			$this->createMock(ILockManager::class),
		);

		$response = $controller->postFile('42', 'token');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame('current-lock', $response->getHeaders()['X-WOPI-Lock']);
	}
}
