<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Creates the empty .wopitest file the WOPI validator works on and a write token for it.
 * Prints "<fileId> <token>". Run as the web server user, from the app directory.
 */

use OCA\Officeonline\AppInfo\Application;
use OCA\Officeonline\Db\WopiMapper;
use OCP\Files\IRootFolder;
use OCP\IConfig;
use OCP\IUserManager;
use OCP\Security\ISecureRandom;
use OCP\Server;

require_once (getenv('NEXTCLOUD_ROOT') ?: '/var/www/html') . '/lib/base.php';
\OC_App::loadApp(Application::APP_ID);

// The validator doesn't call from a fixed address.
if (Server::get(IConfig::class)->getAppValue(Application::APP_ID, 'wopi_allowlist') !== '') {
	fwrite(STDERR, "wopi_allowlist is set, so the validator would be rejected. Clear it first.\n");
	exit(1);
}

$uid = 'wopi_validator';
$userManager = Server::get(IUserManager::class);
$user = $userManager->get($uid)
	?? $userManager->createUser($uid, Server::get(ISecureRandom::class)->generate(32));
if ($user === false) {
	fwrite(STDERR, "Could not create user $uid\n");
	exit(1);
}

$folder = Server::get(IRootFolder::class)->getUserFolder($uid);
if ($folder->nodeExists('validator.wopitest')) {
	$folder->get('validator.wopitest')->delete();
}
$file = $folder->newFile('validator.wopitest', '');

$wopi = Server::get(WopiMapper::class)->generateFileToken(
	$file->getId(),
	$uid,
	$uid,
	'0',
	1,
	getenv('OFFICEONLINE_TEST_BASE_URL') ?: 'http://localhost',
	'',
);

echo $file->getId() . ' ' . $wopi->getToken() . "\n";
