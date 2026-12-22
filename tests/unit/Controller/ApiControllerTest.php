<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Unit\Controller;

use OCA\XPult\Controller\ApiController;
use OCA\XPult\Service\Access;
use OCA\XPult\Service\Catalog;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ApiControllerTest extends TestCase {
	private Access&MockObject $access;
	private Catalog&MockObject $catalog;
	private ApiController $controller;

	protected function setUp(): void {
		parent::setUp();
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('member1');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$this->access = $this->createMock(Access::class);
		$this->catalog = $this->createMock(Catalog::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, array $parameters = []) => vsprintf($text, $parameters));
		$this->controller = new ApiController($this->createMock(IRequest::class), $session, $this->access, $this->catalog, $l10n);
	}

	public function testReaderGetsSectionsAndPieces(): void {
		$this->access->method('canRead')->willReturn(true);
		$this->catalog->method('sections')->with('member1')->willReturn([['id' => 1, 'name' => 'Trumpet 1']]);
		$this->catalog->method('pieces')->with('member1', 1)->willReturn([['name' => 'March', 'files' => []]]);

		$this->assertSame(['sections' => [['id' => 1, 'name' => 'Trumpet 1']]], $this->controller->sections()->getData());
		$this->assertSame(['pieces' => [['name' => 'March', 'files' => []]]], $this->controller->pieces(1)->getData());
	}

	public function testNonReaderGets403OnBothRoutes(): void {
		$this->access->method('canRead')->willReturn(false);
		$this->catalog->expects($this->never())->method('sections');
		$this->catalog->expects($this->never())->method('pieces');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->sections()->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->pieces(1)->getStatus());
	}

	public function testUnknownSectionGives404(): void {
		$this->access->method('canRead')->willReturn(true);
		$this->catalog->method('pieces')->willReturn(null);

		$response = $this->controller->pieces(99);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertArrayHasKey('message', $response->getData());
	}
}
