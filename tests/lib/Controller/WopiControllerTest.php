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
use OCP\Files\IUserFolder;
use OCP\Files\Lock\ILock;
use OCP\Files\Lock\ILockManager;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\Share\IManager;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Test\TestCase;

class WopiControllerTest extends TestCase {
	/** @var ILockManager&MockObject */
	private $lockManager;

	protected function setUp(): void {
		parent::setUp();
		$this->lockManager = $this->createMock(ILockManager::class);
	}

	/**
	 * A controller for file 42 of $fileSize bytes with a writable token, where
	 * the WOPI lock table holds $lock.
	 *
	 * @param array<string, string> $headers
	 */
	private function createController(array $headers, ?WopiLock $lock, int $fileSize = 0): WopiController {
		$wopi = new Wopi();
		$wopi->setFileid(42);
		$wopi->setCanwrite(true);
		$wopi->setOwnerUid('user1');
		$wopi->setEditorUid('user1');

		$wopiMapper = $this->createMock(WopiMapper::class);
		$wopiMapper->method('getWopiForToken')->with('token')->willReturn($wopi);

		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnCallback(
			static fn (string $name): string => $headers[$name] ?? ''
		);

		// IUserFolder only exists on newer servers
		$userFolder = $this->createMock(interface_exists(IUserFolder::class) ? IUserFolder::class : Folder::class);
		$file = $this->createMock(File::class);
		$file->method('getSize')->willReturn($fileSize);
		$file->method('getMTime')->willReturn(1700000000);
		$userFolder->method('getFirstNodeById')->with(42)->willReturn($file);
		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->willReturn($userFolder);

		$lockMapper = $this->createMock(WopiLockMapper::class);
		$lockMapper->method('find')->with(42)->willReturn($lock);

		return new WopiController(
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
			$this->lockManager,
		);
	}

	private function wopiLock(string $value): WopiLock {
		$lock = new WopiLock();
		$lock->setValue($value);
		return $lock;
	}

	/**
	 * Lets the files_lock provider report the given locks for file 42.
	 *
	 * @param ILock[] $locks
	 */
	private function withAppLocks(array $locks): void {
		$this->lockManager->method('isLockProviderAvailable')->willReturn(true);
		$this->lockManager->method('getLocks')->with(42)->willReturn($locks);
	}

	private function officeonlineAppLock(): ILock {
		$lock = $this->createMock(ILock::class);
		$lock->method('getOwner')->willReturn('officeonline');
		return $lock;
	}

	public function testRenameFileWithLockMismatchReturnsConflict(): void {
		$controller = $this->createController(
			['X-WOPI-Override' => 'RENAME_FILE', 'X-WOPI-Lock' => 'other-lock'],
			$this->wopiLock('current-lock'),
		);

		$response = $controller->postFile('42', 'token');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame('current-lock', $response->getHeaders()['X-WOPI-Lock']);
	}

	public function testPutFileWithLockMismatchReturnsConflict(): void {
		$this->lockManager->expects($this->never())->method('runInScope');

		$response = $this->createController(['X-WOPI-Lock' => 'other-lock'], $this->wopiLock('current-lock'), 100)
			->putFile('42', 'token');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame('current-lock', $response->getHeaders()['X-WOPI-Lock']);
	}

	public function testPutFileOnUnlockedNonEmptyFileReturnsConflict(): void {
		$this->lockManager->expects($this->never())->method('runInScope');

		$response = $this->createController([], null, 100)
			->putFile('42', 'token');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame('', $response->getHeaders()['X-WOPI-Lock']);
	}

	public static function dataPutFileWrites(): array {
		return [
			'matching lock on a non-empty file' => [['X-WOPI-Lock' => 'current-lock'], 'current-lock', 100],
			'no lock on an empty file' => [[], null, 0],
		];
	}

	/**
	 * @dataProvider dataPutFileWrites
	 * @param array<string, string> $headers
	 */
	public function testPutFileWrites(array $headers, ?string $lock, int $fileSize): void {
		$this->lockManager->expects($this->once())->method('runInScope');

		$response = $this->createController($headers, $lock === null ? null : $this->wopiLock($lock), $fileSize)
			->putFile('42', 'token');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	public function testUnlockReleasesAppLockWhenNoWopiLockIsLeft(): void {
		$this->withAppLocks([$this->officeonlineAppLock()]);
		$this->lockManager->expects($this->once())->method('unlock');

		$this->createController(['X-WOPI-Override' => 'UNLOCK', 'X-WOPI-Lock' => 'lock-a'], null)
			->postFile('42', 'token');
	}

	public function testUnlockKeepsAppLockWhileAnotherWopiLockIsLive(): void {
		$this->withAppLocks([$this->officeonlineAppLock()]);
		$this->lockManager->expects($this->never())->method('unlock');

		$this->createController(['X-WOPI-Override' => 'UNLOCK', 'X-WOPI-Lock' => 'lock-a'], $this->wopiLock('lock-b'))
			->postFile('42', 'token');
	}

	public function testUnlockSkipsAppLockReleaseWithoutAppLock(): void {
		$this->withAppLocks([]);
		$this->lockManager->expects($this->never())->method('unlock');

		$this->createController(['X-WOPI-Override' => 'UNLOCK', 'X-WOPI-Lock' => 'lock-a'], null)
			->postFile('42', 'token');
	}
}
