<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Service;

use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IGroupManager;
use OCP\IUser;

/**
 * Who may read and who may manage. Nextcloud admins always may both. Everybody else reads when
 * a reader group of theirs or their own id is in the settings, and manages when a manager group
 * or their id is; managers read too. So an app without settings shows nothing to members.
 *
 * What a reader or manager sees is still decided by Nextcloud: a section appears only when its
 * folder is shared with the reader, and a manager works only on the current folders they find
 * in their own files. Several managers can so work on their own current folders side by side.
 */
class Access {
	public function __construct(
		private Settings $settings,
		private IGroupManager $groupManager,
		private IRootFolder $rootFolder,
	) {
	}

	public function canRead(?IUser $user): bool {
		if ($user === null) {
			return false;
		}
		return $this->listed($user->getUID(), $this->settings->readUsers(), $this->settings->readGroups())
			|| $this->isManager($user);
	}

	public function isManager(?IUser $user): bool {
		if ($user === null) {
			return false;
		}
		return $this->listed($user->getUID(), $this->settings->manageUsers(), $this->settings->manageGroups());
	}

	/**
	 * The current folders the user manages, named and placed as the user sees them.
	 *
	 * @return list<array{fileId: int, name: string, path: string}>
	 */
	public function workspacesOf(IUser $user): array {
		if (!$this->isManager($user)) {
			return [];
		}
		$userFolder = $this->rootFolder->getUserFolder($user->getUID());
		$workspaces = [];
		foreach ($this->settings->currentFolders() as $fileId) {
			$folder = $userFolder->getFirstNodeById($fileId);
			if (!$folder instanceof Folder) {
				continue;
			}
			$path = $userFolder->getRelativePath($folder->getPath());
			if ($path !== null) {
				$workspaces[] = ['fileId' => $fileId, 'name' => $folder->getName(), 'path' => $path];
			}
		}
		return $workspaces;
	}

	public function canManage(IUser $user, int $fileId): bool {
		return in_array($fileId, array_column($this->workspacesOf($user), 'fileId'), true);
	}

	/**
	 * Whether the folder is in the user's own files, so that the user may choose it for a
	 * section or as an archive.
	 */
	public function canSee(IUser $user, int $fileId): bool {
		$userFolder = $this->rootFolder->getUserFolder($user->getUID());
		// The top of the own files holds everything else, so it is no section, archive or
		// current folder.
		return $fileId !== $userFolder->getId() && $userFolder->getFirstNodeById($fileId) instanceof Folder;
	}

	/**
	 * How many of the readers see each folder, so that a manager notices a section folder the
	 * readers it is meant for cannot open. Admins and managers are counted only when they are
	 * readers too, because the members of a section are what the count is for.
	 *
	 * @param list<int> $fileIds
	 * @return array<string, array{seeing: int, total: int}> by file id
	 */
	public function readerCounts(array $fileIds): array {
		$readers = $this->settings->readUsers();
		foreach ($this->settings->readGroups() as $gid) {
			foreach ($this->groupManager->get($gid)?->getUsers() ?? [] as $user) {
				$readers[] = $user->getUID();
			}
		}
		$readers = array_values(array_unique($readers));
		$counts = [];
		foreach ($fileIds as $fileId) {
			$counts[(string)$fileId] = ['seeing' => 0, 'total' => count($readers)];
		}
		foreach ($readers as $uid) {
			$userFolder = $this->rootFolder->getUserFolder($uid);
			foreach ($fileIds as $fileId) {
				if ($userFolder->getFirstNodeById($fileId) instanceof Folder) {
					$counts[(string)$fileId]['seeing']++;
				}
			}
		}
		return $counts;
	}

	/**
	 * @param list<string> $users
	 * @param list<string> $groups
	 */
	private function listed(string $uid, array $users, array $groups): bool {
		if ($this->groupManager->isAdmin($uid) || in_array($uid, $users, true)) {
			return true;
		}
		foreach ($groups as $group) {
			if ($this->groupManager->isInGroup($uid, $group)) {
				return true;
			}
		}
		return false;
	}
}
