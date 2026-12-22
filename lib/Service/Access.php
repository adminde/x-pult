<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Service;

use OCP\IGroupManager;
use OCP\IUser;

/**
 * Who may open the pieces page. Nextcloud admins always may, everybody else only when a
 * reader group of theirs or their own id is in the settings, so an app without settings
 * shows nothing to members. Which sections a reader sees is still decided by the shares
 * of the section folders.
 */
class Access {
	public function __construct(
		private Settings $settings,
		private IGroupManager $groupManager,
	) {
	}

	public function canRead(?IUser $user): bool {
		if ($user === null) {
			return false;
		}
		$uid = $user->getUID();
		if ($this->groupManager->isAdmin($uid)) {
			return true;
		}
		if (in_array($uid, $this->settings->readUsers(), true)) {
			return true;
		}
		foreach ($this->settings->readGroups() as $group) {
			if ($this->groupManager->isInGroup($uid, $group)) {
				return true;
			}
		}
		return false;
	}
}
