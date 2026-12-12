<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Tests\Officeonline\Db;

use OCA\Officeonline\Db\Wopi;
use Test\TestCase;

class WopiTest extends TestCase {
	private function wopi(string $token): Wopi {
		return Wopi::fromParams(['token' => $token]);
	}

	public function testGuestUserIdIsStableForTheSameToken(): void {
		$this->assertSame(
			$this->wopi('tokenA')->getGuestUserId(),
			$this->wopi('tokenA')->getGuestUserId(),
		);
	}

	public function testGuestUserIdDiffersBetweenTokens(): void {
		$this->assertNotSame(
			$this->wopi('tokenA')->getGuestUserId(),
			$this->wopi('tokenB')->getGuestUserId(),
		);
	}

	public function testGuestUserIdFormat(): void {
		$this->assertMatchesRegularExpression('/^Guest-[0-9a-f]{8}$/', $this->wopi('tokenA')->getGuestUserId());
	}
}
