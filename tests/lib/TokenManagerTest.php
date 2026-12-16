<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Tests\Officeonline;

use OCA\Officeonline\AppConfig;
use OCA\Officeonline\Db\Wopi;
use OCA\Officeonline\Db\WopiMapper;
use OCA\Officeonline\Helper;
use OCA\Officeonline\Service\CapabilitiesService;
use OCA\Officeonline\TokenManager;
use OCA\Officeonline\WOPI\Parser;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\IUserFolder;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Share\IManager;
use Psr\Log\LoggerInterface;
use Test\TestCase;

class TokenManagerTest extends TestCase {
	public function testGetTokenForLoggedInUserKeepsWritePermission(): void {
		$owner = $this->createMock(IUser::class);
		$owner->method('getUID')->willReturn('user1');

		$file = $this->createMock(File::class);
		$file->method('isUpdateable')->willReturn(true);
		$file->method('getOwner')->willReturn($owner);
		$file->method('fopen')->willReturnCallback(static fn () => fopen('php://memory', 'r'));

		// IUserFolder only exists on newer servers
		$userFolder = $this->createMock(interface_exists(IUserFolder::class) ? IUserFolder::class : Folder::class);
		$userFolder->method('getById')->with(42)->willReturn([$file]);
		$userFolder->method('getFirstNodeById')->with(42)->willReturn($file);
		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->with('user1')->willReturn($userFolder);

		$wopiMapper = $this->createMock(WopiMapper::class);
		$wopiMapper->expects($this->once())
			->method('generateFileToken')
			->with('42', 'user1', 'user1', $this->anything(), 1)
			->willReturn(Wopi::fromParams(['token' => 'wopi-token']));

		$appConfig = $this->createMock(AppConfig::class);
		$appConfig->method('getAppValue')->willReturn('');

		$tokenManager = new TokenManager(
			$rootFolder,
			$this->createMock(IManager::class),
			$this->createMock(IURLGenerator::class),
			$this->createMock(Parser::class),
			$this->createMock(CapabilitiesService::class),
			$appConfig,
			'user1',
			$wopiMapper,
			$this->createMock(IL10N::class),
			$this->createMock(IUserManager::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(Helper::class),
			$this->createMock(LoggerInterface::class),
		);

		[, $token] = $tokenManager->getToken('42');

		$this->assertSame('wopi-token', $token);
	}
}
