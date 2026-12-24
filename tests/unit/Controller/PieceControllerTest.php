<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Unit\Controller;

use OCA\XPult\Controller\PieceController;
use OCA\XPult\Service\Access;
use OCA\XPult\Service\Catalog;
use OCA\XPult\Service\InvalidSettings;
use OCA\XPult\Service\Jobs;
use OCA\XPult\Service\Scores;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class PieceControllerTest extends TestCase {
	private Access&MockObject $access;
	private Scores&MockObject $scores;
	private Catalog&MockObject $catalog;
	private IRequest&MockObject $request;
	private PieceController $controller;
	private string $upload;

	protected function setUp(): void {
		parent::setUp();
		$this->access = $this->createMock(Access::class);
		$this->scores = $this->createMock(Scores::class);
		$this->catalog = $this->createMock(Catalog::class);
		$this->request = $this->createMock(IRequest::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));
		$jobs = $this->createMock(Jobs::class);
		$jobs->method('overview')->willReturn(['pieces' => []]);
		$this->controller = new PieceController($this->request, $session, $this->access, $this->scores, $this->catalog, $jobs, $l10n);
		$this->upload = (string)tempnam(sys_get_temp_dir(), 'pult');
		file_put_contents($this->upload, '<score-partwise/>');
	}

	protected function tearDown(): void {
		unlink($this->upload);
		parent::tearDown();
	}

	private function uploaded(): void {
		$this->request->method('getUploadedFile')->willReturn(['name' => 'Etude.musicxml', 'tmp_name' => $this->upload, 'error' => UPLOAD_ERR_OK]);
	}

	public function testFilesIsForbiddenForANonManager(): void {
		$this->access->method('canManage')->willReturn(false);
		$this->catalog->expects($this->never())->method('pieceFiles');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->files(10, 20)->getStatus());
	}

	public function testFilesIsNotFoundForAnUnknownPiece(): void {
		$this->access->method('canManage')->willReturn(true);
		$this->catalog->method('pieceFiles')->willReturn(null);

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->files(10, 20)->getStatus());
	}

	public function testFilesListsTheFilesOfThePiece(): void {
		$this->access->method('canManage')->willReturn(true);
		$file = ['fileId' => 1, 'name' => 'Etude.pdf', 'label' => '', 'kind' => 'pdf', 'path' => '/Current/Etude/Etude.pdf'];
		$this->catalog->method('pieceFiles')->with($this->anything(), 10, 20)->willReturn([$file]);

		$response = $this->controller->files(10, 20);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['files' => [$file]], $response->getData());
	}

	public function testOthersGet403AndUploadNothing(): void {
		$this->uploaded();
		$this->access->method('canManage')->willReturn(false);
		$this->scores->expects($this->never())->method('create');
		$this->scores->expects($this->never())->method('replace');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->create(41, 'Etude')->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->replace(41, 5)->getStatus());
	}

	public function testANewPieceGetsTheNameAndTheFile(): void {
		$this->uploaded();
		$this->access->method('canManage')->willReturn(true);
		$this->scores->expects($this->once())->method('create')->with($this->anything(), 41, 'Etude', 'Etude.musicxml', '<score-partwise/>');

		$this->assertSame(['pieces' => []], $this->controller->create(41, 'Etude')->getData());
	}

	public function testARefusedFileIs400WithTheReason(): void {
		$this->uploaded();
		$this->access->method('canManage')->willReturn(true);
		$this->scores->method('replace')->willThrowException(new InvalidSettings('The file must be a MusicXML file ending in .musicxml, .xml or .mxl'));

		$response = $this->controller->replace(41, 5);

		$this->assertSame([Http::STATUS_BAD_REQUEST, 'The file must be a MusicXML file ending in .musicxml, .xml or .mxl'],
			[$response->getStatus(), $response->getData()['message']]);
	}

	public function testWithoutAFileNothingIsStored(): void {
		$this->access->method('canManage')->willReturn(true);
		$this->request->method('getUploadedFile')->willReturn(null);
		$this->scores->expects($this->never())->method('create');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->create(41, 'Etude')->getStatus());
	}
}
