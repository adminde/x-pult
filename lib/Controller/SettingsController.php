<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Controller;

use OCA\XPult\AppInfo\Application;
use OCA\XPult\Service\Access;
use OCA\XPult\Service\InvalidSettings;
use OCA\XPult\Service\Settings;
use OCA\XPult\Service\SoundValidator;
use OCA\XPult\Service\ThemeFiles;
use OCA\XPult\Service\Workspaces;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * Saves the settings of the instance. Deliberately without #[NoAdminRequired]: the
 * deny-by-default model of the app framework makes this route admin-only. The form gets the
 * current values as initial state from AdminSettings::getForm(), so there is no GET route.
 */
class SettingsController extends Controller {
	public function __construct(
		IRequest $request,
		private Settings $settings,
		private Workspaces $workspaces,
		private ThemeFiles $themeFiles,
		private SoundValidator $soundValidator,
		private Access $access,
		private IUserSession $userSession,
		private IGroupManager $groupManager,
		private IUserManager $userManager,
		private IL10N $l,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * @param list<mixed> $readGroups
	 * @param list<mixed> $readUsers
	 * @param list<mixed> $manageGroups
	 * @param list<mixed> $manageUsers
	 * @param list<mixed> $currentFolders
	 */
	#[FrontpageRoute(verb: 'PUT', url: '/api/settings')]
	public function update(array $readGroups = [], array $readUsers = [], array $manageGroups = [], array $manageUsers = [],
		array $currentFolders = [], mixed $sound = null): JSONResponse {
		try {
			$readGroups = $this->groups($readGroups);
			$manageGroups = $this->groups($manageGroups);
			$readUsers = $this->users($readUsers);
			$manageUsers = $this->users($manageUsers);
			$folders = $this->folders($currentFolders);
			$sound = $this->soundValidator->validate($sound);
		} catch (InvalidSettings $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
		$before = $this->settings->currentFolders();
		$this->settings->saveInstance($readGroups, $readUsers, $manageGroups, $manageUsers, $folders, $sound);
		$this->workspaces->sync($before, $folders);
		foreach (array_diff($before, $folders) as $removed) {
			$this->themeFiles->deleteAll($removed);
		}
		return new JSONResponse(['status' => 'ok']);
	}

	/**
	 * @param list<mixed> $groups
	 * @return list<string>
	 */
	private function groups(array $groups): array {
		foreach ($groups as $group) {
			if (!is_string($group) || !$this->groupManager->groupExists($group)) {
				throw new InvalidSettings($this->l->t('Unknown group: %s', [is_scalar($group) ? (string)$group : '']));
			}
		}
		/** @var list<string> $groups */
		return array_values(array_unique($groups));
	}

	/**
	 * @param list<mixed> $users
	 * @return list<string>
	 */
	private function users(array $users): array {
		foreach ($users as $user) {
			if (!is_string($user) || !$this->userManager->userExists($user)) {
				throw new InvalidSettings($this->l->t('Unknown person: %s', [is_scalar($user) ? (string)$user : '']));
			}
		}
		/** @var list<string> $users */
		return array_values(array_unique($users));
	}

	/**
	 * The current folders. A new one must be in the admin's own files, as the folder picker
	 * offers them; one that is a current folder already stays even when the admin no longer
	 * sees it, because its managers may still.
	 *
	 * @param list<mixed> $folders
	 * @return list<int>
	 */
	private function folders(array $folders): array {
		$admin = $this->userSession->getUser();
		$known = $this->settings->currentFolders();
		foreach ($folders as $folder) {
			if (!is_int($folder) || (!in_array($folder, $known, true) && ($admin === null || !$this->access->canSee($admin, $folder)))) {
				throw new InvalidSettings($this->l->t('A current folder was not found'));
			}
		}
		/** @var list<int> $folders */
		return array_values(array_unique($folders));
	}
}
