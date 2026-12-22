<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Settings;

use OCA\XPult\AppInfo\Application;
use OCA\XPult\Service\Catalog;
use OCA\XPult\Service\Settings;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Settings\ISettings;
use OCP\Util;

/**
 * The form of the admin section. The values reach the Vue form as initial state, and it
 * saves them through SettingsController::update().
 */
class AdminSettings implements ISettings {
	public function __construct(
		private Settings $settings,
		private Catalog $catalog,
		private IGroupManager $groupManager,
		private IUserManager $userManager,
		private IUserSession $userSession,
		private IInitialState $initialState,
	) {
	}

	public function getForm(): TemplateResponse {
		$admin = $this->userSession->getUser()?->getUID();
		$folders = [];
		foreach ($this->settings->currentFolders() as $fileId) {
			// A current folder the admin no longer sees stays, its managers may still see it.
			$folder = $admin === null ? null : $this->catalog->folderOf($admin, $fileId);
			$folders[] = ['fileId' => $fileId, 'name' => $folder['name'] ?? null, 'path' => $folder['path'] ?? null];
		}
		$this->initialState->provideInitialState('settings', [
			'readGroups' => $this->settings->readGroups(),
			'readUsers' => $this->settings->readUsers(),
			'manageGroups' => $this->settings->manageGroups(),
			'manageUsers' => $this->settings->manageUsers(),
			'currentFolders' => $folders,
			'sound' => $this->settings->sound(),
			'legacySections' => count($this->settings->legacySections()),
		]);
		// The settings hold ids only; the form shows the names people know.
		$groups = [];
		foreach ([...$this->settings->readGroups(), ...$this->settings->manageGroups()] as $gid) {
			$groups[$gid] = $this->groupManager->get($gid)?->getDisplayName() ?? $gid;
		}
		$users = [];
		foreach ([...$this->settings->readUsers(), ...$this->settings->manageUsers()] as $uid) {
			$users[$uid] = $this->userManager->getDisplayName($uid) ?? $uid;
		}
		$this->initialState->provideInitialState('labels', ['groups' => (object)$groups, 'users' => (object)$users]);

		Util::addScript(Application::APP_ID, Application::APP_ID . '-admin');
		Util::addStyle(Application::APP_ID, Application::APP_ID . '-admin');
		return new TemplateResponse(Application::APP_ID, 'admin');
	}

	public function getSection(): string {
		return Application::APP_ID;
	}

	public function getPriority(): int {
		return 50;
	}
}
