<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Service;

/**
 * Checks the settings of one current folder with the rules of X-Satz's config.py: its
 * sections, groups, substitutes, names, output, design and tags. Empty fields stay empty, so
 * that X-Satz uses its own defaults.
 *
 * @psalm-type Section = array{fileId: int, name: string, parts: list<string>, files: list<string>, groups: list<string>, flat: bool}
 * @psalm-type Workspace = array{archiveFolder: ?int, sections: list<Section>, groups: list<array{name: string, parts: list<string>}>, missing: list<array{part: string, section: string, reader: string}>, names: array{musicxmlPath: string, pdfPath: string, audioPath: string, videoPath: string, scoreName: string, bandName: string}, output: array{mscz: bool, midi: bool}, theme: array{color: string, rules: bool}, tags: array{album: string, artist: string, albumArtist: string, genre: string}}
 */
class WorkspaceValidator {
	// The kinds of files a section can get, in the order of KINDS in X-Satz's distribute.py.
	public const KINDS = ['score', 'part', 'practice', 'band', 'group-score', 'group-audio', 'video'];

	public function __construct(
		private Fields $fields,
	) {
	}

	/**
	 * @return Workspace
	 */
	public static function defaults(): array {
		return [
			'archiveFolder' => null,
			'sections' => [],
			'groups' => [],
			'missing' => [],
			'names' => ['musicxmlPath' => '', 'pdfPath' => '', 'audioPath' => '', 'videoPath' => '', 'scoreName' => '', 'bandName' => ''],
			'output' => ['mscz' => false, 'midi' => false],
			'theme' => ['color' => '', 'rules' => false],
			'tags' => ['album' => '', 'artist' => '', 'albumArtist' => '', 'genre' => ''],
		];
	}

	/**
	 * @return Workspace
	 */
	public function validate(mixed $document): array {
		$f = $this->fields;
		$document = $f->table($document, $f->label('Settings'));
		$names = $this->names($document['names'] ?? null);
		$groups = $this->groups($document['groups'] ?? null, $names);
		$sections = $this->sections($document['sections'] ?? null);

		$output = $f->table($document['output'] ?? null, $f->label('Output'));
		$theme = $f->table($document['theme'] ?? null, $f->label('Design'));
		$color = $f->optionalText($theme['color'] ?? null, $f->label('Accent colour'));
		if ($color !== '' && preg_match('/^#[0-9a-fA-F]{6}$/', $color) !== 1) {
			$f->fail('%s must be a colour such as #0082c9', [$f->label('Accent colour')]);
		}
		$tags = $f->table($document['tags'] ?? null, $f->label('Tags'));

		$archive = $f->folder($document['archiveFolder'] ?? null, $f->label('Archive folder'));
		if ($archive !== null && in_array($archive, array_column($sections, 'fileId'), true)) {
			$f->fail('The archive folder must not be the folder of a section');
		}

		return [
			'archiveFolder' => $archive,
			'sections' => $sections,
			'groups' => $groups,
			'missing' => $this->missing($document['missing'] ?? null, array_column($sections, 'name')),
			'names' => $names,
			'output' => [
				'mscz' => $f->bool($output['mscz'] ?? null, $f->label('MuseScore file')),
				'midi' => $f->bool($output['midi'] ?? null, $f->label('MIDI')),
			],
			'theme' => [
				'color' => strtolower($color),
				'rules' => $f->bool($theme['rules'] ?? null, $f->label('Line under the title and the running header')),
			],
			'tags' => [
				'album' => $f->optionalText($tags['album'] ?? null, $f->label('Album')),
				'artist' => $f->optionalText($tags['artist'] ?? null, $f->label('Artist')),
				'albumArtist' => $f->optionalText($tags['albumArtist'] ?? null, $f->label('Album artist')),
				'genre' => $f->optionalText($tags['genre'] ?? null, $f->label('Genre')),
			],
		];
	}

	/**
	 * @return array{musicxmlPath: string, pdfPath: string, audioPath: string, videoPath: string, scoreName: string, bandName: string}
	 */
	private function names(mixed $value): array {
		$f = $this->fields;
		$names = $f->table($value, $f->label('Names'));
		$word = function (string $key, string $label) use ($f, $names): string {
			$text = $f->optionalText($names[$key] ?? null, $label);
			return $text === '' ? '' : $f->fileWord($text, $label);
		};
		// X-Satz joins these to the folder of every section, so they must stay inside it.
		$folder = function (string $key, string $label) use ($f, $names): string {
			$text = rtrim($f->optionalText($names[$key] ?? null, $label), '/');
			$parts = explode('/', $text);
			if ($text !== '' && (str_contains($text, '\\') || array_intersect($parts, ['', '.', '..']) !== [])) {
				$f->fail('%s must be a folder name inside the section, such as Sheets or Sheets/2026', [$label]);
			}
			foreach ($parts as $part) {
				if ($part !== '') {
					$f->fileWord($part, $label);
				}
			}
			return $text;
		};
		$musicxmlPath = $word('musicxmlPath', $f->label('Folder for MusicXML'));
		// One folder inside the folder of the piece, which only Pult and the container read;
		// . and .. would name the piece or the current folder instead.
		if (str_starts_with($musicxmlPath, '.')) {
			$f->fail('%s must not start with a dot', [$f->label('Folder for MusicXML')]);
		}
		return [
			'musicxmlPath' => $musicxmlPath,
			'pdfPath' => $folder('pdfPath', $f->label('Folder for PDFs')),
			'audioPath' => $folder('audioPath', $f->label('Folder for audio')),
			'videoPath' => $folder('videoPath', $f->label('Folder for videos')),
			'scoreName' => $word('scoreName', $f->label('Score name')),
			'bandName' => $word('bandName', $f->label('Band name')),
		];
	}

	/**
	 * @param array{scoreName: string, bandName: string, ...} $names
	 * @return list<array{name: string, parts: list<string>}>
	 */
	private function groups(mixed $value, array $names): array {
		$f = $this->fields;
		$taken = array_filter([mb_strtolower($names['scoreName']), mb_strtolower($names['bandName'])]);
		$groups = [];
		$seen = [];
		foreach ($f->rows($value, $f->label('Groups')) as $row) {
			$row = $f->table($row, $f->label('Groups'));
			$name = $f->fileWord($row['name'] ?? null, $f->label('Group name'));
			$key = mb_strtolower($name);
			if (in_array($key, $taken, true)) {
				$f->fail('The group %s has the score name or the band name', [$name]);
			}
			if (isset($seen[$key])) {
				$f->fail('%1$s names %2$s twice', [$f->label('Groups'), $name]);
			}
			$seen[$key] = true;
			$parts = $f->patterns($row['parts'] ?? null, $f->label('Parts of %s', $name));
			if ($parts === []) {
				$f->fail('The group %s needs at least one part', [$name]);
			}
			$groups[] = ['name' => $name, 'parts' => $parts];
		}
		return $groups;
	}

	/**
	 * @return list<array{fileId: int, name: string, parts: list<string>, files: list<string>, groups: list<string>, flat: bool}>
	 */
	private function sections(mixed $value): array {
		$f = $this->fields;
		$sections = [];
		$names = [];
		$folders = [];
		foreach ($f->rows($value, $f->label('Sections')) as $row) {
			$row = $f->table($row, $f->label('Sections'));
			$name = $f->text($row['name'] ?? null, $f->label('Section name'));
			$fileId = $f->folder($row['fileId'] ?? null, $f->label('Folder of %s', $name));
			if ($fileId === null) {
				$f->fail('%s must be a folder', [$f->label('Folder of %s', $name)]);
			}
			if (isset($names[mb_strtolower($name)])) {
				$f->fail('%1$s names %2$s twice', [$f->label('Sections'), $name]);
			}
			if (isset($folders[$fileId])) {
				$f->fail('The section %s has the folder of another section', [$name]);
			}
			$names[mb_strtolower($name)] = true;
			$folders[$fileId] = true;
			$files = $f->patterns($row['files'] ?? null, $f->label('Files of %s', $name));
			$unknown = array_diff($files, self::KINDS);
			if ($unknown !== []) {
				$f->fail('The section %1$s knows no file kind %2$s', [$name, reset($unknown)]);
			}
			$sections[] = [
				'fileId' => $fileId,
				'name' => $name,
				'parts' => $f->patterns($row['parts'] ?? null, $f->label('Parts of %s', $name)),
				'files' => array_values(array_intersect(self::KINDS, $files)),
				'groups' => $f->patterns($row['groups'] ?? null, $f->label('Groups of %s', $name)),
				'flat' => array_key_exists('flat', $row) ? $f->bool($row['flat'], $f->label('Flat')) : true,
			];
		}
		return $sections;
	}

	/**
	 * @param list<string> $sections names of the sections
	 * @return list<array{part: string, section: string, reader: string}>
	 */
	private function missing(mixed $value, array $sections): array {
		$f = $this->fields;
		$rows = [];
		$seen = [];
		foreach ($f->rows($value, $f->label('Substitutes')) as $row) {
			$row = $f->table($row, $f->label('Substitutes'));
			$part = $f->text($row['part'] ?? null, $f->label('Missing part'));
			$section = $f->text($row['section'] ?? null, $f->label('Section of %s', $part));
			if (!in_array($section, $sections, true)) {
				$f->fail('The substitute for %1$s names %2$s, which is no section', [$part, $section]);
			}
			$key = mb_strtolower($part) . "\n" . $section;
			if (isset($seen[$key])) {
				$f->fail('The substitute for %1$s in %2$s is there twice', [$part, $section]);
			}
			$seen[$key] = true;
			$rows[] = ['part' => $part, 'section' => $section, 'reader' => $f->text($row['reader'] ?? null, $f->label('Part read instead of %s', $part))];
		}
		return $rows;
	}
}
