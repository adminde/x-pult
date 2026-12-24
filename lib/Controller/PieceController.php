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
use OCA\XPult\Service\Scores;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;

/**
 * The pieces of a current folder for its managers: the upload of MusicXML, a new piece or a
 * new version of the MusicXML of one, both answered with the overview of the jobs, which
 * lists the pieces; and the files a build left in a piece, to look at before distributing.
 */
class PieceController extends Controller {
	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private Access $access,
		private Scores $scores,
		private Catalog $catalog,
		private Jobs $jobs,
		private IL10N $l,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/workspaces/{id}/pieces', requirements: ['id' => '\d+'])]
	public function create(int $id, mixed $name = null): JSONResponse {
		return $this->upload($id, fn (IUser $user, string $fileName, string $data) => $this->scores->create($user, $id, is_string($name) ? $name : '', $fileName, $data));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/workspaces/{id}/pieces/{piece}', requirements: ['id' => '\d+', 'piece' => '\d+'])]
	public function replace(int $id, int $piece): JSONResponse {
		return $this->upload($id, fn (IUser $user, string $fileName, string $data) => $this->scores->replace($user, $id, $piece, $fileName, $data));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/workspaces/{id}/pieces/{piece}/files', requirements: ['id' => '\d+', 'piece' => '\d+'])]
	public function files(int $id, int $piece): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null || !$this->access->canManage($user, $id)) {
			return new JSONResponse(['message' => $this->l->t('You may not manage this folder')], Http::STATUS_FORBIDDEN);
		}
		$files = $this->catalog->pieceFiles($user->getUID(), $id, $piece);
		if ($files === null) {
			return new JSONResponse(['message' => $this->l->t('Piece not found')], Http::STATUS_NOT_FOUND);
		}
		return new JSONResponse(['files' => $files]);
	}

	/**
	 * @param callable(IUser, string, string): void $store
	 */
	private function upload(int $id, callable $store): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null || !$this->access->canManage($user, $id)) {
			return new JSONResponse(['message' => $this->l->t('You may not manage this folder')], Http::STATUS_FORBIDDEN);
		}
		$file = $this->request->getUploadedFile('file');
		$data = false;
		if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_string($file['tmp_name'] ?? null)) {
			$data = file_get_contents($file['tmp_name']);
		}
		if ($data === false || !is_array($file)) {
			return new JSONResponse(['message' => $this->l->t('The file could not be uploaded')], Http::STATUS_BAD_REQUEST);
		}
		try {
			$store($user, (string)($file['name'] ?? ''), $data);
		} catch (InvalidSettings $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
		return new JSONResponse($this->jobs->overview($user, $id));
	}
}
