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

/**
 * The sections a user can see and the pieces in them.
 *
 * Everything is read through the user's own file tree: a section appears only when its
 * folder is shared with the user, and every path is the user's own, so a share the user
 * renamed or moved still opens.
 */
class Catalog {
	private const KIND_ORDER = ['pdf' => 0, 'audio' => 1, 'video' => 2, 'midi' => 3];

	public function __construct(
		private IRootFolder $rootFolder,
		private Workspaces $workspaces,
	) {
	}

	/**
	 * @return list<array{id: int, name: string}> in the order of the current folders and their sections
	 */
	public function sections(string $userId): array {
		$userFolder = $this->rootFolder->getUserFolder($userId);
		$sections = [];
		foreach ($this->workspaces->sections() as $section) {
			if ($userFolder->getFirstNodeById($section['fileId']) instanceof Folder) {
				$sections[] = ['id' => $section['fileId'], 'name' => $section['name']];
			}
		}
		return $sections;
	}

	/**
	 * Returns null when the section is not one of the settings or the user cannot see its
	 * folder. Paths are relative to the user's folder and start with "/".
	 *
	 * @return list<array{name: string, files: list<array{fileId: int, name: string, label: string, kind: string, path: string}>}>|null
	 */
	public function pieces(string $userId, int $sectionId): ?array {
		if (!in_array($sectionId, array_column($this->workspaces->sections(), 'fileId'), true)) {
			return null;
		}
		$userFolder = $this->rootFolder->getUserFolder($userId);
		$section = $userFolder->getFirstNodeById($sectionId);
		if (!$section instanceof Folder) {
			return null;
		}

		/** @var list<array{file: File, kind: string, folders: list<string>}> $found */
		$found = [];
		$this->walk($section, [], $found);

		// The names of the pieces come from the file names. A piece written in different
		// cases is one piece, shown with the first spelling in byte order.
		$names = [];
		foreach ($found as $entry) {
			$name = PieceNames::pieceOf($entry['file']->getName());
			$key = mb_strtolower($name);
			if (!isset($names[$key]) || strcmp($name, $names[$key]) < 0) {
				$names[$key] = $name;
			}
		}

		$pieces = [];
		foreach ($found as $entry) {
			// The files lie below the user's folder, so the path is never null in practice.
			$path = $userFolder->getRelativePath($entry['file']->getPath());
			if ($path === null) {
				continue;
			}
			$fileName = $entry['file']->getName();
			$key = mb_strtolower(PieceNames::pieceOf($fileName));
			$label = PieceNames::labelOf($fileName);
			// A file inside a folder named after a piece belongs to that piece, so a folder
			// "March" with "Toms.mp4" counts as March, Toms. The nearest such folder wins.
			foreach (array_reverse($entry['folders']) as $folder) {
				$folderKey = mb_strtolower($folder);
				if ($folderKey !== $key && isset($names[$folderKey])) {
					$key = $folderKey;
					$label = pathinfo($fileName, PATHINFO_FILENAME);
					break;
				}
			}
			$pieces[$key][] = [
				'fileId' => $entry['file']->getId(),
				'name' => $fileName,
				'label' => $label,
				'kind' => $entry['kind'],
				'path' => $path,
			];
		}

		$result = [];
		$words = $this->workspaces->wholeNames($sectionId);
		foreach ($pieces as $key => $files) {
			$result[] = ['name' => $names[$key], 'files' => self::sortFiles($files, $words)];
		}
		usort($result, fn (array $a, array $b) => [self::sortKey($a['name']), $a['name']] <=> [self::sortKey($b['name']), $b['name']]);
		return $result;
	}

	/**
	 * The files of a piece of a current folder, as ``pieces()`` lists the files of a piece in
	 * a section, so that a manager looks at a build the way the members will. They lie in the
	 * folder of the piece itself and in the folders for PDFs, audio and videos the settings
	 * name. The distribution reads no other folder, so old versions kept beside them are left
	 * out here too. Null when the piece is no folder directly inside the current folder in the
	 * user's files.
	 *
	 * @return list<array{fileId: int, name: string, label: string, kind: string, path: string}>|null
	 */
	public function pieceFiles(string $userId, int $workspace, int $piece): ?array {
		$userFolder = $this->rootFolder->getUserFolder($userId);
		$folder = $userFolder->getFirstNodeById($piece);
		if (!$folder instanceof Folder || $folder->getParent()->getId() !== $workspace) {
			return null;
		}
		$names = $this->workspaces->get($workspace)['names'];
		$files = [];
		foreach (array_unique(['', $names['pdfPath'], $names['audioPath'], $names['videoPath']]) as $inner) {
			$place = $inner === '' ? $folder : ($folder->nodeExists($inner) ? $folder->get($inner) : null);
			if (!$place instanceof Folder) {
				continue;
			}
			foreach ($place->getDirectoryListing() as $node) {
				$fileName = $node->getName();
				$kind = PieceNames::kindOf($fileName);
				$path = $userFolder->getRelativePath($node->getPath());
				if (!$node instanceof File || $kind === null || $path === null) {
					continue;
				}
				$files[] = [
					'fileId' => $node->getId(),
					'name' => $fileName,
					'label' => PieceNames::labelOf($fileName),
					'kind' => $kind,
					'path' => $path,
				];
			}
		}
		return self::sortFiles($files, [$names['scoreName'], $names['bandName']]);
	}

	/**
	 * The folder as the user sees it, or null when it is not in the user's files.
	 *
	 * @return ?array{name: string, path: string}
	 */
	public function folderOf(string $userId, int $fileId): ?array {
		$userFolder = $this->rootFolder->getUserFolder($userId);
		$folder = $userFolder->getFirstNodeById($fileId);
		if (!$folder instanceof Folder) {
			return null;
		}
		$path = $userFolder->getRelativePath($folder->getPath());
		return $path === null ? null : ['name' => $folder->getName(), 'path' => $path];
	}

	/**
	 * The names of the parts in the file names below the folder, as suggestions for the parts
	 * of a section. A variant such as "Trumpet 1 (slow)" counts as its part.
	 *
	 * @return list<string>
	 */
	public function partsBelow(string $userId, int $fileId): array {
		$folder = $this->rootFolder->getUserFolder($userId)->getFirstNodeById($fileId);
		if (!$folder instanceof Folder) {
			return [];
		}
		/** @var list<array{file: File, kind: string, folders: list<string>}> $found */
		$found = [];
		$this->walk($folder, [], $found);
		$parts = [];
		foreach ($found as $entry) {
			$part = trim((string)preg_replace('/\s*\([^)]*\)$/', '', PieceNames::labelOf($entry['file']->getName())));
			if ($part !== '') {
				$parts[mb_strtolower($part)] ??= $part;
			}
		}
		$parts = array_values($parts);
		usort($parts, fn (string $a, string $b) => [self::sortKey($a), $a] <=> [self::sortKey($b), $b]);
		return $parts;
	}

	/**
	 * @param list<string> $folders names of the folders between the section and $folder, $folder included
	 * @param list<array{file: File, kind: string, folders: list<string>}> $found
	 */
	private function walk(Folder $folder, array $folders, array &$found): void {
		foreach ($folder->getDirectoryListing() as $node) {
			if (str_starts_with($node->getName(), '.')) {
				continue;
			}
			if ($node instanceof Folder) {
				$this->walk($node, [...$folders, $node->getName()], $found);
			} elseif ($node instanceof File) {
				$kind = PieceNames::kindOf($node->getName());
				if ($kind !== null) {
					$found[] = ['file' => $node, 'kind' => $kind, 'folders' => $folders];
				}
			}
		}
	}

	/**
	 * Sheets first, then recordings, videos and MIDIs, each by label. The full score and the
	 * band lead their kind, because the first sheet stands for the piece and the first
	 * recording plays to a sheet without one of its own. They carry one of the words, also
	 * before a variant in parentheses and after the rest of a piece name with a separator in
	 * it, or no label at all.
	 *
	 * @param list<array{fileId: int, name: string, label: string, kind: string, path: string}> $files
	 * @param list<string> $words for the full score and the band
	 * @return list<array{fileId: int, name: string, label: string, kind: string, path: string}>
	 */
	private static function sortFiles(array $files, array $words): array {
		$words = array_map(self::sortKey(...), array_filter($words, fn (string $word) => $word !== ''));
		$rank = function (string $label) use ($words): int {
			$plain = trim(preg_replace('/\s*\([^)]*\)$/u', '', $label) ?? $label);
			foreach ($words as $word) {
				if ($plain === $word || str_ends_with($plain, ' - ' . $word)) {
					return 0;
				}
			}
			return $plain === '' ? 1 : 2;
		};
		$order = function (array $file) use ($rank): array {
			$label = self::sortKey($file['label']);
			return [self::KIND_ORDER[$file['kind']], $rank($label), $label, $file['name']];
		};
		usort($files, fn (array $a, array $b) => $order($a) <=> $order($b));
		return $files;
	}

	/**
	 * Sorts the way a member reads a list: without case, and with umlauts and accents next
	 * to their base letter, so "Ännchen" comes before "March". The intl extension would do
	 * this too, but it is not available everywhere the tests run.
	 */
	private static function sortKey(string $text): string {
		return strtr(mb_strtolower($text), [
			'ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ß' => 'ss',
			'à' => 'a', 'á' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
			'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ô' => 'o', 'ú' => 'u', 'û' => 'u',
			'ç' => 'c', 'ñ' => 'n',
		]);
	}
}
