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
	 * The words for the full score and the band in the current folders with this section. A
	 * section can belong to two folders with words of their own.
	 *
	 * @return list<string>
	 */
	public function wholeNames(int $sectionId): array {
		$words = [];
		foreach ($this->settings->currentFolders() as $folder) {
			$document = $this->get($folder);
			if (in_array($sectionId, array_column($document['sections'], 'fileId'), true)) {
				array_push($words, $document['names']['scoreName'], $document['names']['bandName']);
			}
		}
		return $words;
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
	 * settings, and the sections of step 1 move into the next folder that is added, so the
	 * members keep seeing them and the managers of that folder can work on them. When the
	 * folder that took them is ended, its sections go back to that list, because nobody might
	 * be able to enter them again: the admin page has no sections any more, and the managers
	 * may not see the folders.
	 *
	 * @param list<int> $before
	 * @param list<int> $after
	 */
	public function sync(array $before, array $after): void {
		$holder = $this->settings->legacyFolder();
		foreach (array_diff($before, $after) as $removed) {
			if ($removed === $holder) {
				$this->settings->saveLegacySections(array_map(
					fn (array $section) => ['fileId' => $section['fileId'], 'name' => $section['name']],
					$this->get($removed)['sections'],
				), null);
			}
			$this->delete($removed);
		}
		$legacy = $this->settings->legacySections();
		$added = array_values(array_diff($after, $before));
		if ($legacy === [] || $added === []) {
			return;
		}
		$document = $this->get($added[0]);
		$folders = array_column($document['sections'], 'fileId');
		$names = array_map('mb_strtolower', array_column($document['sections'], 'name'));
		foreach ($legacy as $section) {
			if (in_array($section['fileId'], $folders, true)) {
				continue;
			}
			// The first version took any name, the same one twice too, which the settings of a
			// current folder refuse.
			$name = $section['name'];
			for ($number = 2; in_array(mb_strtolower($name), $names, true); $number++) {
				$name = $section['name'] . ' (' . $number . ')';
			}
			$folders[] = $section['fileId'];
			$names[] = mb_strtolower($name);
			$document['sections'][] = ['fileId' => $section['fileId'], 'name' => $name,
				'parts' => [], 'files' => [], 'groups' => [], 'flat' => true];
		}
		$this->save($added[0], $document);
		$this->settings->saveLegacySections([], $added[0]);
	}
}
