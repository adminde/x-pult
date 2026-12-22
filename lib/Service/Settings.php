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
 * The settings a Nextcloud admin enters on the admin page. Every one of them is band
 * specific, so none has a default other than empty (ADR 0003).
 *
 * Section folders are stored by file id, not by path: a file id survives renaming and
 * moving the folder, and the same id names the folder in the file tree of every member
 * it is shared with, whatever they call the share.
 */
class Settings {
	private const READ_GROUPS = 'read_groups';
	private const READ_USERS = 'read_users';
	private const SECTIONS = 'sections';

	public function __construct(
		private IAppConfig $appConfig,
	) {
	}

	/**
	 * @return list<string>
	 */
	public function readGroups(): array {
		return array_values(array_map('strval', $this->get(self::READ_GROUPS)));
	}

	/**
	 * @return list<string>
	 */
	public function readUsers(): array {
		return array_values(array_map('strval', $this->get(self::READ_USERS)));
	}

	/**
	 * @return list<array{fileId: int, name: string}>
	 */
	public function sections(): array {
		$sections = [];
		foreach ($this->get(self::SECTIONS) as $section) {
			if (is_array($section) && isset($section['fileId'], $section['name'])) {
				$sections[] = ['fileId' => (int)$section['fileId'], 'name' => (string)$section['name']];
			}
		}
		return $sections;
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

	private function get(string $key): array {
		return array_values($this->appConfig->getValueArray(Application::APP_ID, $key));
	}
}
