<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Service;

/**
 * The settings of one current folder as JSON in the shape xsatz.config.settings_from_dict
 * takes: the tables of x-satz.conf as nested objects, the sound of the instance merged with
 * the rest of the folder. Empty values are left out, so that X-Satz uses its own defaults.
 * Every table is built as an object, because PHP encodes an empty or numbered array as a list,
 * which X-Satz refuses where it reads a table.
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

	public function json(int $fileId): string {
		$document = $this->workspaces->get($fileId);
		$data = [];
		if ($document['theme']['color'] !== '') {
			$data['theme']['color'] = $document['theme']['color'];
		}
		if ($document['theme']['rules']) {
			$data['theme']['rules'] = true;
		}
		$data['output'] = $document['output'];
		$audio = $this->audio($this->settings->sound(), $document['tags']);
		if ($audio !== []) {
			$data['audio'] = $audio;
		}
		$groups = [];
		foreach ($document['groups'] as $group) {
			$groups[$group['name']] = (object)['parts' => $group['parts']];
		}
		if ($groups !== []) {
			$data['groups'] = (object)$groups;
		}
		$distribute = $this->distribute($document);
		if ($distribute !== []) {
			$data['distribute'] = $distribute;
		}
		return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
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
			$audio['transpose'] = self::tables($transpose);
		}
		$sounds = [];
		foreach ((array)($sound['sounds'] ?? []) as $row) {
			self::put($sounds, explode('.', (string)$row['sound']), self::values($row));
		}
		foreach ((array)($sound['partSounds'] ?? []) as $row) {
			$sounds['parts'][(string)$row['part']] = self::values($row);
		}
		if ($sounds !== []) {
			$audio['sounds'] = self::tables($sounds);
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
		$sections = [];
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
			$sections[$section['name']] = (object)$entry;
		}
		if ($sections !== []) {
			$distribute['sections'] = (object)$sections;
		}
		$missing = [];
		foreach ($document['missing'] as $row) {
			$missing[$row['part']][$row['section']] = $row['reader'];
		}
		if ($missing !== []) {
			$distribute['missing'] = self::tables($missing);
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
	 * The nested arrays of a tree of tables as objects. Only for trees without lists, such as
	 * the transpositions and the sounds.
	 *
	 * @param array<array-key, mixed> $table
	 */
	private static function tables(array $table): object {
		return (object)array_map(fn (mixed $value) => is_array($value) ? self::tables($value) : $value, $table);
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
