<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Unit\Service;

use OCA\XPult\Service\Access;
use OCA\XPult\Service\Settings;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class AccessTest extends TestCase {
	private Settings&MockObject $settings;
	private IGroupManager&MockObject $groupManager;
	private Access $access;

	protected function setUp(): void {
		parent::setUp();
		$this->settings = $this->createMock(Settings::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->access = new Access($this->settings, $this->groupManager);
	}

	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}

	public function testAdminCanAlwaysRead(): void {
		$this->settings->method('readGroups')->willReturn([]);
		$this->settings->method('readUsers')->willReturn([]);
		$this->groupManager->method('isAdmin')->with('admin')->willReturn(true);

		$this->assertTrue($this->access->canRead($this->user('admin')));
	}

	public function testNobodyElseReadsWithEmptyLists(): void {
		$this->settings->method('readGroups')->willReturn([]);
		$this->settings->method('readUsers')->willReturn([]);
		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->groupManager->method('isInGroup')->willReturn(true);

		$this->assertFalse($this->access->canRead($this->user('member1')));
	}

	public function testMemberOfReadGroupCanRead(): void {
		$this->settings->method('readGroups')->willReturn(['members']);
		$this->settings->method('readUsers')->willReturn([]);
		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->groupManager->method('isInGroup')->willReturnMap([['member1', 'members', true]]);

		$this->assertTrue($this->access->canRead($this->user('member1')));
	}

	public function testListedUserCanRead(): void {
		$this->settings->method('readGroups')->willReturn(['members']);
		$this->settings->method('readUsers')->willReturn(['member3']);
		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->groupManager->method('isInGroup')->willReturn(false);

		$this->assertTrue($this->access->canRead($this->user('member3')));
	}

	public function testOtherUserCannotRead(): void {
		$this->settings->method('readGroups')->willReturn(['members']);
		$this->settings->method('readUsers')->willReturn(['member1']);
		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->groupManager->method('isInGroup')->willReturn(false);

		$this->assertFalse($this->access->canRead($this->user('member3')));
	}

	public function testNullUserCannotRead(): void {
		$this->settings->method('readGroups')->willReturn(['members']);
		$this->settings->method('readUsers')->willReturn([]);

		$this->assertFalse($this->access->canRead(null));
	}
}
