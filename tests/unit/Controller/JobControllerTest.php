<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Unit\Controller;

use OCA\XPult\Controller\JobController;
use OCA\XPult\Service\Access;
use OCA\XPult\Service\InvalidJob;
use OCA\XPult\Service\Jobs;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class JobControllerTest extends TestCase {
	private Access&MockObject $access;
	private Jobs&MockObject $jobs;
	private JobController $controller;

	protected function setUp(): void {
		parent::setUp();
		$this->access = $this->createMock(Access::class);
		$this->jobs = $this->createMock(Jobs::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->controller = new JobController($this->createMock(IRequest::class), $session, $this->access, $this->jobs, $l10n);
	}

	public function testOthersGet403AndStartNothing(): void {
		$this->access->method('canManage')->willReturn(false);
		$this->access->method('isManager')->willReturn(false);
		$this->jobs->expects($this->never())->method('start');
		$this->jobs->expects($this->never())->method('confirm');
		$this->jobs->expects($this->never())->method('cancel');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->index(41)->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->start(41, 'build', 5)->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->confirm(1)->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->cancel(1)->getStatus());
	}

	public function testARefusedJobIs400WithTheReason(): void {
		$this->access->method('canManage')->willReturn(true);
		$this->jobs->method('start')->willThrowException(new InvalidJob('This job is waiting or running already'));

		$response = $this->controller->start(41, 'build', 5);

		$this->assertSame([Http::STATUS_BAD_REQUEST, ['message' => 'This job is waiting or running already']],
			[$response->getStatus(), $response->getData()]);
	}
}
