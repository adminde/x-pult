<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Controller;

use OCA\XPult\AppInfo\Application;
use OCA\XPult\Service\Settings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserManager;

/**
 * Saves the admin settings. Deliberately without #[NoAdminRequired]: the deny-by-default
 * model of the app framework makes this route admin-only. The form gets the current values
 * as initial state from AdminSettings::getForm(), so there is no GET route.
 */
class SettingsController extends Controller {
	public function __construct(
		IRequest $request,
		private Settings $settings,
		private IGroupManager $groupManager,
		private IUserManager $userManager,
		private IL10N $l,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * @param list<mixed> $readGroups
	 * @param list<mixed> $readUsers
	 * @param list<mixed> $sections
	 */
	#[FrontpageRoute(verb: 'PUT', url: '/api/settings')]
	public function update(array $readGroups = [], array $readUsers = [], array $sections = []): JSONResponse {
		$groups = [];
		foreach ($readGroups as $group) {
			if (!is_string($group) || !$this->groupManager->groupExists($group)) {
				return $this->invalid($this->l->t('Unknown group: %s', [(string)$group]));
			}
			$groups[] = $group;
		}
		$users = [];
		foreach ($readUsers as $user) {
			if (!is_string($user) || !$this->userManager->userExists($user)) {
				return $this->invalid($this->l->t('Unknown person: %s', [(string)$user]));
			}
			$users[] = $user;
		}
		$folders = [];
		foreach ($sections as $section) {
			if (!is_array($section) || !is_int($section['fileId'] ?? null) || $section['fileId'] <= 0
				|| !is_string($section['name'] ?? null) || trim($section['name']) === '') {
				return $this->invalid($this->l->t('Every section needs a folder and a name'));
			}
			$folders[] = ['fileId' => $section['fileId'], 'name' => trim($section['name'])];
		}
		$this->settings->save(array_values(array_unique($groups)), array_values(array_unique($users)), $folders);
		return new JSONResponse(['status' => 'ok']);
	}

	private function invalid(string $message): JSONResponse {
		return new JSONResponse(['message' => $message], Http::STATUS_BAD_REQUEST);
	}
}
