<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Unit\Service;

use OCA\XPult\Service\Fields;
use OCA\XPult\Service\InvalidSettings;
use OCA\XPult\Service\WorkspaceValidator;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class WorkspaceValidatorTest extends TestCase {
	private WorkspaceValidator $validator;

	protected function setUp(): void {
		parent::setUp();
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, array $parameters = []) => vsprintf($text, $parameters));
		$this->validator = new WorkspaceValidator(new Fields($l10n));
	}

	/**
	 * The distribution, groups, output and tags of x-satz.example.conf of X-Satz, with made-up
	 * folder ids in place of its paths.
	 */
	public static function exampleDocument(): array {
		$section = fn (int $fileId, string $name, array $parts, array $files = [], array $groups = [], bool $flat = true)
			=> ['fileId' => $fileId, 'name' => $name, 'parts' => $parts, 'files' => $files, 'groups' => $groups, 'flat' => $flat];
		return [
			'archiveFolder' => 90,
			'sections' => [
				$section(11, 'Trumpet 1', ['Trumpet 1*']),
				$section(12, 'Trumpet 2', ['Trumpet 2*']),
				$section(13, 'Trombones', ['Trombone*']),
				$section(14, 'Low brass', ['Euphonium', 'Tuba']),
				$section(15, 'Percussion', ['Hi-Hat', 'Toms', 'Timpani*'], ['part', 'practice', 'band', 'group-score', 'group-audio'], [], false),
				$section(16, 'Conductor', [], ['score', 'band', 'group-score', 'group-audio'], ['*']),
			],
			'groups' => [
				['name' => 'Brass', 'parts' => ['Trumpet*', 'Trombone*', 'Euphonium', 'Tuba']],
				['name' => 'Rhythm', 'parts' => ['Hi-Hat', 'Toms', 'Timpani*']],
			],
			'missing' => [['part' => 'Trumpet 2', 'section' => 'Trumpet 2', 'reader' => 'Trumpet 1']],
			'names' => ['musicxmlPath' => 'Data', 'pdfPath' => 'Sheets', 'audioPath' => 'Audio', 'videoPath' => 'Video', 'scoreName' => 'Score', 'bandName' => 'Full band'],
			'output' => ['mscz' => false, 'midi' => false],
			'theme' => ['color' => '', 'rules' => false],
			'tags' => ['album' => 'Marches', 'artist' => 'The Band', 'albumArtist' => 'The Band', 'genre' => 'Brass band'],
		];
	}

	public function testAcceptsTheExampleDocument(): void {
		$this->assertSame(self::exampleDocument(), $this->validator->validate(self::exampleDocument()));
	}

	public function testEmptyDocumentGetsTheDefaults(): void {
		$this->assertSame(WorkspaceValidator::defaults(), $this->validator->validate([]));
	}

	public function testTrimsAndDropsEmptyPatterns(): void {
		$document = self::exampleDocument();
		$document['sections'][0]['parts'] = [' Trumpet 1* ', '', '  '];

		$this->assertSame(['Trumpet 1*'], $this->validator->validate($document)['sections'][0]['parts']);
	}

	public function testRefusesGroupNamedLikeTheScore(): void {
		$document = self::exampleDocument();
		$document['groups'][0]['name'] = 'score';

		$this->expectException(InvalidSettings::class);
		$this->expectExceptionMessage('score');
		$this->validator->validate($document);
	}

	public function testRefusesGroupWithoutParts(): void {
		$document = self::exampleDocument();
		$document['groups'][0]['parts'] = [''];

		$this->expectException(InvalidSettings::class);
		$this->validator->validate($document);
	}

	public function testRefusesTwoGroupsOfOneName(): void {
		$document = self::exampleDocument();
		$document['groups'][1]['name'] = 'BRASS';

		$this->expectException(InvalidSettings::class);
		$this->validator->validate($document);
	}

	public function testRefusesMissingOfUnknownSection(): void {
		$document = self::exampleDocument();
		$document['missing'][0]['section'] = 'Trumpet 3';

		$this->expectException(InvalidSettings::class);
		$this->expectExceptionMessage('Trumpet 3');
		$this->validator->validate($document);
	}

	public function testRefusesUnknownFileKind(): void {
		$document = self::exampleDocument();
		$document['sections'][0]['files'] = ['part', 'poster'];

		$this->expectException(InvalidSettings::class);
		$this->expectExceptionMessage('poster');
		$this->validator->validate($document);
	}

	public function testRefusesUnsafeBandName(): void {
		$document = self::exampleDocument();
		$document['names']['bandName'] = 'Full/band';

		$this->expectException(InvalidSettings::class);
		$this->validator->validate($document);
	}

	public function testTheFolderForMusicXmlIsOneFolderOfThePiece(): void {
		$document = self::exampleDocument();
		$document['names']['musicxmlPath'] = 'Data/2026';

		$this->expectException(InvalidSettings::class);
		$this->expectExceptionMessage('Folder for MusicXML');
		$this->validator->validate($document);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function dotFolders(): array {
		return ['this folder' => ['.'], 'the folder above' => ['..'], 'a hidden folder' => ['.data']];
	}

	#[DataProvider('dotFolders')]
	public function testTheFolderForMusicXmlIsNoDotFolder(string $folder): void {
		$document = self::exampleDocument();
		$document['names']['musicxmlPath'] = $folder;

		$this->expectException(InvalidSettings::class);
		$this->expectExceptionMessage('Folder for MusicXML must not start with a dot');
		$this->validator->validate($document);
	}

	public function testRefusesSectionWithoutFolder(): void {
		$document = self::exampleDocument();
		$document['sections'][0]['fileId'] = null;

		$this->expectException(InvalidSettings::class);
		$this->validator->validate($document);
	}

	public function testRefusesOneFolderForTwoSections(): void {
		$document = self::exampleDocument();
		$document['sections'][1]['fileId'] = 11;

		$this->expectException(InvalidSettings::class);
		$this->validator->validate($document);
	}

	public function testRefusesColourThatIsNoHexCode(): void {
		$document = self::exampleDocument();
		$document['theme']['color'] = 'blue';

		$this->expectException(InvalidSettings::class);
		$this->validator->validate($document);
	}

	public function testRulesOfTheSheetsAreOffUnlessTurnedOn(): void {
		$document = self::exampleDocument();
		unset($document['theme']['rules']);
		$this->assertFalse($this->validator->validate($document)['theme']['rules']);

		$document['theme']['rules'] = true;
		$this->assertTrue($this->validator->validate($document)['theme']['rules']);

		$document['theme']['rules'] = 'no';
		$this->expectException(InvalidSettings::class);
		$this->validator->validate($document);
	}

	public function testRefusesFolderNamesThatLeaveTheSection(): void {
		foreach (['../Elsewhere', '/Sheets', 'Sheets/../..', 'Sheets\\Old'] as $path) {
			try {
				$this->validator->validate(['names' => ['pdfPath' => $path]]);
				$this->fail($path . ' was accepted');
			} catch (InvalidSettings $e) {
				$this->assertSame('Folder for PDFs must be a folder name inside the section, such as Sheets or Sheets/2026', $e->getMessage());
			}
		}
		$this->assertSame('Sheets/2026', $this->validator->validate(['names' => ['pdfPath' => 'Sheets/2026']])['names']['pdfPath']);
	}

	public function testRefusesTheArchiveInASectionFolder(): void {
		$document = self::exampleDocument();
		$document['archiveFolder'] = 11;

		$this->expectExceptionMessage('The archive folder must not be the folder of a section');
		$this->validator->validate($document);
	}
}
