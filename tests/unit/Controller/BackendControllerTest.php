<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Unit\Controller;

use OCA\XPult\Controller\BackendController;
use OCA\XPult\Service\Jobs;
use OCA\XPult\Service\SoundFonts;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\StreamResponse;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class BackendControllerTest extends TestCase {
	private SoundFonts&MockObject $soundFonts;
	private BackendController $controller;

	protected function setUp(): void {
		parent::setUp();
		$this->soundFonts = $this->createMock(SoundFonts::class);
		$this->controller = new BackendController($this->createMock(IRequest::class), $this->createMock(Jobs::class), $this->soundFonts);
	}

	public function testStreamsTheSoundFont(): void {
		$stream = fopen('php://memory', 'r+');
		$file = $this->createMock(ISimpleFile::class);
		$file->method('read')->willReturn($stream);
		$file->method('getSize')->willReturn(12);
		$this->soundFonts->method('file')->with('Brass')->willReturn($file);

		$response = $this->controller->soundFont('Brass');

		$this->assertInstanceOf(StreamResponse::class, $response);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	public function testAnswersNotFoundForAnUnknownSoundFont(): void {
		$this->soundFonts->method('file')->willReturn(null);

		$response = $this->controller->soundFont('Other');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}
}
