<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Integration\Service;

use OCA\XPult\Service\InvalidSettings;
use OCA\XPult\Service\Scores;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Server;
use PHPUnit\Framework\TestCase;

/**
 * Uploads of the manager into the seeded current folder Current of dev/seed.py, whose folder
 * for MusicXML is Data. Every test leaves the folder as it found it.
 */
class ScoresTest extends TestCase {
	private const XML = "<?xml version=\"1.0\"?>\n<score-partwise version=\"4.0\"><part-list/></score-partwise>\n";

	private Scores $scores;
	private IUser $manager;
	private Folder $current;

	protected function setUp(): void {
		parent::setUp();
		$this->scores = Server::get(Scores::class);
		$manager = Server::get(IUserManager::class)->get('manager');
		$this->assertNotNull($manager);
		$this->manager = $manager;
		$current = Server::get(IRootFolder::class)->getUserFolder('manager')->get('Current');
		$this->assertInstanceOf(Folder::class, $current);
		$this->current = $current;
	}

	protected function tearDown(): void {
		if ($this->current->nodeExists('Uploaded')) {
			$this->current->get('Uploaded')->delete();
		}
		parent::tearDown();
	}

	public function testANewPieceGetsItsFolderAndItsMusicXmlInTheFolderForMusicXml(): void {
		$this->scores->create($this->manager, $this->current->getId(), ' Uploaded ', 'export from Dorico.musicxml', self::XML);

		$this->assertSame(self::XML, $this->file('Uploaded/Data/Uploaded.musicxml'));
	}

	public function testAPieceThatExistsIsNotOverwritten(): void {
		$this->expectException(InvalidSettings::class);
		$this->expectExceptionMessage('Etude exists already');
		$this->scores->create($this->manager, $this->current->getId(), 'Etude', 'Etude.musicxml', self::XML);
	}

	public function testOnlyMusicXmlIsAccepted(): void {
		$this->expectException(InvalidSettings::class);
		$this->expectExceptionMessage('must be a MusicXML file');
		try {
			$this->scores->create($this->manager, $this->current->getId(), 'Uploaded', 'notes.xml', '<html></html>');
		} finally {
			$this->assertFalse($this->current->nodeExists('Uploaded'));
		}
	}

	public function testANewVersionReplacesTheMusicXml(): void {
		$this->scores->create($this->manager, $this->current->getId(), 'Uploaded', 'a.musicxml', self::XML);
		$piece = $this->current->get('Uploaded')->getId();
		$newer = str_replace('4.0', '4.1', self::XML);

		$this->scores->replace($this->manager, $this->current->getId(), $piece, 'b.musicxml', $newer);

		$this->assertSame($newer, $this->file('Uploaded/Data/Uploaded.musicxml'));
	}

	public function testANewVersionWithAnotherExtensionTakesThePlaceOfTheOldFile(): void {
		$this->scores->create($this->manager, $this->current->getId(), 'Uploaded', 'a.musicxml', self::XML);
		$piece = $this->current->get('Uploaded')->getId();

		$this->scores->replace($this->manager, $this->current->getId(), $piece, 'b.mxl', "PK\x03\x04 compressed");

		$this->assertSame("PK\x03\x04 compressed", $this->file('Uploaded/Data/Uploaded.mxl'));
		$this->assertFalse($this->current->nodeExists('Uploaded/Data/Uploaded.musicxml'));
	}

	private function file(string $path): string {
		$file = $this->current->get($path);
		$this->assertInstanceOf(\OCP\Files\File::class, $file);
		return $file->getContent();
	}
}
