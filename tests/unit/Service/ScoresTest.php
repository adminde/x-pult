<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Unit\Service;

use OCA\XPult\Service\Fields;
use OCA\XPult\Service\InvalidSettings;
use OCA\XPult\Service\Scores;
use OCA\XPult\Service\Workspaces;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotPermittedException;
use OCP\IL10N;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

class ScoresTest extends TestCase {
	public function testANewPieceWhoseMusicXmlCannotBeWrittenLeavesNoFolderBehind(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, array $parameters = []) => vsprintf($text, $parameters));
		$data = $this->createMock(Folder::class);
		$data->method('newFile')->willThrowException(new NotPermittedException('quota'));
		$piece = $this->createMock(Folder::class);
		$piece->method('nodeExists')->willReturn(false);
		$piece->method('newFolder')->with('Data')->willReturn($data);
		$piece->expects($this->once())->method('delete');
		$current = $this->createMock(Folder::class);
		$current->method('nodeExists')->willReturn(false);
		$current->method('newFolder')->with('Polka')->willReturn($piece);
		// Nextcloud 36 declares getUserFolder() to return IUserFolder, which 35 does not have.
		$userFolder = $this->createMock(interface_exists('OCP\\Files\\IUserFolder') ? 'OCP\\Files\\IUserFolder' : Folder::class);
		$userFolder->method('getFirstNodeById')->with(41)->willReturn($current);
		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->willReturn($userFolder);
		$workspaces = $this->createMock(Workspaces::class);
		$workspaces->method('get')->willReturn(['names' => ['musicxmlPath' => 'Data']]);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('manager1');

		$this->expectException(InvalidSettings::class);
		$this->expectExceptionMessage('You may not write to the current folder');
		(new Scores($rootFolder, $workspaces, new Fields($l10n)))
			->create($user, 41, 'Polka', 'Polka.musicxml', '<score-partwise version="4.0"/>');
	}
}
