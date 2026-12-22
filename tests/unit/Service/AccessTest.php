<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Unit\Service;

use OCA\XPult\Service\Access;
use OCA\XPult\Service\Settings;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class AccessTest extends TestCase {
	private Settings&MockObject $settings;
	private IGroupManager&MockObject $groupManager;
	private IRootFolder&MockObject $rootFolder;
	private Access $access;

	protected function setUp(): void {
		parent::setUp();
		$this->settings = $this->createMock(Settings::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->access = new Access($this->settings, $this->groupManager, $this->rootFolder);
	}

	private function userFolder(): Folder&MockObject {
		// Nextcloud 36 declares getUserFolder() to return IUserFolder, which 35 does not have.
		return $this->createMock(interface_exists('OCP\\Files\\IUserFolder') ? 'OCP\\Files\\IUserFolder' : Folder::class);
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

	private function noLists(): void {
		$this->settings->method('readGroups')->willReturn([]);
		$this->settings->method('readUsers')->willReturn([]);
		$this->settings->method('manageGroups')->willReturn([]);
		$this->settings->method('manageUsers')->willReturn([]);
	}

	public function testManagerMayRead(): void {
		$this->settings->method('readGroups')->willReturn([]);
		$this->settings->method('readUsers')->willReturn([]);
		$this->settings->method('manageGroups')->willReturn([]);
		$this->settings->method('manageUsers')->willReturn(['manager1']);
		$this->groupManager->method('isAdmin')->willReturn(false);

		$this->assertTrue($this->access->isManager($this->user('manager1')));
		$this->assertTrue($this->access->canRead($this->user('manager1')));
	}

	public function testManagerByGroup(): void {
		$this->settings->method('manageGroups')->willReturn(['directors']);
		$this->settings->method('manageUsers')->willReturn([]);
		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->groupManager->method('isInGroup')->willReturnMap([['manager1', 'directors', true]]);

		$this->assertTrue($this->access->isManager($this->user('manager1')));
	}

	public function testReaderIsNoManager(): void {
		$this->settings->method('readGroups')->willReturn([]);
		$this->settings->method('readUsers')->willReturn(['member1']);
		$this->settings->method('manageGroups')->willReturn([]);
		$this->settings->method('manageUsers')->willReturn([]);
		$this->groupManager->method('isAdmin')->willReturn(false);

		$this->assertTrue($this->access->canRead($this->user('member1')));
		$this->assertFalse($this->access->isManager($this->user('member1')));
	}

	public function testAdminIsManager(): void {
		$this->noLists();
		$this->groupManager->method('isAdmin')->with('admin')->willReturn(true);

		$this->assertTrue($this->access->isManager($this->user('admin')));
	}

	public function testManagerSeesOnlyTheCurrentFoldersInTheirFiles(): void {
		$this->settings->method('manageUsers')->willReturn(['manager1']);
		$this->settings->method('manageGroups')->willReturn([]);
		$this->settings->method('currentFolders')->willReturn([41, 42]);
		$this->groupManager->method('isAdmin')->willReturn(false);
		$folder = $this->createMock(Folder::class);
		$folder->method('getName')->willReturn('Current');
		$folder->method('getPath')->willReturn('/manager1/files/Band/Current');
		$userFolder = $this->userFolder();
		$userFolder->method('getFirstNodeById')->willReturnMap([[41, $folder], [42, null]]);
		$userFolder->method('getRelativePath')->willReturn('/Band/Current');
		$this->rootFolder->method('getUserFolder')->with('manager1')->willReturn($userFolder);

		$user = $this->user('manager1');
		$this->assertSame([['fileId' => 41, 'name' => 'Current', 'path' => '/Band/Current']], $this->access->workspacesOf($user));
		$this->assertTrue($this->access->canManage($user, 41));
		$this->assertFalse($this->access->canManage($user, 42));
	}

	public function testReaderManagesNothing(): void {
		$this->noLists();
		$this->settings->method('currentFolders')->willReturn([41]);
		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->rootFolder->expects($this->never())->method('getUserFolder');

		$this->assertSame([], $this->access->workspacesOf($this->user('member1')));
	}

	public function testReaderCountsTellHowManyReadersSeeEachFolder(): void {
		$this->settings->method('readUsers')->willReturn(['member3']);
		$this->settings->method('readGroups')->willReturn(['members']);
		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willReturn([$this->user('member1'), $this->user('member2'), $this->user('member3')]);
		$this->groupManager->method('get')->with('members')->willReturn($group);
		// member1 sees folder 11, nobody sees folder 12.
		$this->rootFolder->method('getUserFolder')->willReturnCallback(function (string $uid): Folder {
			$folder = $this->userFolder();
			$folder->method('getFirstNodeById')->willReturnCallback(
				fn (int $id) => $uid === 'member1' && $id === 11 ? $this->createMock(Folder::class) : null);
			return $folder;
		});

		$this->assertSame([
			'11' => ['seeing' => 1, 'total' => 3],
			'12' => ['seeing' => 0, 'total' => 3],
		], $this->access->readerCounts([11, 12]));
	}

	public function testTheTopOfTheOwnFilesIsNoFolderToChoose(): void {
		$userFolder = $this->userFolder();
		$userFolder->method('getId')->willReturn(7);
		$userFolder->method('getFirstNodeById')->willReturnCallback(fn (int $id) => $id === 7 ? $userFolder : $this->createMock(Folder::class));
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		$this->assertFalse($this->access->canSee($this->user('manager1'), 7));
		$this->assertTrue($this->access->canSee($this->user('manager1'), 8));
	}
}
