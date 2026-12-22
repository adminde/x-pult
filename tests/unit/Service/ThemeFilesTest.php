<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Unit\Service;

use OCA\XPult\Service\Fields;
use OCA\XPult\Service\InvalidSettings;
use OCA\XPult\Service\ThemeFiles;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

class ThemeFilesTest extends TestCase {
	/** @var array<string, array<string, string>> folder name => file name => content */
	private array $folders = [];
	private ThemeFiles $files;

	protected function setUp(): void {
		parent::setUp();
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, array $parameters = []) => vsprintf($text, $parameters));
		$appData = $this->createMock(IAppData::class);
		$appData->method('getFolder')->willReturnCallback(function (string $name): ISimpleFolder {
			if (!isset($this->folders[$name])) {
				throw new NotFoundException($name);
			}
			return $this->folder($name);
		});
		$appData->method('newFolder')->willReturnCallback(function (string $name): ISimpleFolder {
			$this->folders[$name] ??= [];
			return $this->folder($name);
		});
		$this->files = new ThemeFiles($appData, new Fields($l10n));
	}

	/**
	 * A folder of app data that keeps its files in $this->folders.
	 */
	private function folder(string $name): ISimpleFolder {
		$folder = $this->createMock(ISimpleFolder::class);
		$folder->method('getDirectoryListing')->willReturnCallback(fn () => array_map(
			fn (string $file) => $this->file($name, $file), array_keys($this->folders[$name])));
		$folder->method('newFile')->willReturnCallback(function (string $file, $content) use ($name): ISimpleFile {
			$this->folders[$name][$file] = (string)$content;
			return $this->file($name, $file);
		});
		$folder->method('delete')->willReturnCallback(function () use ($name): void {
			unset($this->folders[$name]);
		});
		return $folder;
	}

	private function file(string $folder, string $name): ISimpleFile {
		$file = $this->createMock(ISimpleFile::class);
		$file->method('getName')->willReturn($name);
		$file->method('getContent')->willReturnCallback(fn () => $this->folders[$folder][$name]);
		$file->method('delete')->willReturnCallback(function () use ($folder, $name): void {
			unset($this->folders[$folder][$name]);
		});
		return $file;
	}

	public function testStoresAndReadsTheLogo(): void {
		$this->files->put(41, 'logo', 'Band logo.PNG', 'png-bytes');

		$this->assertTrue($this->files->has(41, 'logo'));
		$this->assertFalse($this->files->has(41, 'cover'));
		$this->assertSame(['name' => 'logo.png', 'mime' => 'image/png', 'data' => 'png-bytes'], $this->files->get(41, 'logo'));
	}

	public function testReplacesTheOldLogo(): void {
		$this->files->put(41, 'logo', 'logo.png', 'old');
		$this->files->put(41, 'logo', 'logo.svg', '<svg/>');

		$this->assertSame(['logo.svg'], array_keys($this->folders['workspace-41']));
	}

	public function testRefusesFileThatIsNoPicture(): void {
		$this->expectException(InvalidSettings::class);
		$this->files->put(41, 'cover', 'cover.exe', 'MZ');
	}

	public function testRefusesTooLargeFile(): void {
		$this->files->put(41, 'logo', 'logo.png', 'old');
		try {
			$this->files->put(41, 'logo', 'logo.png', str_repeat('x', ThemeFiles::MAX_BYTES + 1));
			$this->fail('A file above the limit was stored');
		} catch (InvalidSettings) {
			$this->assertSame('old', $this->folders['workspace-41']['logo.png']);
		}
	}

	public function testDeleteWithoutFileIsFine(): void {
		$this->files->delete(41, 'cover');
		$this->files->deleteAll(41);

		$this->assertNull($this->files->get(41, 'cover'));
	}

	public function testDeleteAllRemovesTheFolder(): void {
		$this->files->put(41, 'logo', 'logo.png', 'png');
		$this->files->deleteAll(41);

		$this->assertArrayNotHasKey('workspace-41', $this->folders);
	}
}
