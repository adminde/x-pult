<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Integration\Service;

use OCA\XPult\Service\Catalog;
use OCA\XPult\Service\Settings;
use OCA\XPult\Service\Workspaces;
use OCA\XPult\Service\WorkspaceValidator;
use OCP\Files\IRootFolder;
use OCP\Server;
use PHPUnit\Framework\TestCase;

/**
 * Runs inside the instance of dev/compose.yaml against the files of dev/seed.py. The
 * settings are replaced for each test and restored afterwards.
 */
class CatalogTest extends TestCase {
	private Settings $settings;
	private Workspaces $workspaces;
	private int $sectionsId;
	private Catalog $catalog;
	private IRootFolder $rootFolder;
	/** @var array{list<string>, list<string>, list<string>, list<string>, array<string, mixed>} */
	private array $saved;
	/** @var list<int> */
	private array $folders;
	/** @var array<string, mixed> The settings dev/seed.py gives the folder Sections. */
	private array $savedWorkspace;
	private int $percussionId;
	private int $conductorId;

	protected function setUp(): void {
		parent::setUp();
		$this->settings = Server::get(Settings::class);
		$this->catalog = Server::get(Catalog::class);
		$this->rootFolder = Server::get(IRootFolder::class);
		$this->workspaces = Server::get(Workspaces::class);
		$this->saved = [$this->settings->readGroups(), $this->settings->readUsers(), $this->settings->manageGroups(),
			$this->settings->manageUsers(), $this->settings->sound()];
		$this->folders = $this->settings->currentFolders();

		$admin = $this->rootFolder->getUserFolder('admin');
		$this->percussionId = $admin->get('Sections/Percussion')->getId();
		$this->conductorId = $admin->get('Sections/Conductor')->getId();
		// The folder Sections stands in for a current folder that holds two sections.
		$this->sectionsId = $admin->get('Sections')->getId();
		$this->savedWorkspace = $this->workspaces->get($this->sectionsId);
		$this->settings->saveInstance(['members'], [], [], [], $this->saved[4]);
		$this->settings->saveCurrentFolders([$this->sectionsId]);
		$section = fn (int $fileId, string $name) => ['fileId' => $fileId, 'name' => $name, 'parts' => [], 'files' => [], 'groups' => [], 'flat' => true];
		$this->workspaces->save($this->sectionsId, ['sections' => [
			$section($this->percussionId, 'Percussion'),
			$section($this->conductorId, 'Conductor'),
		]] + WorkspaceValidator::defaults());
	}

	protected function tearDown(): void {
		$this->workspaces->save($this->sectionsId, $this->savedWorkspace);
		$this->settings->saveInstance(...$this->saved);
		$this->settings->saveCurrentFolders($this->folders);
		parent::tearDown();
	}

	public function testMember2SeesPercussionUnderRenamedPath(): void {
		$this->assertSame([['id' => $this->percussionId, 'name' => 'Percussion']], $this->catalog->sections('member2'));

		$pieces = $this->catalog->pieces('member2', $this->percussionId);

		$this->assertSame(['March', 'Polka'], array_column($pieces, 'name'));
		foreach ($pieces as $piece) {
			foreach ($piece['files'] as $file) {
				$this->assertStringStartsWith('/My drums/', $file['path']);
			}
		}
	}

	public function testRenamedSectionFolderStillResolves(): void {
		$admin = $this->rootFolder->getUserFolder('admin');
		$folder = $admin->get('Sections/Conductor');
		$folder->move($admin->getPath() . '/Sections/Conductor renamed');
		try {
			$this->assertSame([['id' => $this->conductorId, 'name' => 'Conductor']], $this->catalog->sections('conductor'));
			$this->assertSame(['March', 'Overture'], array_column($this->catalog->pieces('conductor', $this->conductorId), 'name'));
		} finally {
			$admin->get('Sections/Conductor renamed')->move($admin->getPath() . '/Sections/Conductor');
		}
	}

	public function testPartsBelowTheCurrentFolder(): void {
		$trumpetId = $this->rootFolder->getUserFolder('admin')->get('Sections/Trumpet 1')->getId();

		$this->assertSame(['Full band', 'Trumpet 1'], $this->catalog->partsBelow('admin', $trumpetId));
	}

	public function testPieceFilesListsTheBuiltFilesOfAPiece(): void {
		$current = $this->rootFolder->getUserFolder('admin')->get('Current');
		$piece = $current->newFolder('Catalog test');
		try {
			$piece->newFolder('Data')->newFile('Catalog test.musicxml', '<score-partwise/>');
			$piece->newFolder('Audio')->newFile('Catalog test - Trumpet 1.mp3', 'mp3');
			$sheets = $piece->newFolder('Sheets');
			$sheets->newFile('Catalog test - Trumpet 1.pdf', 'pdf');
			$sheets->newFile('Catalog test.pdf', 'pdf');
			// Old versions and the files a piece came with lie in other folders.
			$sheets->newFolder('Old')->newFile('Catalog test - Trumpet 1.pdf', 'pdf');
			$piece->get('Data')->newFile('Catalog test - Full Score.pdf', 'pdf');

			$files = $this->catalog->pieceFiles('manager', $current->getId(), $piece->getId());

			$this->assertSame(['Catalog test.pdf', 'Catalog test - Trumpet 1.pdf', 'Catalog test - Trumpet 1.mp3'], array_column($files, 'name'));
			$this->assertSame(['pdf', 'pdf', 'audio'], array_column($files, 'kind'));
			$this->assertSame('/Current/Catalog test/Sheets/Catalog test - Trumpet 1.pdf', $files[1]['path']);
			// A folder below a piece is no piece of the current folder.
			$this->assertNull($this->catalog->pieceFiles('manager', $current->getId(), $sheets->getId()));
		} finally {
			$piece->delete();
		}
	}

	public function testTheScoreAndTheBandComeFirst(): void {
		$current = $this->rootFolder->getUserFolder('admin')->get('Current');
		$saved = $this->workspaces->get($current->getId());
		$piece = $current->newFolder('Catalog test');
		try {
			$this->workspaces->save($current->getId(), ['names' => ['scoreName' => 'Score', 'bandName' => 'Full band'] + $saved['names']] + $saved);
			foreach (['Brass.pdf', 'Score.pdf', 'Euphonium.mp3', 'Full band.mp3', 'Show.mp4'] as $name) {
				$piece->newFile('Catalog test - ' . $name, 'content');
			}

			$files = $this->catalog->pieceFiles('manager', $current->getId(), $piece->getId());

			$this->assertSame(['Score', 'Brass', 'Full band', 'Euphonium', 'Show'], array_column($files, 'label'));
		} finally {
			$piece->delete();
			$this->workspaces->save($current->getId(), $saved);
		}
	}

	public function testASectionShowsItsScoreBeforeTheScoresOfTheGroups(): void {
		$workspace = $this->workspaces->get($this->sectionsId);
		$this->workspaces->save($this->sectionsId, ['names' => ['scoreName' => 'Score'] + $workspace['names']] + $workspace);
		$file = $this->rootFolder->getUserFolder('admin')->get('Sections/Conductor/Sheets')->newFile('March - Brass.pdf', 'pdf');
		try {
			$march = $this->catalog->pieces('admin', $this->conductorId)[0];

			$this->assertSame(['Score', 'Brass'], array_slice(array_column($march['files'], 'label'), 0, 2));
		} finally {
			$file->delete();
		}
	}

	public function testPieceFilesIsNullForAFolderOutsideTheCurrentFolder(): void {
		$current = $this->rootFolder->getUserFolder('admin')->get('Current');

		$this->assertNull($this->catalog->pieceFiles('admin', $current->getId(), $this->percussionId));
	}

	public function testTheFolderAsTheUserSeesIt(): void {
		$this->assertSame(['name' => 'My drums', 'path' => '/My drums'], $this->catalog->folderOf('member2', $this->percussionId));
		$this->assertNull($this->catalog->folderOf('member1', $this->percussionId));
	}
}
