<?php

/**
 * SPDX-FileCopyrightText: 2016 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Officeonline\Controller;

use Exception;
use OCA\Officeonline\AppConfig;
use OCA\Officeonline\AuditLog\Operation;
use OCA\Officeonline\WOPI\DiscoveryManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

class SettingsController extends Controller {

	/** @var IL10N */
	private $l10n;
	/** @var AppConfig */
	private $appConfig;
	/** @var DiscoveryManager */
	private $discoveryManager;
	/** @var LoggerInterface */
	private $logger;

	public function __construct(
		$appName,
		IRequest $request,
		IL10N $l10n,
		AppConfig $appConfig,
		DiscoveryManager $discoveryManager,
		LoggerInterface $logger,
		private IEventDispatcher $eventDispatcher,
	) {
		parent::__construct($appName, $request);
		$this->l10n = $l10n;
		$this->appConfig = $appConfig;
		$this->discoveryManager = $discoveryManager;
		$this->logger = $logger;
	}

	/**
	 * @PublicPage
	 * @NoCSRFRequired
	 */
	public function checkSettings(): DataResponse {
		try {
			$response = $this->discoveryManager->fetchFromRemote();
		} catch (Exception $e) {
			$this->logger->error('Could not fetch discovery details', ['app' => 'officeonline', 'exception' => $e]);
			return new DataResponse([
				'status' => $e->getCode(),
				'message' => 'Could not fetch discovery details'
			], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new DataResponse();
	}

	/**
	 * @NoAdminRequired
	 */
	public function getSettings(): JSONResponse {
		return new JSONResponse([
			'wopi_url' => $this->appConfig->getAppValue('wopi_url'),
			'public_wopi_url' => $this->appConfig->getAppValue('public_wopi_url'),
			'disable_certificate_verification' => $this->appConfig->getAppValue('disable_certificate_verification') === 'yes',
			'edit_groups' => $this->appConfig->getAppValue('edit_groups'),
			'use_groups' => $this->appConfig->getAppValue('use_groups'),
			'doc_format' => $this->appConfig->getAppValue('doc_format'),
		]);
	}

	public function setSettings($wopi_url,
		$disable_certificate_verification,
		$edit_groups,
		$use_groups,
		$doc_format,
		$external_apps,
		$canonical_webroot): JSONResponse {
		$message = $this->l10n->t('Saved');
		$changedKeys = [];

		if ($wopi_url !== null && $this->updateAppValue('wopi_url', $wopi_url)) {
			$changedKeys[] = 'wopi_url';
		}

		if ($disable_certificate_verification !== null && $this->updateAppValue(
			'disable_certificate_verification',
			$disable_certificate_verification === true ? 'yes' : ''
		)) {
			$changedKeys[] = 'disable_certificate_verification';
		}

		if ($edit_groups !== null && $this->updateAppValue('edit_groups', $edit_groups)) {
			$changedKeys[] = 'edit_groups';
		}

		if ($use_groups !== null && $this->updateAppValue('use_groups', $use_groups)) {
			$changedKeys[] = 'use_groups';
		}

		if ($doc_format !== null && $this->updateAppValue('doc_format', $doc_format)) {
			$changedKeys[] = 'doc_format';
		}

		if ($external_apps !== null && $this->updateAppValue('external_apps', $external_apps)) {
			$changedKeys[] = 'external_apps';
		}

		if ($canonical_webroot !== null && $this->updateAppValue('canonical_webroot', $canonical_webroot)) {
			$changedKeys[] = 'canonical_webroot';
		}

		if ($changedKeys !== []) {
			$this->eventDispatcher->dispatchTyped(Operation::AdminSettingsUpdated->event(
				'Office Online settings were changed: %s; server URL %s, certificate verification disabled %s',
				[
					'changedKeys' => implode(', ', $changedKeys),
					'wopiUrl' => $this->appConfig->getAppValue('wopi_url'),
					'certificateVerificationDisabled' => $this->appConfig->getAppValue('disable_certificate_verification') === 'yes' ? 'yes' : 'no',
				],
			));
		}

		$this->discoveryManager->refretch();

		$response = [
			'status' => 'success',
			'data' => ['message' => $message]
		];

		return new JSONResponse($response);
	}

	/**
	 * Stores the value and returns whether it differs from the stored one.
	 */
	private function updateAppValue(string $key, string $value): bool {
		$changed = ($this->appConfig->getAppValue($key) ?? '') !== $value;
		$this->appConfig->setAppValue($key, $value);
		return $changed;
	}
}
