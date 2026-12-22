<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Unit\Controller;

use OCA\XPult\Controller\SettingsController;
use OCA\XPult\Service\Fields;
use OCA\XPult\Service\Settings;
use OCA\XPult\Service\SoundValidator;
use OCP\AppFramework\Http;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class SettingsControllerTest extends TestCase {
	private Settings&MockObject $settings;
	private IGroupManager&MockObject $groupManager;
	private IUserManager&MockObject $userManager;
	private SettingsController $controller;

	protected function setUp(): void {
		parent::setUp();
		$this->settings = $this->createMock(Settings::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, array $parameters = []) => vsprintf($text, $parameters));
		$this->controller = new SettingsController(
			$this->createMock(IRequest::class),
			$this->settings,
			new SoundValidator(new Fields($l10n)),
			$this->groupManager,
			$this->userManager,
			$l10n,
		);
		$this->groupManager->method('groupExists')->willReturnCallback(fn (string $gid) => $gid !== 'nobody');
		$this->userManager->method('userExists')->willReturn(true);
	}

	public function testSaveStoresTheInstance(): void {
		$this->settings->expects($this->once())->method('saveInstance')
			->with(['members'], ['member3'], ['directors'], ['manager1'], $this->callback(fn (array $sound) => $sound['softer'] === 21.0));

		$response = $this->controller->update(['members'], ['member3'], ['directors'], ['manager1'], ['softer' => 21]);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	public function testRejectsUnknownManagerGroup(): void {
		$this->settings->expects($this->never())->method('saveInstance');

		$response = $this->controller->update(['members'], [], ['nobody']);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['message' => 'Unknown group: nobody'], $response->getData());
	}

	public function testRejectsInvalidSound(): void {
		$this->settings->expects($this->never())->method('saveInstance');

		$response = $this->controller->update(sound: ['reverb' => 2]);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['message' => 'Reverb must be from 0 to 1'], $response->getData());
	}

	public function testPrincipalsListEveryGroupAndPerson(): void {
		// Not the sharees API: that one finds only whom the admin may share with.
		$group = $this->createMock(IGroup::class);
		$group->method('getGID')->willReturn('trumpet-1');
		$group->method('getDisplayName')->willReturn('Trumpet 1');
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('member3');
		$user->method('getDisplayName')->willReturn('Member Three');
		$this->groupManager->method('search')->with('t', 20)->willReturn([$group]);
		$this->userManager->method('searchDisplayName')->with('t', 20)->willReturn([$user]);

		$this->assertSame(['principals' => [
			['type' => 'group', 'id' => 'trumpet-1', 'label' => 'Trumpet 1'],
			['type' => 'user', 'id' => 'member3', 'label' => 'Member Three'],
		]], $this->controller->principals('t')->getData());
	}
}
