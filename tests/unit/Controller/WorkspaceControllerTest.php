<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Unit\Controller;

use OCA\XPult\Controller\WorkspaceController;
use OCA\XPult\Service\Access;
use OCA\XPult\Service\Catalog;
use OCA\XPult\Service\Fields;
use OCA\XPult\Service\Jobs;
use OCA\XPult\Service\Settings;
use OCA\XPult\Service\ThemeFiles;
use OCA\XPult\Service\Workspaces;
use OCA\XPult\Service\WorkspaceValidator;
use OCA\XPult\Tests\Unit\Service\WorkspaceValidatorTest;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class WorkspaceControllerTest extends TestCase {
	private Access&MockObject $access;
	private Settings&MockObject $settings;
	private Workspaces&MockObject $workspaces;
	private ThemeFiles&MockObject $themeFiles;
	private Catalog&MockObject $catalog;
	private Jobs&MockObject $jobs;
	private IRequest&MockObject $request;
	private WorkspaceController $controller;

	protected function setUp(): void {
		parent::setUp();
		$this->access = $this->createMock(Access::class);
		$this->settings = $this->createMock(Settings::class);
		$this->workspaces = $this->createMock(Workspaces::class);
		$this->themeFiles = $this->createMock(ThemeFiles::class);
		$this->catalog = $this->createMock(Catalog::class);
		$this->jobs = $this->createMock(Jobs::class);
		$this->request = $this->createMock(IRequest::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, array $parameters = []) => vsprintf($text, $parameters));
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('manager1');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$this->controller = new WorkspaceController($this->request, $session, $this->access, $this->settings, $this->workspaces,
			new WorkspaceValidator(new Fields($l10n)), $this->themeFiles, $this->catalog, $this->jobs, $l10n);
	}

	public function testRoutesAnswer403ForOthers(): void {
		$this->access->method('canManage')->willReturn(false);
		$this->workspaces->expects($this->never())->method('save');
		$this->themeFiles->expects($this->never())->method('delete');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->show(41)->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->update(41, [])->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->parts(41)->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->upload(41, 'logo')->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->picture(41, 'logo')->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->removePicture(41, 'logo')->getStatus());
	}

	public function testSaveAnswersTheDocument(): void {
		$this->access->method('canManage')->willReturn(true);
		$this->access->method('canSee')->willReturn(true);
		$this->workspaces->method('get')->willReturn(WorkspaceValidator::defaults());
		$this->catalog->method('folderOf')->willReturn(['name' => 'Folder', 'path' => '/Folder']);
		$this->catalog->method('subfolders')->willReturn(['March']);
		$document = WorkspaceValidatorTest::exampleDocument();
		$this->workspaces->expects($this->once())->method('save')->with(41, $document);

		$response = $this->controller->update(41, $document);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData();
		$this->assertSame($document, $data['document']);
		$this->assertSame(['March'], $data['pieces']);
		$this->assertSame(['name' => 'Folder', 'path' => '/Folder'], ((array)$data['folders'])['90']);
	}

	public function testSaveRefusesUnseenSectionFolder(): void {
		$this->access->method('canManage')->willReturn(true);
		$this->access->method('canSee')->willReturnCallback(fn (IUser $user, int $id) => $id !== 16);
		$this->workspaces->method('get')->willReturn(WorkspaceValidator::defaults());
		$this->workspaces->expects($this->never())->method('save');

		$response = $this->controller->update(41, WorkspaceValidatorTest::exampleDocument());

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testSaveKeepsAFolderThatIsInTheSettingsAlready(): void {
		$this->access->method('canManage')->willReturn(true);
		$this->access->method('canSee')->willReturnCallback(fn (IUser $user, int $id) => $id !== 16);
		$document = WorkspaceValidatorTest::exampleDocument();
		$this->workspaces->method('get')->willReturn($document);
		$this->workspaces->expects($this->once())->method('save');

		$this->assertSame(Http::STATUS_OK, $this->controller->update(41, $document)->getStatus());
	}

	public function testSaveRefusesInvalidDocument(): void {
		$this->access->method('canManage')->willReturn(true);
		$document = WorkspaceValidatorTest::exampleDocument();
		$document['groups'][0]['name'] = 'Full band';
		$this->workspaces->expects($this->never())->method('save');

		$response = $this->controller->update(41, $document);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['message' => 'The group Full band has the score name or the band name'], $response->getData());
	}

	public function testUploadWithoutFileIs400(): void {
		$this->access->method('canManage')->willReturn(true);
		$this->request->method('getUploadedFile')->willReturn(null);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->upload(41, 'cover')->getStatus());
	}

	public function testManagerAddsAFolderTheySee(): void {
		$this->access->method('isManager')->willReturn(true);
		$this->access->method('canSee')->willReturn(true);
		$this->settings->method('currentFolders')->willReturn([41]);
		$this->settings->expects($this->once())->method('saveCurrentFolders')->with([41, 42]);
		$this->workspaces->expects($this->once())->method('sync')->with([41], [41, 42]);

		$this->assertSame(Http::STATUS_OK, $this->controller->add(42)->getStatus());
	}

	public function testAddRefusesFolderTheManagerDoesNotSee(): void {
		$this->access->method('isManager')->willReturn(true);
		$this->access->method('canSee')->willReturn(false);
		$this->settings->expects($this->never())->method('saveCurrentFolders');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->add(42)->getStatus());
	}

	public function testReaderMayNotAdd(): void {
		$this->access->method('isManager')->willReturn(false);
		$this->settings->expects($this->never())->method('saveCurrentFolders');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->add(42)->getStatus());
	}

	public function testRemoveDropsTheFolderItsPicturesAndItsJobs(): void {
		$this->access->method('canManage')->willReturn(true);
		$this->settings->method('currentFolders')->willReturn([41, 42]);
		$this->settings->expects($this->once())->method('saveCurrentFolders')->with([42]);
		$this->workspaces->expects($this->once())->method('sync')->with([41, 42], [42]);
		$this->themeFiles->expects($this->once())->method('deleteAll')->with(41);
		$this->jobs->expects($this->once())->method('forget')->with(41);

		$this->assertSame(Http::STATUS_OK, $this->controller->remove(41)->getStatus());
	}

	public function testRemoveOfAnotherFolderIs403(): void {
		$this->access->method('canManage')->willReturn(false);
		$this->settings->expects($this->never())->method('saveCurrentFolders');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->remove(41)->getStatus());
	}

	public function testReaderMayNotListCurrentFolders(): void {
		$this->access->method('isManager')->willReturn(false);
		$this->access->expects($this->never())->method('workspacesOf');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->index()->getStatus());
	}

	public function testSaveRefusesTheCurrentFolderAsSectionOrArchive(): void {
		$this->access->method('canManage')->willReturn(true);
		$this->access->method('canSee')->willReturn(true);
		$this->workspaces->method('get')->willReturn(WorkspaceValidator::defaults());
		$this->workspaces->expects($this->never())->method('save');
		$document = WorkspaceValidatorTest::exampleDocument();
		$document['archiveFolder'] = 41;

		$response = $this->controller->update(41, $document);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['message' => 'The current folder cannot be the folder of a section or the archive'], $response->getData());
	}
}
