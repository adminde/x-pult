<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Service;

/**
 * The settings of one current folder in the shape xsatz.config.settings_from_dict takes: the
 * tables of x-satz.conf as nested dicts, the sound of the instance merged with the rest of the
 * folder. Empty values are left out, so that X-Satz uses its own defaults.
 *
 * Paths are not in it: the container resolves the folder ids as the manager who started the
 * job and adds path to every section, logo_path and cover_path itself.
 *
 * @psalm-import-type Workspace from WorkspaceValidator
 */
class XSatzSettings {
	public function __construct(
		private Settings $settings,
		private Workspaces $workspaces,
	) {
	}

	/**
	 * @return array<string, mixed>
	 */
	public function of(int $fileId): array {
		$document = $this->workspaces->get($fileId);
		$data = [];
		if ($document['theme']['color'] !== '') {
			$data['theme'] = ['color' => $document['theme']['color']];
		}
		$data['output'] = $document['output'];
		$audio = $this->audio($this->settings->sound(), $document['tags']);
		if ($audio !== []) {
			$data['audio'] = $audio;
		}
		foreach ($document['groups'] as $group) {
			$data['groups'][$group['name']] = ['parts' => $group['parts']];
		}
		$distribute = $this->distribute($document);
		if ($distribute !== []) {
			$data['distribute'] = $distribute;
		}
		return $data;
	}

	/**
	 * @param array<string, mixed> $sound as SoundValidator returned it
	 * @param array{album: string, artist: string, albumArtist: string, genre: string} $tags
	 * @return array<string, mixed>
	 */
	private function audio(array $sound, array $tags): array {
		$audio = [];
		foreach (['softer' => 'softer', 'reverb' => 'reverb'] as $key => $name) {
			if (isset($sound[$key])) {
				$audio[$name] = $sound[$key];
			}
		}
		if (isset($sound['countIn']) && is_array($sound['countIn'])) {
			$audio['count_in'] = $sound['countIn'];
		}
		$transpose = [];
		foreach ((array)($sound['transpose'] ?? []) as $row) {
			self::put($transpose, explode('.', (string)$row['sound']), $row['semitones']);
		}
		if ($transpose !== []) {
			$audio['transpose'] = $transpose;
		}
		$sounds = [];
		foreach ((array)($sound['sounds'] ?? []) as $row) {
			self::put($sounds, explode('.', (string)$row['sound']), self::values($row));
		}
		foreach ((array)($sound['partSounds'] ?? []) as $row) {
			$sounds['parts'][(string)$row['part']] = self::values($row);
		}
		if ($sounds !== []) {
			$audio['sounds'] = $sounds;
		}
		$names = ['album' => 'album', 'artist' => 'artist', 'albumArtist' => 'album_artist', 'genre' => 'genre'];
		$tagTable = [];
		foreach ($names as $key => $name) {
			$value = $tags[$key] ?? '';
			if ($value !== '') {
				$tagTable[$name] = $value;
			}
		}
		if ($tagTable !== []) {
			$audio['tags'] = $tagTable;
		}
		return $audio;
	}

	/**
	 * @param Workspace $document
	 * @return array<string, mixed>
	 */
	private function distribute(array $document): array {
		$distribute = [];
		$names = ['pdfPath' => 'pdf_path', 'audioPath' => 'audio_path', 'videoPath' => 'video_path', 'scoreName' => 'score_name', 'bandName' => 'band_name'];
		foreach ($names as $key => $name) {
			$value = $document['names'][$key] ?? '';
			if ($value !== '') {
				$distribute[$name] = $value;
			}
		}
		foreach ($document['sections'] as $section) {
			$entry = [];
			foreach (['parts', 'files', 'groups'] as $key) {
				$value = $section[$key] ?? [];
				if ($value !== []) {
					$entry[$key] = $value;
				}
			}
			if (!$section['flat']) {
				$entry['flat'] = false;
			}
			$distribute['sections'][$section['name']] = $entry;
		}
		foreach ($document['missing'] as $missing) {
			$distribute['missing'][$missing['part']][$missing['section']] = $missing['reader'];
		}
		return $distribute;
	}

	/**
	 * The keys of a sound that are set, named as X-Satz names them.
	 *
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private static function values(array $row): array {
		$values = [];
		foreach (['soundfont' => 'soundfont', 'bank' => 'bank', 'program' => 'program', 'swell' => 'swell', 'fadeIn' => 'fade_in'] as $key => $name) {
			if (isset($row[$key])) {
				$values[$name] = $row[$key];
			}
		}
		return $values;
	}

	/**
	 * Puts $value at the dotted path of an instrument sound, merging a table with the tables of
	 * its members, so that brass and brass.tuba give one table brass that holds tuba.
	 *
	 * @param array<string, mixed> $table
	 * @param list<string> $path
	 */
	private static function put(array &$table, array $path, mixed $value): void {
		$key = (string)array_shift($path);
		if ($path === []) {
			$table[$key] = is_array($value) && is_array($table[$key] ?? null) ? $value + $table[$key] : $value;
			return;
		}
		if (!is_array($table[$key] ?? null)) {
			$table[$key] = [];
		}
		/** @psalm-suppress MixedArgument */
		self::put($table[$key], $path, $value);
	}
}
