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
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The data of the pieces page. Every route answers 403 to users who may not read, whatever
 * folders are shared with them.
 */
class ApiController extends Controller {
	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private Access $access,
		private Catalog $catalog,
		private IL10N $l,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/sections')]
	public function sections(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null || !$this->access->canRead($user)) {
			return $this->forbidden();
		}
		return new JSONResponse(['sections' => $this->catalog->sections($user->getUID())]);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/sections/{id}/pieces', requirements: ['id' => '\d+'])]
	public function pieces(int $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null || !$this->access->canRead($user)) {
			return $this->forbidden();
		}
		$pieces = $this->catalog->pieces($user->getUID(), $id);
		if ($pieces === null) {
			return new JSONResponse(['message' => $this->l->t('Section not found')], Http::STATUS_NOT_FOUND);
		}
		return new JSONResponse(['pieces' => $pieces]);
	}

	private function forbidden(): JSONResponse {
		return new JSONResponse(['message' => $this->l->t('You may not open the pieces')], Http::STATUS_FORBIDDEN);
	}
}
