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
use OCA\XPult\Service\SoundFonts;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\ExAppRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\StreamResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * The routes of the container. Only an ExApp reaches them (#[ExAppRequired]): AppAPI checks
 * the secret of the ExApp before the request gets here. The container claims and ends the
 * jobs without a user, and fetches SoundFonts and works on the files as the user of a job.
 */
class BackendController extends OCSController {
	public function __construct(
		IRequest $request,
		private Jobs $jobs,
		private SoundFonts $soundFonts,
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

	/**
	 * Called during a job, so that the page does not take a long build for a container that is down.
	 */
	#[ExAppRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/backend/alive')]
	public function alive(): DataResponse {
		$this->jobs->alive();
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
	 * A SoundFont as it was uploaded. The file is streamed and not wrapped in OCS, since
	 * SoundFonts reach hundreds of megabytes.
	 *
	 * @return DataResponse<Http::STATUS_NOT_FOUND, array{message: string}, array{}>|StreamResponse<Http::STATUS_OK, array<string, mixed>>
	 */
	#[ExAppRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/backend/soundfonts/{name}')]
	public function soundFont(string $name): DataResponse|StreamResponse {
		$file = $this->soundFonts->file($name);
		$stream = $file?->read();
		if ($file === null || !is_resource($stream)) {
			return new DataResponse(['message' => 'No SoundFont ' . $name], Http::STATUS_NOT_FOUND);
		}
		$response = new StreamResponse($stream);
		$response->addHeader('Content-Type', 'application/octet-stream');
		$response->addHeader('Content-Length', (string)$file->getSize());
		return $response;
	}
}
