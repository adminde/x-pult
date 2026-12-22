<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Service;

use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;

/**
 * The SoundFonts the practice files play, kept in the app data of X-Pult. The image of the
 * container ships none, since the SoundFonts the band uses are not free software; the
 * container fetches the ones the sound names before it makes the audio files.
 *
 * A SoundFont is named by its file name without extension, as MuseScore and X-Satz name it.
 *
 * @psalm-type SoundFont = array{name: string, file: string, size: int, modified: int}
 */
class SoundFonts {
	// MuseScore's own SoundFont, which every container has.
	public const BUILT_IN = 'MS Basic';
	private const FOLDER = 'soundfonts';
	private const EXTENSIONS = ['sf2', 'sf3'];

	public function __construct(
		private IAppData $appData,
		private Fields $fields,
	) {
	}

	/**
	 * @return list<SoundFont>
	 */
	public function list(): array {
		$out = [];
		foreach ($this->files() as $file) {
			$out[] = ['name' => pathinfo($file->getName(), PATHINFO_FILENAME), 'file' => $file->getName(),
				'size' => (int)$file->getSize(), 'modified' => $file->getMTime()];
		}
		usort($out, fn (array $a, array $b) => strcmp($a['name'], $b['name']));
		return $out;
	}

	/**
	 * @return list<string>
	 */
	public function names(): array {
		return array_column($this->list(), 'name');
	}

	/**
	 * Stores the SoundFont, in place of one of the same name. The content is checked before:
	 * an SF2 or SF3 file is a RIFF file of the form sfbk.
	 *
	 * @param resource $stream
	 */
	public function add(string $fileName, $stream): void {
		$extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
		$name = pathinfo($fileName, PATHINFO_FILENAME);
		if (!in_array($extension, self::EXTENSIONS, true)) {
			$this->fields->fail('The SoundFont must be an SF2 or SF3 file');
		}
		$name = $this->fields->fileWord($name, $this->fields->label('Name of the SoundFont'));
		if (str_starts_with($name, '.')) {
			$this->fields->fail('%s must not start with a dot', [$this->fields->label('Name of the SoundFont')]);
		}
		if (strcasecmp($name, self::BUILT_IN) === 0) {
			$this->fields->fail('%s comes with MuseScore already', [self::BUILT_IN]);
		}
		$head = (string)fread($stream, 12);
		if (strlen($head) < 12 || !str_starts_with($head, 'RIFF') || substr($head, 8, 4) !== 'sfbk') {
			$this->fields->fail('The SoundFont must be an SF2 or SF3 file');
		}
		rewind($stream);
		// The old file goes only once the new one is stored, so that a failed upload leaves
		// the sound with the SoundFont it plays.
		$old = $this->file($name);
		try {
			if ($old !== null && $old->getName() === "$name.$extension") {
				$old->putContent($stream);
				return;
			}
			$this->folder(true)->newFile("$name.$extension", $stream);
		} catch (NotPermittedException) {
			$this->fields->fail('The SoundFont could not be stored');
		}
		$old?->delete();
	}

	public function file(string $name): ?ISimpleFile {
		foreach ($this->files() as $file) {
			if (pathinfo($file->getName(), PATHINFO_FILENAME) === $name) {
				return $file;
			}
		}
		return null;
	}

	public function delete(string $name): void {
		$this->file($name)?->delete();
	}

	/**
	 * @return list<ISimpleFile>
	 */
	private function files(): array {
		$folder = $this->folder(false);
		return $folder === null ? [] : array_values($folder->getDirectoryListing());
	}

	/**
	 * @return ($create is true ? ISimpleFolder : ?ISimpleFolder)
	 */
	private function folder(bool $create): ?ISimpleFolder {
		try {
			return $this->appData->getFolder(self::FOLDER);
		} catch (NotFoundException) {
			return $create ? $this->appData->newFolder(self::FOLDER) : null;
		}
	}
}
