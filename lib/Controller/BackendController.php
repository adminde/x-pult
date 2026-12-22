<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Controller;

use OCA\XPult\AppInfo\Application;
use OCA\XPult\Service\InvalidJob;
use OCA\XPult\Service\Jobs;
use OCA\XPult\Service\ThemeFiles;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\ExAppRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * The routes of the container. Only an ExApp reaches them (#[ExAppRequired]): AppAPI checks
 * the secret of the ExApp before the request gets here. The container calls them without a
 * user and acts on the files as the user of each job.
 */
class BackendController extends OCSController {
	public function __construct(
		IRequest $request,
		private Jobs $jobs,
		private ThemeFiles $themeFiles,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * The next job with everything the container needs for it, or null when none waits.
	 */
	#[ExAppRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/backend/claim')]
	public function claim(): DataResponse {
		return new DataResponse(['job' => $this->jobs->claim()]);
	}

	#[ExAppRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/backend/reset')]
	public function reset(): DataResponse {
		$this->jobs->reset();
		return new DataResponse([]);
	}

	#[ExAppRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/backend/jobs/{id}/progress', requirements: ['id' => '\d+'])]
	public function progress(int $id, mixed $text = null): DataResponse {
		try {
			$this->jobs->progress($id, is_string($text) ? $text : '');
		} catch (InvalidJob $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_CONFLICT);
		}
		return new DataResponse([]);
	}

	#[ExAppRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/backend/jobs/{id}/finish', requirements: ['id' => '\d+'])]
	public function finish(int $id, mixed $state = null, mixed $log = null, mixed $result = null): DataResponse {
		try {
			$this->jobs->finish($id, is_string($state) ? $state : '', is_string($log) ? $log : '', is_array($result) ? $result : null);
		} catch (InvalidJob $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_CONFLICT);
		}
		return new DataResponse([]);
	}

	/**
	 * The logo or the cover of a current folder, which X-Satz stamps on the PDFs and puts into
	 * the tags of the MP3s.
	 */
	#[ExAppRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/backend/pictures/{workspace}/{kind}', requirements: ['workspace' => '\d+', 'kind' => 'logo|cover'])]
	public function picture(int $workspace, string $kind): DataResponse|DataDownloadResponse {
		$picture = $this->themeFiles->get($workspace, $kind);
		if ($picture === null) {
			return new DataResponse([], Http::STATUS_NOT_FOUND);
		}
		return new DataDownloadResponse($picture['data'], $picture['name'], $picture['mime']);
	}
}
