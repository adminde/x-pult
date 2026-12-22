<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Unit\Service;

use OCA\XPult\Service\Fields;
use OCA\XPult\Service\InvalidSettings;
use OCA\XPult\Service\SoundFonts;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SoundFontsTest extends TestCase {
	private const SF2 = "RIFF\x10\x00\x00\x00sfbkLIST";
	/** @var ?array<string, string> file name => content, null while the folder does not exist */
	private ?array $folder = null;
	private SoundFonts $soundFonts;

	protected function setUp(): void {
		parent::setUp();
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, array $parameters = []) => vsprintf($text, $parameters));
		$appData = $this->createMock(IAppData::class);
		$appData->method('getFolder')->willReturnCallback(function (string $name): ISimpleFolder {
			if ($this->folder === null) {
				throw new NotFoundException($name);
			}
			return $this->folder();
		});
		$appData->method('newFolder')->willReturnCallback(function (string $name): ISimpleFolder {
			$this->assertSame('soundfonts', $name);
			$this->folder ??= [];
			return $this->folder();
		});
		$this->soundFonts = new SoundFonts($appData, new Fields($l10n));
	}

	private function folder(): ISimpleFolder {
		$folder = $this->createMock(ISimpleFolder::class);
		$folder->method('getDirectoryListing')->willReturnCallback(fn () => array_map(
			fn (string $name) => $this->file($name), array_keys($this->folder ?? [])));
		$folder->method('newFile')->willReturnCallback(function (string $name, $content): ISimpleFile {
			$this->folder[$name] = is_resource($content) ? stream_get_contents($content) : (string)$content;
			return $this->file($name);
		});
		return $folder;
	}

	private function file(string $name): ISimpleFile {
		$file = $this->createMock(ISimpleFile::class);
		$file->method('getName')->willReturn($name);
		$file->method('getSize')->willReturnCallback(fn () => strlen($this->folder[$name]));
		$file->method('getMTime')->willReturn(1766400000);
		$file->method('delete')->willReturnCallback(function () use ($name): void {
			unset($this->folder[$name]);
		});
		return $file;
	}

	/**
	 * @return resource
	 */
	private static function stream(string $data) {
		$stream = fopen('php://memory', 'r+');
		fwrite($stream, $data);
		rewind($stream);
		return $stream;
	}

	public function testStoresAndListsSoundFonts(): void {
		$this->assertSame([], $this->soundFonts->list());

		$this->soundFonts->add('Brass Band.SF2', self::stream(self::SF2));
		$this->soundFonts->add('Drums.sf3', self::stream(self::SF2 . 'more'));

		$this->assertSame([
			['name' => 'Brass Band', 'file' => 'Brass Band.sf2', 'size' => strlen(self::SF2), 'modified' => 1766400000],
			['name' => 'Drums', 'file' => 'Drums.sf3', 'size' => strlen(self::SF2) + 4, 'modified' => 1766400000],
		], $this->soundFonts->list());
		$this->assertSame(['Brass Band', 'Drums'], $this->soundFonts->names());
		$this->assertSame(self::SF2, $this->folder['Brass Band.sf2']);
	}

	public function testANewFileReplacesTheSoundFontOfTheSameName(): void {
		$this->soundFonts->add('Brass.sf2', self::stream(self::SF2));
		$this->soundFonts->add('Brass.sf3', self::stream(self::SF2));

		$this->assertSame(['Brass.sf3'], array_keys($this->folder));
	}

	public function testFindsAndDeletesASoundFontByName(): void {
		$this->soundFonts->add('Brass.sf2', self::stream(self::SF2));

		$this->assertSame('Brass.sf2', $this->soundFonts->file('Brass')?->getName());
		$this->assertNull($this->soundFonts->file('Other'));
		$this->soundFonts->delete('Brass');
		$this->assertSame([], $this->folder);
		$this->soundFonts->delete('Brass');
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function refused(): array {
		return [
			'other extension' => ['Brass.zip', self::SF2],
			'no RIFF' => ['Brass.sf2', 'PK' . substr(self::SF2, 2)],
			'RIFF of a wave file' => ['Brass.sf2', "RIFF\x10\x00\x00\x00WAVEfmt "],
			'too short' => ['Brass.sf2', 'RIFF'],
			'leading dot' => ['.sf2', self::SF2],
			'name of the built-in SoundFont' => ['MS Basic.sf3', self::SF2],
			'unsafe name' => ['Brass:1.sf2', self::SF2],
		];
	}

	#[DataProvider('refused')]
	public function testRefusesFilesThatAreNoSoundFont(string $name, string $data): void {
		try {
			$this->soundFonts->add($name, self::stream($data));
			$this->fail("$name was stored");
		} catch (InvalidSettings) {
			$this->assertSame([], $this->folder ?? []);
		}
	}
}
