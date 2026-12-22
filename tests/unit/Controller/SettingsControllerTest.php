<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Unit\Controller;

use OCA\XPult\Controller\SettingsController;
use OCA\XPult\Service\Settings;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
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
			$this->groupManager,
			$this->userManager,
			$l10n,
		);
	}

	public function testSaveStoresAllThreeLists(): void {
		$this->groupManager->method('groupExists')->willReturn(true);
		$this->userManager->method('userExists')->willReturn(true);
		$this->settings->expects($this->once())
			->method('save')
			->with(['members'], ['member3'], [['fileId' => 12, 'name' => 'Trumpet 1']]);

		$response = $this->controller->update(['members'], ['member3'], [['fileId' => 12, 'name' => 'Trumpet 1']]);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['status' => 'ok'], $response->getData());
	}

	public function testRejectsSectionWithoutFileId(): void {
		$this->groupManager->method('groupExists')->willReturn(true);
		$this->settings->expects($this->never())->method('save');

		$response = $this->controller->update([], [], [['name' => 'Trumpet 1']]);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertArrayHasKey('message', $response->getData());
	}

	public function testRejectsUnknownGroup(): void {
		$this->groupManager->method('groupExists')->with('nobody')->willReturn(false);
		$this->settings->expects($this->never())->method('save');

		$response = $this->controller->update(['nobody'], [], []);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertArrayHasKey('message', $response->getData());
	}

	public function testRejectsUnknownUser(): void {
		$this->userManager->method('userExists')->with('nobody')->willReturn(false);
		$this->settings->expects($this->never())->method('save');

		$response = $this->controller->update([], ['nobody'], []);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}
}
