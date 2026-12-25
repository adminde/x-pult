<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Service;

use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotPermittedException;
use OCP\IUser;

/**
 * The MusicXML of the pieces, uploaded by a manager into a current folder.
 *
 * Pult writes as the manager, so Nextcloud checks that they may write there, and keeps the
 * names X-Satz expects: the folder and the MusicXML are named after the piece, the MusicXML
 * lies in the folder for MusicXML of the current folder.
 */
class Scores {
	public const EXTENSIONS = ['musicxml', 'xml', 'mxl'];
	private const MAX_BYTES = 50 * 1024 * 1024;
	// Dorico writes a long DOCTYPE before the root element.
	private const HEAD_BYTES = 65536;

	public function __construct(
		private IRootFolder $rootFolder,
		private Workspaces $workspaces,
		private Fields $fields,
	) {
	}

	/**
	 * A new piece: its folder in the current folder and its MusicXML in it.
	 *
	 * @throws InvalidSettings
	 */
	public function create(IUser $user, int $workspace, string $name, string $fileName, string $data): void {
		$name = $this->fields->fileWord(trim($name), $this->fields->label('Name of the piece'));
		if (str_starts_with($name, '.')) {
			$this->fields->fail('%s must not start with a dot', [$this->fields->label('Name of the piece')]);
		}
		$extension = $this->check($fileName, $data);
		$folder = $this->workspaceFolder($user, $workspace);
		if ($folder->nodeExists($name)) {
			$this->fields->fail('%s exists already in the current folder, upload a new version of it instead', [$name]);
		}
		try {
			$piece = $folder->newFolder($name);
		} catch (NotPermittedException) {
			$this->fields->fail('You may not write to the current folder');
		}
		try {
			$this->targetFolder($piece, $workspace)->newFile("$name.$extension", $data);
		} catch (NotPermittedException) {
			// An empty folder left behind would refuse the next try as a piece that exists.
			$piece->delete();
			$this->fields->fail('You may not write to the current folder');
		}
	}

	/**
	 * A new version of the MusicXML of a piece. The old one stays in the versions of Nextcloud
	 * when the extension is the same, else in the trash bin.
	 *
	 * @throws InvalidSettings
	 */
	public function replace(IUser $user, int $workspace, int $pieceId, string $fileName, string $data): void {
		$extension = $this->check($fileName, $data);
		$piece = $this->workspaceFolder($user, $workspace)->getFirstNodeById($pieceId);
		if (!$piece instanceof Folder || $piece->getParent()->getId() !== $workspace) {
			$this->fields->fail('The piece is no folder of the current folder any more');
		}
		$name = $piece->getName();
		try {
			$old = $this->find($piece, $workspace);
			if ($old !== null && strtolower(pathinfo($old->getName(), PATHINFO_EXTENSION)) === $extension) {
				$old->putContent($data);
				return;
			}
			$target = $old !== null ? $old->getParent() : $this->targetFolder($piece, $workspace);
			$target->newFile("$name.$extension", $data);
			$old?->delete();
		} catch (NotPermittedException) {
			$this->fields->fail('You may not write to the current folder');
		}
	}

	/**
	 * @return string the extension of the file
	 * @throws InvalidSettings
	 */
	private function check(string $fileName, string $data): string {
		$extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
		if (!in_array($extension, self::EXTENSIONS, true)) {
			$this->fields->fail('The file must be a MusicXML file ending in .musicxml, .xml or .mxl');
		}
		if (strlen($data) > self::MAX_BYTES) {
			$this->fields->fail('The file must not be larger than %s MB', [(string)(self::MAX_BYTES / 1024 / 1024)]);
		}
		$head = substr($data, 0, self::HEAD_BYTES);
		$valid = $extension === 'mxl'
			? str_starts_with($data, "PK\x03\x04")
			: str_contains($head, '<score-partwise') || str_contains($head, '<score-timewise');
		if (!$valid) {
			$this->fields->fail('The file must be a MusicXML file ending in .musicxml, .xml or .mxl');
		}
		return $extension;
	}

	private function workspaceFolder(IUser $user, int $workspace): Folder {
		$folder = $this->rootFolder->getUserFolder($user->getUID())->getFirstNodeById($workspace);
		if (!$folder instanceof Folder) {
			$this->fields->fail('The current folder is not in your files any more');
		}
		return $folder;
	}

	/**
	 * The folder for MusicXML inside the piece, null when there is none.
	 */
	private function folderFor(Folder $piece, int $workspace): ?Folder {
		$path = $this->workspaces->get($workspace)['names']['musicxmlPath'];
		if ($path === '') {
			return $piece;
		}
		$folder = $piece->nodeExists($path) ? $piece->get($path) : null;
		return $folder instanceof Folder ? $folder : null;
	}

	/**
	 * The folder for MusicXML inside the piece, made when it is missing.
	 */
	private function targetFolder(Folder $piece, int $workspace): Folder {
		$folder = $this->folderFor($piece, $workspace);
		if ($folder !== null) {
			return $folder;
		}
		$path = $this->workspaces->get($workspace)['names']['musicxmlPath'];
		if ($piece->nodeExists($path)) {
			$this->fields->fail('%s in the piece is a file, not a folder', [$path]);
		}
		return $piece->newFolder($path);
	}

	/**
	 * The MusicXML named after the piece, in the folder for MusicXML first, as the container
	 * looks for it.
	 */
	private function find(Folder $piece, int $workspace): ?File {
		foreach (array_filter([$this->folderFor($piece, $workspace), $piece]) as $folder) {
			foreach (self::EXTENSIONS as $extension) {
				$name = $piece->getName() . ".$extension";
				if ($folder->nodeExists($name)) {
					$file = $folder->get($name);
					if ($file instanceof File) {
						return $file;
					}
				}
			}
		}
		return null;
	}
}
