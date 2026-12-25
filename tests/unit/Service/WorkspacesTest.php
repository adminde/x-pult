<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Unit\Service;

use OCA\XPult\Service\Settings;
use OCA\XPult\Service\Workspaces;
use OCA\XPult\Service\WorkspaceValidator;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

class WorkspacesTest extends TestCase {
	/** @var array<string, array> */
	private array $stored = [];
	private Settings $settings;
	private Workspaces $workspaces;

	protected function setUp(): void {
		parent::setUp();
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueArray')->willReturnCallback(fn (string $app, string $key) => $this->stored[$key] ?? []);
		$appConfig->method('setValueArray')->willReturnCallback(function (string $app, string $key, array $value): bool {
			$this->stored[$key] = $value;
			return true;
		});
		$appConfig->method('deleteKey')->willReturnCallback(function (string $app, string $key): void {
			unset($this->stored[$key]);
		});
		$this->settings = new Settings($appConfig);
		$this->workspaces = new Workspaces($appConfig, $this->settings);
	}

	private function section(int $fileId, string $name): array {
		return ['fileId' => $fileId, 'name' => $name, 'parts' => [], 'files' => [], 'groups' => [], 'flat' => true];
	}

	public function testDefaultsWhenNothingIsStored(): void {
		$this->assertSame(WorkspaceValidator::defaults(), $this->workspaces->get(41));
	}

	public function testStoredTablesAreFilledUpWithNewKeys(): void {
		$this->stored['workspace_41'] = ['theme' => ['color' => '#0082c9']];

		$this->assertSame(['color' => '#0082c9', 'rules' => false], $this->workspaces->get(41)['theme']);
	}

	public function testDocumentRoundTrips(): void {
		$document = WorkspaceValidatorTest::exampleDocument();
		$this->workspaces->save(41, $document);

		$this->assertSame($document, $this->workspaces->get(41));
	}

	public function testSectionsOfAllCurrentFolders(): void {
		$this->settings->saveCurrentFolders([41, 42]);
		$this->workspaces->save(41, ['sections' => [$this->section(11, 'Trumpet 1')]] + WorkspaceValidator::defaults());
		$this->workspaces->save(42, ['sections' => [$this->section(21, 'Vocals'), $this->section(11, 'Trumpet 1')]] + WorkspaceValidator::defaults());
		// A folder that is no longer a current folder does not count.
		$this->workspaces->save(43, ['sections' => [$this->section(31, 'Old')]] + WorkspaceValidator::defaults());

		$this->assertSame([
			['fileId' => 11, 'name' => 'Trumpet 1'],
			['fileId' => 21, 'name' => 'Vocals'],
		], $this->workspaces->sections());
	}

	public function testTheWordsOfEveryFolderWithTheSectionCount(): void {
		$this->settings->saveCurrentFolders([41, 42, 43]);
		foreach ([41 => [11], 42 => [11, 21], 43 => [31]] as $folder => $sections) {
			$names = ['scoreName' => "Score $folder", 'bandName' => "Band $folder"] + WorkspaceValidator::defaults()['names'];
			$this->workspaces->save($folder, ['names' => $names, 'sections' => array_map(fn (int $id) => $this->section($id, 'Section'), $sections)]
				+ WorkspaceValidator::defaults());
		}

		$this->assertSame(['Score 41', 'Band 41', 'Score 42', 'Band 42'], $this->workspaces->wholeNames(11));
		$this->assertSame(['Score 42', 'Band 42'], $this->workspaces->wholeNames(21));
		$this->assertSame([], $this->workspaces->wholeNames(99));
	}

	public function testLegacySectionsCountUntilTheyMove(): void {
		$this->stored['sections'] = [['fileId' => 12, 'name' => 'Trumpet 1']];

		$this->assertSame([['fileId' => 12, 'name' => 'Trumpet 1']], $this->workspaces->sections());
	}

	public function testFirstCurrentFolderTakesTheLegacySections(): void {
		$this->stored['sections'] = [['fileId' => 12, 'name' => 'Trumpet 1']];
		$this->settings->saveCurrentFolders([41]);

		$this->workspaces->sync([], [41]);

		$this->assertSame([$this->section(12, 'Trumpet 1')], $this->workspaces->get(41)['sections']);
		$this->assertSame([], $this->settings->legacySections());
		$this->assertSame([['fileId' => 12, 'name' => 'Trumpet 1']], $this->workspaces->sections());
	}

	public function testRemovedFolderLosesItsDocument(): void {
		$this->workspaces->save(41, WorkspaceValidatorTest::exampleDocument());

		$this->workspaces->sync([41, 42], [42]);

		$this->assertSame(WorkspaceValidator::defaults(), $this->workspaces->get(41));
	}

	public function testEndingTheFolderOfTheLegacySectionsGivesThemBack(): void {
		// Nobody might be able to enter them again: the admin page has no sections any more.
		$this->stored['sections'] = [['fileId' => 12, 'name' => 'Trumpet 1']];
		$this->settings->saveCurrentFolders([41]);
		$this->workspaces->sync([], [41]);
		$document = $this->workspaces->get(41);
		$document['sections'][] = $this->section(13, 'Flutes');
		$this->workspaces->save(41, $document);
		$this->workspaces->sync([41], [41, 42]);

		$this->workspaces->sync([41, 42], [42]);

		$this->assertSame([['fileId' => 12, 'name' => 'Trumpet 1'], ['fileId' => 13, 'name' => 'Flutes']], $this->settings->legacySections());
		$this->assertSame([], $this->workspaces->get(42)['sections']);
	}

	public function testLegacySectionsMoveOnlyIntoAnAddedFolder(): void {
		$this->stored['sections'] = [['fileId' => 12, 'name' => 'Trumpet 1']];

		$this->workspaces->sync([41, 42], [42]);

		$this->assertSame([], $this->workspaces->get(42)['sections']);
		$this->assertSame([['fileId' => 12, 'name' => 'Trumpet 1']], $this->settings->legacySections());
	}

	public function testLegacyDuplicatesMoveOnce(): void {
		// The first version stored whatever the admin added, the same folder or name twice too.
		$this->stored['sections'] = [
			['fileId' => 12, 'name' => 'Trumpet 1'],
			['fileId' => 12, 'name' => 'Trumpets'],
			['fileId' => 13, 'name' => 'trumpet 1'],
		];

		$this->workspaces->sync([], [41]);

		$this->assertSame([$this->section(12, 'Trumpet 1'), $this->section(13, 'trumpet 1 (2)')], $this->workspaces->get(41)['sections']);
	}
}
