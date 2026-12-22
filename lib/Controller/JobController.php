<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Controller;

use OCA\XPult\AppInfo\Application;
use OCA\XPult\Service\Access;
use OCA\XPult\Service\InvalidJob;
use OCA\XPult\Service\Jobs;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The jobs of a current folder, for its managers: the pieces with their state, the queue, and
 * starting, confirming and cancelling jobs.
 */
class JobController extends Controller {
	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private Access $access,
		private Jobs $jobs,
		private IL10N $l,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/workspaces/{id}/jobs', requirements: ['id' => '\d+'])]
	public function index(int $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null || !$this->access->canManage($user, $id)) {
			return $this->forbidden();
		}
		return new JSONResponse($this->jobs->overview($user, $id));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/workspaces/{id}/jobs', requirements: ['id' => '\d+'])]
	public function start(int $id, mixed $action = null, mixed $piece = null): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null || !$this->access->canManage($user, $id)) {
			return $this->forbidden();
		}
		try {
			$job = $this->jobs->start($user, $id, is_string($action) ? $action : '', is_int($piece) ? $piece : null);
		} catch (InvalidJob $e) {
			return $this->invalid($e->getMessage());
		}
		return new JSONResponse(['job' => $job->toArray()]);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/jobs/{id}/confirm', requirements: ['id' => '\d+'])]
	public function confirm(int $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null || !$this->access->isManager($user)) {
			return $this->forbidden();
		}
		try {
			$job = $this->jobs->confirm($user, $id);
		} catch (InvalidJob $e) {
			return $this->invalid($e->getMessage());
		}
		return new JSONResponse(['job' => $job->toArray()]);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/jobs/{id}', requirements: ['id' => '\d+'])]
	public function cancel(int $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null || !$this->access->isManager($user)) {
			return $this->forbidden();
		}
		try {
			$this->jobs->cancel($user, $id);
		} catch (InvalidJob $e) {
			return $this->invalid($e->getMessage());
		}
		return new JSONResponse(['status' => 'ok']);
	}

	private function forbidden(): JSONResponse {
		return new JSONResponse(['message' => $this->l->t('You may not manage this folder')], Http::STATUS_FORBIDDEN);
	}

	private function invalid(string $message): JSONResponse {
		return new JSONResponse(['message' => $message], Http::STATUS_BAD_REQUEST);
	}
}
