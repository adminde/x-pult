<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Unit\Controller;

use OCA\XPult\Controller\SettingsController;
use OCA\XPult\Service\Access;
use OCA\XPult\Service\Fields;
use OCA\XPult\Service\Settings;
use OCA\XPult\Service\SoundValidator;
use OCA\XPult\Service\ThemeFiles;
use OCA\XPult\Service\Workspaces;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class SettingsControllerTest extends TestCase {
	private Settings&MockObject $settings;
	private Workspaces&MockObject $workspaces;
	private ThemeFiles&MockObject $themeFiles;
	private Access&MockObject $access;
	private IGroupManager&MockObject $groupManager;
	private IUserManager&MockObject $userManager;
	private SettingsController $controller;

	protected function setUp(): void {
		parent::setUp();
		$this->settings = $this->createMock(Settings::class);
		$this->workspaces = $this->createMock(Workspaces::class);
		$this->themeFiles = $this->createMock(ThemeFiles::class);
		$this->access = $this->createMock(Access::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, array $parameters = []) => vsprintf($text, $parameters));
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->controller = new SettingsController(
			$this->createMock(IRequest::class),
			$this->settings,
			$this->workspaces,
			$this->themeFiles,
			new SoundValidator(new Fields($l10n)),
			$this->access,
			$session,
			$this->groupManager,
			$this->userManager,
			$l10n,
		);
		$this->groupManager->method('groupExists')->willReturnCallback(fn (string $gid) => $gid !== 'nobody');
		$this->userManager->method('userExists')->willReturn(true);
	}

	public function testSaveStoresTheInstanceAndFollowsTheFolders(): void {
		$this->settings->method('currentFolders')->willReturn([41, 43]);
		$this->access->method('canSee')->willReturnCallback(fn (IUser $user, int $id) => $id === 42);
		$this->settings->expects($this->once())->method('saveInstance')
			->with(['members'], ['member3'], ['directors'], ['manager1'], [41, 42], $this->callback(fn (array $sound) => $sound['softer'] === 21.0));
		$this->workspaces->expects($this->once())->method('sync')->with([41, 43], [41, 42]);
		$this->themeFiles->expects($this->once())->method('deleteAll')->with(43);

		$response = $this->controller->update(['members'], ['member3'], ['directors'], ['manager1'], [41, 42], ['softer' => 21]);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	public function testRejectsUnknownManagerGroup(): void {
		$this->settings->expects($this->never())->method('saveInstance');

		$response = $this->controller->update(['members'], [], ['nobody']);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['message' => 'Unknown group: nobody'], $response->getData());
	}

	public function testRejectsNewFolderTheAdminDoesNotSee(): void {
		$this->settings->method('currentFolders')->willReturn([]);
		$this->access->method('canSee')->willReturn(false);
		$this->settings->expects($this->never())->method('saveInstance');

		$response = $this->controller->update([], [], [], [], [42]);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testRejectsInvalidSound(): void {
		$this->settings->expects($this->never())->method('saveInstance');

		$response = $this->controller->update(sound: ['reverb' => 2]);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['message' => 'Reverb must be from 0 to 1'], $response->getData());
	}
}
