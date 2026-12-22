<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Controller;

use OCA\XPult\AppInfo\Application;
use OCA\XPult\Service\Access;
use OCA\XPult\Service\Catalog;
use OCA\XPult\Service\InvalidSettings;
use OCA\XPult\Service\Jobs;
use OCA\XPult\Service\Settings;
use OCA\XPult\Service\ThemeFiles;
use OCA\XPult\Service\Workspaces;
use OCA\XPult\Service\WorkspaceValidator;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;

/**
 * The settings of one current folder, for its managers. Every route answers 403 unless the
 * user is a manager and finds the folder in their own files (Access::canManage), so a
 * manager never reads or changes the settings of a current folder that is not shared with
 * them.
 */
class WorkspaceController extends Controller {
	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private Access $access,
		private Settings $settings,
		private Workspaces $workspaces,
		private WorkspaceValidator $validator,
		private ThemeFiles $themeFiles,
		private Catalog $catalog,
		private Jobs $jobs,
		private IL10N $l,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/workspaces')]
	public function index(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null || !$this->access->isManager($user)) {
			return $this->forbidden();
		}
		return new JSONResponse(['workspaces' => $this->access->workspacesOf($user)]);
	}

	/**
	 * Makes a folder of the manager's own files a current folder. Its other managers see it
	 * as soon as they find it in their files too.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/workspaces')]
	public function add(mixed $fileId = null): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null || !$this->access->isManager($user)) {
			return $this->forbidden();
		}
		if (!is_int($fileId) || !$this->access->canSee($user, $fileId)) {
			return $this->invalid($this->l->t('A chosen folder was not found in your files'));
		}
		$before = $this->settings->currentFolders();
		if (!in_array($fileId, $before, true)) {
			$after = [...$before, $fileId];
			$this->settings->saveCurrentFolders($after);
			$this->workspaces->sync($before, $after);
		}
		return new JSONResponse(['workspaces' => $this->access->workspacesOf($user)]);
	}

	/**
	 * Ends a current folder: its settings, pictures and jobs go, its files stay as they are.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/workspaces/{id}', requirements: ['id' => '\d+'])]
	public function remove(int $id): JSONResponse {
		$user = $this->manager($id);
		if ($user === null) {
			return $this->forbidden();
		}
		$before = $this->settings->currentFolders();
		$after = array_values(array_filter($before, fn (int $folder) => $folder !== $id));
		$this->settings->saveCurrentFolders($after);
		$this->workspaces->sync($before, $after);
		$this->themeFiles->deleteAll($id);
		$this->jobs->forget($id);
		return new JSONResponse(['workspaces' => $this->access->workspacesOf($user)]);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/workspaces/{id}', requirements: ['id' => '\d+'])]
	public function show(int $id): JSONResponse {
		$user = $this->manager($id);
		if ($user === null) {
			return $this->forbidden();
		}
		return new JSONResponse($this->state($user, $id, $this->workspaces->get($id)));
	}

	/**
	 * Replaces all settings of the folder. A section folder or archive the manager does not
	 * see is refused, unless it is in the settings already: the sections of step 1 moved into
	 * the first current folder, and its managers may not see all of them.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/workspaces/{id}', requirements: ['id' => '\d+'])]
	public function update(int $id, mixed $document = null): JSONResponse {
		$user = $this->manager($id);
		if ($user === null) {
			return $this->forbidden();
		}
		try {
			$document = $this->validator->validate($document);
		} catch (InvalidSettings $e) {
			return $this->invalid($e->getMessage());
		}
		if (in_array($id, [...array_column($document['sections'], 'fileId'), $document['archiveFolder']], true)) {
			return $this->invalid($this->l->t('The current folder cannot be the folder of a section or the archive'));
		}
		$stored = $this->workspaces->get($id);
		$known = [...array_column($stored['sections'], 'fileId'), $stored['archiveFolder']];
		foreach ([...array_column($document['sections'], 'fileId'), $document['archiveFolder']] as $folder) {
			if ($folder !== null && !in_array($folder, $known, true) && !$this->access->canSee($user, $folder)) {
				return $this->invalid($this->l->t('A chosen folder was not found in your files'));
			}
		}
		$this->workspaces->save($id, $document);
		return new JSONResponse($this->state($user, $id, $document));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/workspaces/{id}/parts', requirements: ['id' => '\d+'])]
	public function parts(int $id): JSONResponse {
		$user = $this->manager($id);
		if ($user === null) {
			return $this->forbidden();
		}
		return new JSONResponse(['parts' => $this->catalog->partsBelow($user->getUID(), $id)]);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/workspaces/{id}/{kind}', requirements: ['id' => '\d+', 'kind' => 'logo|cover'])]
	public function upload(int $id, string $kind): JSONResponse {
		if ($this->manager($id) === null) {
			return $this->forbidden();
		}
		$file = $this->request->getUploadedFile('file');
		if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)) {
			return $this->invalid($this->l->t('The picture could not be uploaded'));
		}
		$data = file_get_contents($file['tmp_name']);
		if ($data === false) {
			return $this->invalid($this->l->t('The picture could not be uploaded'));
		}
		try {
			$this->themeFiles->put($id, $kind, (string)($file['name'] ?? ''), $data);
		} catch (InvalidSettings $e) {
			return $this->invalid($e->getMessage());
		}
		return new JSONResponse(['status' => 'ok']);
	}

	/**
	 * The picture for the preview on the page. #[NoCSRFRequired] because an img element
	 * fetches it without a token; it changes nothing.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/workspaces/{id}/{kind}', requirements: ['id' => '\d+', 'kind' => 'logo|cover'])]
	public function picture(int $id, string $kind): Response {
		if ($this->manager($id) === null) {
			return $this->forbidden();
		}
		$picture = $this->themeFiles->get($id, $kind);
		if ($picture === null) {
			return new JSONResponse(['message' => $this->l->t('No picture yet')], Http::STATUS_NOT_FOUND);
		}
		return new DataDisplayResponse($picture['data'], Http::STATUS_OK, ['Content-Type' => $picture['mime']]);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/workspaces/{id}/{kind}', requirements: ['id' => '\d+', 'kind' => 'logo|cover'])]
	public function removePicture(int $id, string $kind): JSONResponse {
		if ($this->manager($id) === null) {
			return $this->forbidden();
		}
		$this->themeFiles->delete($id, $kind);
		return new JSONResponse(['status' => 'ok']);
	}

	private function manager(int $id): ?IUser {
		$user = $this->userSession->getUser();
		return $user !== null && $this->access->canManage($user, $id) ? $user : null;
	}

	/**
	 * What the page shows: the settings, the folders they name as the manager sees them
	 * (null for one the manager does not see), the pictures, how many readers see each section
	 * folder and the pieces.
	 *
	 * @param array{archiveFolder: ?int, sections: list<array{fileId: int, ...}>, ...} $document
	 * @return array<string, mixed>
	 */
	private function state(IUser $user, int $id, array $document): array {
		$folders = [];
		foreach ([...array_column($document['sections'], 'fileId'), $document['archiveFolder']] as $folder) {
			if ($folder !== null) {
				$folders[(string)$folder] = $this->catalog->folderOf($user->getUID(), $folder);
			}
		}
		return [
			'document' => $document,
			'folders' => (object)$folders,
			'pictures' => ['logo' => $this->themeFiles->has($id, 'logo'), 'cover' => $this->themeFiles->has($id, 'cover')],
			'readers' => (object)$this->access->readerCounts(array_column($document['sections'], 'fileId')),
			'pieces' => $this->catalog->subfolders($user->getUID(), $id),
		];
	}

	private function forbidden(): JSONResponse {
		return new JSONResponse(['message' => $this->l->t('You may not manage this folder')], Http::STATUS_FORBIDDEN);
	}

	private function invalid(string $message): JSONResponse {
		return new JSONResponse(['message' => $message], Http::STATUS_BAD_REQUEST);
	}
}
