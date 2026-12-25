<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Unit\Service;

use OCA\XPult\Service\Catalog;
use OCA\XPult\Service\Workspaces;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CatalogTest extends TestCase {
	private const USER_ROOT = '/member1/files';

	private IRootFolder&MockObject $rootFolder;
	private Workspaces&MockObject $workspaces;
	private Folder&MockObject $userFolder;
	/** @var array<int, Folder> */
	private array $nodesById = [];
	private int $nextId = 1000;
	/** @var list<string> */
	private array $words = [];

	protected function setUp(): void {
		parent::setUp();
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->workspaces = $this->createMock(Workspaces::class);
		$this->workspaces->method('wholeNames')->willReturnCallback(fn () => $this->words);
		// Nextcloud 36 declares getUserFolder() to return IUserFolder, which 35 does not have.
		$this->userFolder = $this->createMock(interface_exists('OCP\\Files\\IUserFolder') ? 'OCP\\Files\\IUserFolder' : Folder::class);
		$this->rootFolder->method('getUserFolder')->with('member1')->willReturn($this->userFolder);
		$this->userFolder->method('getFirstNodeById')
			->willReturnCallback(fn (int $id) => $this->nodesById[$id] ?? null);
		$this->userFolder->method('getRelativePath')
			->willReturnCallback(fn (string $path) => substr($path, strlen(self::USER_ROOT)));
	}

	/**
	 * Builds a folder mock from a nested array: a string is a file name, a key with an
	 * array is a subfolder.
	 */
	private function folder(string $path, array $children): Folder&MockObject {
		$folder = $this->createMock(Folder::class);
		$folder->method('getName')->willReturn(basename($path));
		$folder->method('getPath')->willReturn($path);
		$folder->method('getId')->willReturn($this->nextId++);
		$listing = [];
		foreach ($children as $key => $child) {
			if (is_array($child)) {
				$listing[] = $this->folder("$path/$key", $child);
			} else {
				$file = $this->createMock(File::class);
				$file->method('getName')->willReturn($child);
				$file->method('getPath')->willReturn("$path/$child");
				$file->method('getId')->willReturn($this->nextId++);
				$listing[] = $file;
			}
		}
		$folder->method('getDirectoryListing')->willReturn($listing);
		return $folder;
	}

	private function section(int $id, string $name, array $children, ?string $path = null): void {
		$this->nodesById[$id] = $this->folder($path ?? self::USER_ROOT . "/$name", $children);
	}

	private function catalog(): Catalog {
		return new Catalog($this->rootFolder, $this->workspaces);
	}

	/**
	 * @return list<string>
	 */
	private function pieceNames(int $sectionId): array {
		return array_column($this->catalog()->pieces('member1', $sectionId), 'name');
	}

	public function testPiecesAreSortedCaseInsensitively(): void {
		$this->workspaces->method('sections')->willReturn([['fileId' => 1, 'name' => 'Trumpet 1']]);
		$this->section(1, 'Trumpet 1', ['polka - Trumpet 1.pdf', 'March - Trumpet 1.pdf', 'Ännchen - Trumpet 1.pdf', 'zwiefacher.pdf']);

		$this->assertSame(['Ännchen', 'March', 'polka', 'zwiefacher'], $this->pieceNames(1));
	}

	public function testFilesSortPdfAudioVideoMidiThenLabel(): void {
		$this->workspaces->method('sections')->willReturn([['fileId' => 1, 'name' => 'Trumpet 1']]);
		$this->section(1, 'Trumpet 1', [
			'March - Trumpet 1.mid', 'March - Toms.mp4', 'March - Trumpet 1.mp3', 'March - Full band.mp3',
			'March - Trumpet 1.pdf', 'March - Score.pdf',
		]);

		$files = $this->catalog()->pieces('member1', 1)[0]['files'];

		$this->assertSame(
			['March - Score.pdf', 'March - Trumpet 1.pdf', 'March - Full band.mp3', 'March - Trumpet 1.mp3', 'March - Toms.mp4', 'March - Trumpet 1.mid'],
			array_column($files, 'name'),
		);
		$this->assertSame(['pdf', 'pdf', 'audio', 'audio', 'video', 'midi'], array_column($files, 'kind'));
	}

	public function testTheScoreAndTheBandLeadTheirKind(): void {
		$this->workspaces->method('sections')->willReturn([['fileId' => 1, 'name' => 'Conductor']]);
		$this->words = ['Score', '', 'Full band'];
		$this->section(1, 'Conductor', [
			'March - Brass.pdf', 'March - Score (A3).pdf', 'March - Score.pdf', 'March.pdf',
			'March - Euphonium.mp3', 'March - Full band (live).mp3',
		]);

		$files = $this->catalog()->pieces('member1', 1)[0]['files'];

		$this->assertSame(['Score', 'Score (A3)', '', 'Brass', 'Full band (live)', 'Euphonium'], array_column($files, 'label'));
	}

	public function testTheScoreLeadsInAPieceWithASeparatorInItsName(): void {
		$this->workspaces->method('sections')->willReturn([['fileId' => 1, 'name' => 'Conductor']]);
		$this->words = ['Score'];
		$this->section(1, 'Conductor', ['March (2026) - Brass.pdf', 'March (2026) - Score.pdf']);

		$files = $this->catalog()->pieces('member1', 1)[0]['files'];

		$this->assertSame(['March (2026) - Score.pdf', 'March (2026) - Brass.pdf'], array_column($files, 'name'));
	}

	public function testFilesInSubfoldersBelongToTheirPiece(): void {
		$this->workspaces->method('sections')->willReturn([['fileId' => 1, 'name' => 'Trumpet 1']]);
		$this->section(1, 'Trumpet 1', ['Sheets' => ['March - Trumpet 1.pdf'], 'Audio' => ['March - Full band.mp3']]);

		$pieces = $this->catalog()->pieces('member1', 1);

		$this->assertSame(['March'], array_column($pieces, 'name'));
		$this->assertSame(['Trumpet 1', 'Full band'], array_column($pieces[0]['files'], 'label'));
	}

	public function testFileInFolderNamedAfterKnownPieceBelongsToIt(): void {
		$this->workspaces->method('sections')->willReturn([['fileId' => 1, 'name' => 'Percussion']]);
		$this->section(1, 'Percussion', ['Sheets' => ['March - Toms.pdf'], 'Video' => ['march' => ['Toms.mp4']]]);

		$pieces = $this->catalog()->pieces('member1', 1);

		$this->assertSame(['March'], array_column($pieces, 'name'));
		$this->assertSame(['Toms', 'Toms'], array_column($pieces[0]['files'], 'label'));
		$this->assertSame(['pdf', 'video'], array_column($pieces[0]['files'], 'kind'));
	}

	public function testHiddenAndOtherFilesAreLeftOut(): void {
		$this->workspaces->method('sections')->willReturn([['fileId' => 1, 'name' => 'Trumpet 1']]);
		$this->section(1, 'Trumpet 1', ['notes.txt', '.hidden.pdf', '.trash' => ['Polka.pdf'], 'March.pdf']);

		$this->assertSame(['March'], $this->pieceNames(1));
	}

	public function testSectionNotInSettingsIsNull(): void {
		$this->workspaces->method('sections')->willReturn([['fileId' => 1, 'name' => 'Trumpet 1']]);
		$this->section(1, 'Trumpet 1', ['March.pdf']);
		$this->section(2, 'Private', ['Secret.pdf']);

		$this->assertNull($this->catalog()->pieces('member1', 2));
	}

	public function testDeletedSectionFolderIsLeftOut(): void {
		$this->workspaces->method('sections')->willReturn([
			['fileId' => 1, 'name' => 'Trumpet 1'],
			['fileId' => 2, 'name' => 'Gone'],
		]);
		$this->section(1, 'Trumpet 1', ['March.pdf']);

		$this->assertSame([['id' => 1, 'name' => 'Trumpet 1']], $this->catalog()->sections('member1'));
		$this->assertNull($this->catalog()->pieces('member1', 2));
	}

	public function testPathIsTheUsersOwnPath(): void {
		$this->workspaces->method('sections')->willReturn([['fileId' => 1, 'name' => 'Percussion']]);
		$this->section(1, 'Percussion', ['Sheets' => ['March - Toms.pdf']], self::USER_ROOT . '/My drums');

		$file = $this->catalog()->pieces('member1', 1)[0]['files'][0];

		$this->assertSame('/My drums/Sheets/March - Toms.pdf', $file['path']);
	}
}
