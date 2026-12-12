<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Tests\Officeonline\Validator;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../validator/compare.php';

class CompareTest extends TestCase {
	private const OUTPUT = <<<'OUT'

		Test group: Locks
		  Pass: Lock.Basic
		  Fail: Lock.Mismatch
		    PutFile, response code: 200 OK
		      Expected 409
		  Skipped: Lock.Relative
		    CheckFileInfo, response code: 200 OK
		      Incorrect value for 'SupportsCoauth' property. Required property missing
		      Incorrect value for 'UserCanNotWriteRelative' property. Expected: 'False', Actual: 'True'
		  Skipped: Lock.Coauth
		    CheckFileInfo, response code: 200 OK
		      Incorrect value for 'SupportsCoauth' property. Required property missing
		      Incorrect value for 'SupportsCoauth' property. Required property missing

		Test group: GetFile
		  Pass: GetFile.Basic
		  Fail: GetFile.Unauthorized
		    CheckFileInfo, response code: 200 OK
		      Incorrect value for 'SupportsContainers' property. Required property missing
		OUT;

	public function testMatchingKnownFailuresReportNothing(): void {
		$result = compareValidatorOutput(self::OUTPUT, "# comment\nLock.Mismatch\n\nGetFile.Unauthorized\n");

		$this->assertSame(['newFailures' => [], 'nowPassing' => [], 'passed' => 2], $result);
	}

	public function testFailureMissingFromKnownFailuresIsNew(): void {
		$result = compareValidatorOutput(self::OUTPUT, "Lock.Mismatch\n");

		$this->assertSame(['GetFile.Unauthorized'], $result['newFailures']);
		$this->assertSame([], $result['nowPassing']);
	}

	public function testKnownFailureThatPassesOrSkipsIsReported(): void {
		$result = compareValidatorOutput(self::OUTPUT, "Lock.Mismatch\nGetFile.Unauthorized\nLock.Basic\nLock.Relative\n");

		$this->assertSame(['Lock.Basic', 'Lock.Relative'], $result['nowPassing']);
	}

	public function testSkippedTestsAreCountedOncePerMissingProperty(): void {
		$this->assertSame(['SupportsCoauth' => 2, 'UserCanNotWriteRelative' => 1], skippedByProperty(self::OUTPUT));
	}

	public function testOutputWithoutResultsPassesNothing(): void {
		$this->assertSame(0, compareValidatorOutput("Unhandled exception\n", '')['passed']);
	}
}
