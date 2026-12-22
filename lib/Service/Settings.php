<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Service;

use OCA\XPult\AppInfo\Application;
use OCP\IAppConfig;

/**
 * The settings of the whole instance, which only Nextcloud admins enter: who may read, who may
 * manage, the current folders and the sound. Everything else belongs to one current folder
 * (Workspaces). Every value is band specific, so none has a default other than empty (ADR 0003).
 *
 * Folders are stored by file id, not by path: a file id survives renaming and moving the
 * folder, and the same id names the folder in the file tree of every user it is shared with,
 * whatever they call the share.
 *
 * @psalm-import-type Sound from SoundValidator
 */
class Settings {
	private const READ_GROUPS = 'read_groups';
	private const READ_USERS = 'read_users';
	private const MANAGE_GROUPS = 'manage_groups';
	private const MANAGE_USERS = 'manage_users';
	private const CURRENT_FOLDERS = 'current_folders';
	private const SOUND = 'sound';
	// Step 1 kept the section folders of the whole instance here. They move into the first
	// current folder (Workspaces::sync) and are read until then, so members keep their pages.
	private const SECTIONS = 'sections';

	public function __construct(
		private IAppConfig $appConfig,
	) {
	}

	/**
	 * @return list<string>
	 */
	public function readGroups(): array {
		return $this->texts(self::READ_GROUPS);
	}

	/**
	 * @return list<string>
	 */
	public function readUsers(): array {
		return $this->texts(self::READ_USERS);
	}

	/**
	 * @return list<string>
	 */
	public function manageGroups(): array {
		return $this->texts(self::MANAGE_GROUPS);
	}

	/**
	 * @return list<string>
	 */
	public function manageUsers(): array {
		return $this->texts(self::MANAGE_USERS);
	}

	/**
	 * @return list<int>
	 */
	public function currentFolders(): array {
		return array_values(array_map('intval', $this->get(self::CURRENT_FOLDERS)));
	}

	/**
	 * The sound as SoundValidator returned it when it was saved, empty before.
	 *
	 * @return array<string, mixed>
	 */
	public function sound(): array {
		return $this->appConfig->getValueArray(Application::APP_ID, self::SOUND);
	}

	/**
	 * @param list<string> $readGroups
	 * @param list<string> $readUsers
	 * @param list<string> $manageGroups
	 * @param list<string> $manageUsers
	 * @param list<int> $currentFolders
	 * @param array<string, mixed> $sound
	 */
	public function saveInstance(array $readGroups, array $readUsers, array $manageGroups, array $manageUsers,
		array $currentFolders, array $sound): void {
		$this->appConfig->setValueArray(Application::APP_ID, self::READ_GROUPS, $readGroups);
		$this->appConfig->setValueArray(Application::APP_ID, self::READ_USERS, $readUsers);
		$this->appConfig->setValueArray(Application::APP_ID, self::MANAGE_GROUPS, $manageGroups);
		$this->appConfig->setValueArray(Application::APP_ID, self::MANAGE_USERS, $manageUsers);
		$this->appConfig->setValueArray(Application::APP_ID, self::CURRENT_FOLDERS, $currentFolders);
		$this->appConfig->setValueArray(Application::APP_ID, self::SOUND, $sound);
	}

	/**
	 * @return list<array{fileId: int, name: string}>
	 */
	public function legacySections(): array {
		$sections = [];
		foreach ($this->get(self::SECTIONS) as $section) {
			if (is_array($section) && isset($section['fileId'], $section['name'])) {
				$sections[] = ['fileId' => (int)$section['fileId'], 'name' => (string)$section['name']];
			}
		}
		return $sections;
	}

	public function clearLegacySections(): void {
		$this->appConfig->deleteKey(Application::APP_ID, self::SECTIONS);
	}

	/**
	 * @return list<array{fileId: int, name: string}>
	 */
	public function sections(): array {
		return $this->legacySections();
	}

	/**
	 * @param list<string> $readGroups
	 * @param list<string> $readUsers
	 * @param list<array{fileId: int, name: string}> $sections
	 */
	public function save(array $readGroups, array $readUsers, array $sections): void {
		$this->appConfig->setValueArray(Application::APP_ID, self::READ_GROUPS, $readGroups);
		$this->appConfig->setValueArray(Application::APP_ID, self::READ_USERS, $readUsers);
		$this->appConfig->setValueArray(Application::APP_ID, self::SECTIONS, $sections);
	}

	/**
	 * @return list<string>
	 */
	private function texts(string $key): array {
		return array_values(array_map('strval', $this->get($key)));
	}

	private function get(string $key): array {
		return array_values($this->appConfig->getValueArray(Application::APP_ID, $key));
	}
}
