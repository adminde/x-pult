<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Service;

use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;

/**
 * The logo and the cover of each current folder, kept in the app data of X-Pult and not in
 * the files of the band, so that nobody moves or deletes them by accident. One folder of app
 * data per current folder holds at most one file of each kind.
 */
class ThemeFiles {
	public const KINDS = ['logo', 'cover'];
	// The pictures X-Satz reads: xsatz.theme draws PNG, JPEG and SVG logos, and xsatz.tags
	// turns an SVG cover into a PNG.
	private const TYPES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'svg' => 'image/svg+xml'];
	public const MAX_BYTES = 5 * 1024 * 1024;

	public function __construct(
		private IAppData $appData,
		private Fields $fields,
	) {
	}

	public function put(int $workspace, string $kind, string $fileName, string $data): void {
		$this->checkKind($kind);
		$extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
		if (!isset(self::TYPES[$extension])) {
			$this->fields->fail('The picture must be a PNG, JPEG or SVG file');
		}
		if (strlen($data) > self::MAX_BYTES) {
			$this->fields->fail('The picture must not be larger than %s MB', [(string)(self::MAX_BYTES / 1024 / 1024)]);
		}
		if (!self::looksLike($extension, $data)) {
			$this->fields->fail('The picture must be a PNG, JPEG or SVG file');
		}
		$folder = $this->folder($workspace, true);
		$this->find($folder, $kind)?->delete();
		$folder->newFile("$kind.$extension", $data);
	}

	/**
	 * Whether the content is of the kind its name says, so that X-Satz does not fail on it
	 * later. An SVG must not declare a document type: X-Satz draws it in the container, where
	 * an entity could read a file of the container into the logo.
	 */
	private static function looksLike(string $extension, string $data): bool {
		return match ($extension) {
			'png' => str_starts_with($data, "\x89PNG\r\n\x1a\n"),
			'jpg', 'jpeg' => str_starts_with($data, "\xFF\xD8\xFF"),
			default => preg_match('/<svg[\s>\/]/i', $data) === 1 && stripos($data, '<!DOCTYPE') === false && stripos($data, '<!ENTITY') === false,
		};
	}

	/**
	 * @return ?array{name: string, mime: string, data: string}
	 */
	public function get(int $workspace, string $kind): ?array {
		$this->checkKind($kind);
		$folder = $this->folder($workspace, false);
		$file = $folder === null ? null : $this->find($folder, $kind);
		if ($file === null) {
			return null;
		}
		$extension = strtolower(pathinfo($file->getName(), PATHINFO_EXTENSION));
		return ['name' => $file->getName(), 'mime' => self::TYPES[$extension] ?? 'application/octet-stream', 'data' => $file->getContent()];
	}

	public function has(int $workspace, string $kind): bool {
		$this->checkKind($kind);
		$folder = $this->folder($workspace, false);
		return $folder !== null && $this->find($folder, $kind) !== null;
	}

	public function delete(int $workspace, string $kind): void {
		$this->checkKind($kind);
		$folder = $this->folder($workspace, false);
		if ($folder !== null) {
			$this->find($folder, $kind)?->delete();
		}
	}

	public function deleteAll(int $workspace): void {
		$this->folder($workspace, false)?->delete();
	}

	private function checkKind(string $kind): void {
		if (!in_array($kind, self::KINDS, true)) {
			throw new \InvalidArgumentException("unknown kind of picture: $kind");
		}
	}

	/**
	 * @return ($create is true ? ISimpleFolder : ?ISimpleFolder)
	 */
	private function folder(int $workspace, bool $create): ?ISimpleFolder {
		$name = "workspace-$workspace";
		try {
			return $this->appData->getFolder($name);
		} catch (NotFoundException) {
			return $create ? $this->appData->newFolder($name) : null;
		}
	}

	private function find(ISimpleFolder $folder, string $kind): ?ISimpleFile {
		foreach ($folder->getDirectoryListing() as $file) {
			if (str_starts_with($file->getName(), "$kind.")) {
				return $file;
			}
		}
		return null;
	}
}
