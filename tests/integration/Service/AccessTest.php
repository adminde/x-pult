<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Integration\Service;

use OCA\XPult\Service\Access;
use OCA\XPult\Service\Settings;
use OCP\Files\IRootFolder;
use OCP\IUserManager;
use OCP\Server;
use PHPUnit\Framework\TestCase;

/**
 * Managers against the seeded shares of dev/seed.py: the section folders stand in for current
 * folders here. Percussion is shared with member2 only, who renamed it to "My drums".
 */
class AccessTest extends TestCase {
	private Settings $settings;
	private Access $access;
	private IUserManager $userManager;
	/** @var array{list<string>, list<string>, list<string>, list<string>, array<string, mixed>} */
	private array $saved;
	/** @var list<int> */
	private array $folders;
	private int $percussionId;

	protected function setUp(): void {
		parent::setUp();
		$this->settings = Server::get(Settings::class);
		$this->access = Server::get(Access::class);
		$this->userManager = Server::get(IUserManager::class);
		$this->saved = [$this->settings->readGroups(), $this->settings->readUsers(), $this->settings->manageGroups(),
			$this->settings->manageUsers(), $this->settings->sound()];
		$this->folders = $this->settings->currentFolders();

		$admin = Server::get(IRootFolder::class)->getUserFolder('admin');
		$this->percussionId = $admin->get('Sections/Percussion')->getId();
		$this->settings->saveInstance($this->saved[0], $this->saved[1], [], ['member1', 'member2'], $this->saved[4]);
		$this->settings->saveCurrentFolders([$this->percussionId]);
	}

	protected function tearDown(): void {
		$this->settings->saveInstance(...$this->saved);
		$this->settings->saveCurrentFolders($this->folders);
		parent::tearDown();
	}

	public function testManagerSeesOnlySharedCurrentFolders(): void {
		$member2 = $this->userManager->get('member2');
		$this->assertNotNull($member2);

		$this->assertSame([['fileId' => $this->percussionId, 'name' => 'My drums', 'path' => '/My drums']],
			$this->access->workspacesOf($member2));
	}

	public function testUnsharedFolderIsNotManageable(): void {
		$member1 = $this->userManager->get('member1');
		$this->assertNotNull($member1);

		$this->assertSame([], $this->access->workspacesOf($member1));
		$this->assertFalse($this->access->canManage($member1, $this->percussionId));
		$this->assertFalse($this->access->canSee($member1, $this->percussionId));
	}
}
