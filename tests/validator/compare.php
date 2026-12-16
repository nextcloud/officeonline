<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Compares WOPI validator output with the known failures.
 * Usage: validator ... | php tests/validator/compare.php <known-failures.txt> <minimum passed>
 */

/**
 * @return array{newFailures: list<string>, nowPassing: list<string>, passed: int}
 */
function compareValidatorOutput(string $output, string $knownFailures): array {
	preg_match_all('/^\s*(Pass|Fail): (\S+)/m', $output, $matches, PREG_SET_ORDER);
	$failed = [];
	$passed = 0;
	foreach ($matches as [, $status, $name]) {
		if ($status === 'Fail') {
			$failed[] = $name;
		} else {
			$passed++;
		}
	}

	$known = array_filter(
		array_map('trim', explode("\n", $knownFailures)),
		static fn (string $line): bool => $line !== '' && !str_starts_with($line, '#'),
	);

	return [
		'newFailures' => array_values(array_diff($failed, $known)),
		'nowPassing' => array_values(array_diff($known, $failed)),
		'passed' => $passed,
	];
}

/**
 * The validator skips a test when CheckFileInfo doesn't advertise what it needs, which
 * makes this the backlog of WOPI features the app doesn't offer.
 *
 * @return array<string, int> skipped tests per CheckFileInfo property, most first
 */
function skippedByProperty(string $output): array {
	$counts = [];
	foreach (preg_split('/^(?=\s*(?:Pass|Fail|Skipped): |Test group: )/m', $output) as $result) {
		if (!preg_match('/^\s*Skipped: /', $result)) {
			continue;
		}
		preg_match_all("/Incorrect value for '(\\w+)' property/", $result, $matches);
		foreach (array_unique($matches[1]) as $property) {
			$counts[$property] = ($counts[$property] ?? 0) + 1;
		}
	}
	arsort($counts);
	return $counts;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) {
	return;
}

$output = (string)stream_get_contents(STDIN);

$backlog = "Skipped validator tests per CheckFileInfo property the app doesn't advertise (a test can need several):\n";
foreach (skippedByProperty($output) as $property => $count) {
	$backlog .= "- $property: $count\n";
}
echo $backlog . "\n";
if (getenv('GITHUB_STEP_SUMMARY')) {
	file_put_contents(getenv('GITHUB_STEP_SUMMARY'), $backlog, FILE_APPEND);
}

$result = compareValidatorOutput($output, (string)file_get_contents($argv[1]));
$minPassed = (int)($argv[2] ?? 1);
if ($result['passed'] < $minPassed) {
	// A test the host stops advertising a feature for is skipped, not failed.
	fwrite(STDERR, "Only {$result['passed']} validator tests passed, expected at least $minPassed.\n");
	exit(1);
}
foreach ($result['newFailures'] as $name) {
	fwrite(STDERR, "New failure: $name\n");
}
foreach ($result['nowPassing'] as $name) {
	fwrite(STDERR, "No longer fails, remove it from {$argv[1]}: $name\n");
}
if ($result['newFailures'] !== [] || $result['nowPassing'] !== []) {
	exit(1);
}
echo "WOPI validator matches the known failures ({$result['passed']} passed).\n";
