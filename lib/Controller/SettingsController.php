<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Controller;

use OCA\XPult\AppInfo\Application;
use OCA\XPult\Service\InvalidSettings;
use OCA\XPult\Service\Settings;
use OCA\XPult\Service\SoundFonts;
use OCA\XPult\Service\SoundValidator;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserManager;

/**
 * Saves the settings of the instance: rights, sound and SoundFonts. Deliberately without
 * #[NoAdminRequired]: the deny-by-default model of the app framework makes these routes
 * admin-only. The form gets the current values as initial state from
 * AdminSettings::getForm(), so there is no GET route for them.
 */
class SettingsController extends Controller {
	private const SEARCH_LIMIT = 20;

	public function __construct(
		IRequest $request,
		private Settings $settings,
		private SoundValidator $soundValidator,
		private SoundFonts $soundFonts,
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
	 */
	#[FrontpageRoute(verb: 'PUT', url: '/api/settings')]
	public function update(array $readGroups = [], array $readUsers = [], array $manageGroups = [], array $manageUsers = [],
		mixed $sound = null): JSONResponse {
		try {
			$readGroups = $this->groups($readGroups);
			$manageGroups = $this->groups($manageGroups);
			$readUsers = $this->users($readUsers);
			$manageUsers = $this->users($manageUsers);
			$sound = $this->soundValidator->validate($sound);
		} catch (InvalidSettings $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
		$this->settings->saveInstance($readGroups, $readUsers, $manageGroups, $manageUsers, $sound);
		return new JSONResponse(['status' => 'ok']);
	}

	/**
	 * Stores an uploaded SoundFont at once, not with the Save button: the sound may only name
	 * SoundFonts that are uploaded. The file goes on as a stream, since SoundFonts reach
	 * hundreds of megabytes.
	 */
	#[FrontpageRoute(verb: 'POST', url: '/api/soundfonts')]
	public function uploadSoundFont(): JSONResponse {
		$file = $this->request->getUploadedFile('file');
		$stream = null;
		if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_string($file['tmp_name'] ?? null)) {
			$stream = fopen($file['tmp_name'], 'rb');
		}
		if (!is_array($file) || !is_resource($stream)) {
			return new JSONResponse(['message' => $this->l->t('The SoundFont could not be uploaded')], Http::STATUS_BAD_REQUEST);
		}
		try {
			$this->soundFonts->add(is_string($file['name'] ?? null) ? $file['name'] : '', $stream);
		} catch (InvalidSettings $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} finally {
			// Nextcloud closes the stream once it has stored the file, which Psalm cannot see.
			/** @psalm-suppress RedundantCondition */
			if (is_resource($stream)) {
				fclose($stream);
			}
		}
		return new JSONResponse(['soundfonts' => $this->soundFonts->list()]);
	}

	/**
	 * Deletes a SoundFont unless the saved sound plays it, which would make every audio file
	 * fail.
	 */
	#[FrontpageRoute(verb: 'DELETE', url: '/api/soundfonts/{name}')]
	public function deleteSoundFont(string $name): JSONResponse {
		$sound = $this->settings->sound();
		foreach ([['sounds', 'sound'], ['partSounds', 'part']] as [$table, $key]) {
			foreach ((array)($sound[$table] ?? []) as $row) {
				if (is_array($row) && ($row['soundfont'] ?? null) === $name) {
					return new JSONResponse(['message' => $this->l->t('The sound of %1$s plays %2$s, choose another SoundFont first', [(string)$row[$key], $name])],
						Http::STATUS_CONFLICT);
				}
			}
		}
		$this->soundFonts->delete($name);
		return new JSONResponse(['soundfonts' => $this->soundFonts->list()]);
	}

	/**
	 * Groups and people for the pickers of readers and managers. Every group and person of
	 * the instance, not the sharees of the share dialog: those are only whom the admin may
	 * share with, which leaves out the groups the admin is not in when sharing is limited to
	 * one's own groups.
	 */
	#[FrontpageRoute(verb: 'GET', url: '/api/settings/principals')]
	public function principals(string $search = ''): JSONResponse {
		$principals = [];
		foreach ($this->groupManager->search($search, self::SEARCH_LIMIT) as $group) {
			$principals[] = ['type' => 'group', 'id' => $group->getGID(), 'label' => $group->getDisplayName()];
		}
		foreach ($this->userManager->searchDisplayName($search, self::SEARCH_LIMIT) as $user) {
			$principals[] = ['type' => 'user', 'id' => $user->getUID(), 'label' => $user->getDisplayName()];
		}
		return new JSONResponse(['principals' => $principals]);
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
}
