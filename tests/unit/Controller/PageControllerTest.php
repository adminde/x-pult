<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Unit\Controller;

use OCA\XPult\Controller\PageController;
use OCA\XPult\Service\Access;
use OCP\AppFramework\Http;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class PageControllerTest extends TestCase {
	private Access&MockObject $access;
	private PageController $controller;

	protected function setUp(): void {
		parent::setUp();
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->access = $this->createMock(Access::class);
		$this->controller = new PageController($this->createMock(IRequest::class), $session, $this->access, $this->createMock(IInitialState::class));
	}

	public function testReaderGetsThePage(): void {
		$this->access->method('canRead')->willReturn(true);

		$response = $this->controller->index();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('index', $response->getTemplateName());
	}

	public function testNonReaderGets403(): void {
		$this->access->method('canRead')->willReturn(false);

		$response = $this->controller->index();

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame('403', $response->getTemplateName());
	}
}
