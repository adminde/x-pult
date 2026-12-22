<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Controller;

use OCA\XPult\AppInfo\Application;
use OCA\XPult\Service\Access;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;
use OCP\IUserSession;

class PageController extends Controller {
	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private Access $access,
		private IInitialState $initialState,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * The pieces page. #[NoCSRFRequired] because the browser navigates here directly,
	 * without a token; the page itself changes nothing.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/')]
	public function index(): TemplateResponse {
		if (!$this->access->canRead($this->userSession->getUser())) {
			$response = new TemplateResponse('core', '403', [], TemplateResponse::RENDER_AS_GUEST);
			$response->setStatus(Http::STATUS_FORBIDDEN);
			return $response;
		}
		// Managers get the management entries of the navigation; the routes check again.
		$this->initialState->provideInitialState('manager', $this->access->isManager($this->userSession->getUser()));
		$response = new TemplateResponse(Application::APP_ID, 'index');
		// pdf.js parses and draws the PDF in a web worker loaded from the app's dist/ folder.
		// Nextcloud's default policy allows workers only when another app adds them, and
		// without one pdf.js falls back to the main thread, which is slow on phones.
		$policy = new ContentSecurityPolicy();
		$policy->addAllowedWorkerSrcDomain("'self'");
		$response->setContentSecurityPolicy($policy);
		return $response;
	}
}
