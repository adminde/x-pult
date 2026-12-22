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
 * The settings of each current folder, which its managers enter in Pult. They live in the
 * app configuration under the file id of the folder, so that renaming or moving the folder
 * keeps them.
 *
 * @psalm-import-type Workspace from WorkspaceValidator
 */
class Workspaces {
	private const PREFIX = 'workspace_';

	public function __construct(
		private IAppConfig $appConfig,
		private Settings $settings,
	) {
	}

	/**
	 * The settings of the folder as saved, filled up with the defaults.
	 *
	 * @return Workspace
	 */
	public function get(int $fileId): array {
		$stored = $this->appConfig->getValueArray(Application::APP_ID, self::PREFIX . $fileId);
		$document = WorkspaceValidator::defaults();
		foreach ($document as $key => $value) {
			if (!array_key_exists($key, $stored)) {
				continue;
			}
			$document[$key] = is_array($value) && !array_is_list($value) && is_array($stored[$key])
				? array_replace($value, array_intersect_key($stored[$key], $value))
				: $stored[$key];
		}
		/** @var Workspace */
		return $document;
	}

	/**
	 * @param Workspace $document as WorkspaceValidator returned it
	 */
	public function save(int $fileId, array $document): void {
		$this->appConfig->setValueArray(Application::APP_ID, self::PREFIX . $fileId, $document);
	}

	public function delete(int $fileId): void {
		$this->appConfig->deleteKey(Application::APP_ID, self::PREFIX . $fileId);
	}

	/**
	 * The sections of every current folder, followed by those step 1 kept for the whole
	 * instance, each folder once. The member page shows them.
	 *
	 * @return list<array{fileId: int, name: string}>
	 */
	public function sections(): array {
		$sections = [];
		foreach ($this->settings->currentFolders() as $folder) {
			foreach ($this->get($folder)['sections'] as $section) {
				$sections[$section['fileId']] ??= ['fileId' => $section['fileId'], 'name' => $section['name']];
			}
		}
		foreach ($this->settings->legacySections() as $section) {
			$sections[$section['fileId']] ??= $section;
		}
		return array_values($sections);
	}

	/**
	 * Follows a change of the current folders: a folder that is no longer one loses its
	 * settings, and the sections of step 1 move into the first current folder, so the members
	 * keep seeing them and the managers of that folder can work on them.
	 *
	 * @param list<int> $before
	 * @param list<int> $after
	 */
	public function sync(array $before, array $after): void {
		foreach (array_diff($before, $after) as $removed) {
			$this->delete($removed);
		}
		$legacy = $this->settings->legacySections();
		if ($legacy === [] || $after === []) {
			return;
		}
		$document = $this->get($after[0]);
		$known = array_column($document['sections'], 'fileId');
		foreach ($legacy as $section) {
			if (!in_array($section['fileId'], $known, true)) {
				$document['sections'][] = ['fileId' => $section['fileId'], 'name' => $section['name'],
					'parts' => [], 'files' => [], 'groups' => [], 'flat' => true];
			}
		}
		$this->save($after[0], $document);
		$this->settings->clearLegacySections();
	}
}
