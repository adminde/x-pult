<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Service;

/**
 * Checks the sound of the instance, the [audio] table of X-Satz without its tags, with the
 * limits of config.py. The sound holds for every current folder, because it belongs to the
 * instruments and to the container, not to an ensemble.
 *
 * Instrument sounds are the dotted ids of MuseScore, such as brass.trumpet. X-Satz reads them
 * as nested tables, so a family and a member of it cannot both have a transposition.
 *
 * @psalm-type SoundRow = array{sound: string, soundfont: string, bank: ?int, program: ?int, swell: ?float, fadeIn: ?float}
 * @psalm-type PartSound = array{part: string, soundfont: ?string, bank: ?int, program: ?int, swell: ?float, fadeIn: ?float}
 * @psalm-type Sound = array{softer: ?float, reverb: ?float, countIn: ?array{key: int, dynamic: string}, transpose: list<array{sound: string, semitones: int}>, sounds: list<SoundRow>, partSounds: list<PartSound>}
 */
class SoundValidator {
	public const DYNAMICS = ['ppp', 'pp', 'p', 'mp', 'mf', 'f', 'ff', 'fff'];
	// The key and dynamic X-Satz plays the count-in with when none is set (STICKS in sounds.py).
	private const COUNT_IN_KEY = 31;
	private const COUNT_IN_DYNAMIC = 'f';
	private const VALUE_KEYS = ['soundfont', 'bank', 'program', 'swell', 'fade_in'];
	private const SOUND_ID = '/^[A-Za-z0-9_-]+(\.[A-Za-z0-9_-]+)*$/';

	public function __construct(
		private Fields $fields,
		private SoundFonts $soundFonts,
	) {
	}

	/**
	 * @return Sound
	 */
	public function validate(mixed $sound): array {
		$f = $this->fields;
		$sound = $f->table($sound, $f->label('Sound'));
		return [
			'softer' => $f->number($sound['softer'] ?? null, $f->label('Softer')),
			'reverb' => $f->number($sound['reverb'] ?? null, $f->label('Reverb'), 0, 1),
			'countIn' => $this->countIn($sound['countIn'] ?? null),
			'transpose' => $this->transpose($sound['transpose'] ?? null),
			'sounds' => $this->sounds($sound['sounds'] ?? null),
			'partSounds' => $this->partSounds($sound['partSounds'] ?? null),
		];
	}

	/**
	 * @return ?array{key: int, dynamic: string}
	 */
	private function countIn(mixed $value): ?array {
		$f = $this->fields;
		$countIn = $f->table($value, $f->label('Count-in'));
		$key = $f->integer($countIn['key'] ?? null, $f->label('Count-in key'), 0, 127);
		$dynamic = $f->optionalText($countIn['dynamic'] ?? null, $f->label('Count-in dynamic'));
		if ($key === null && $dynamic === '') {
			return null;
		}
		if ($dynamic !== '' && !in_array($dynamic, self::DYNAMICS, true)) {
			$f->fail('%1$s must be one of %2$s', [$f->label('Count-in dynamic'), implode(', ', self::DYNAMICS)]);
		}
		return ['key' => $key ?? self::COUNT_IN_KEY, 'dynamic' => $dynamic !== '' ? $dynamic : self::COUNT_IN_DYNAMIC];
	}

	/**
	 * @return list<array{sound: string, semitones: int}>
	 */
	private function transpose(mixed $value): array {
		$f = $this->fields;
		$rows = [];
		foreach ($f->rows($value, $f->label('Transpositions')) as $row) {
			$row = $f->table($row, $f->label('Transpositions'));
			$sound = $this->soundId($row['sound'] ?? null);
			$semitones = $f->integer($row['semitones'] ?? null, $f->label('Semitones of %s', $sound), -48, 48);
			if ($semitones === null) {
				$f->fail('%s must not be empty', [$f->label('Semitones of %s', $sound)]);
			}
			$rows[] = ['sound' => $sound, 'semitones' => $semitones];
		}
		$sounds = array_column($rows, 'sound');
		$this->once($sounds, $f->label('Transpositions'));
		foreach ($sounds as $sound) {
			foreach ($sounds as $other) {
				if (str_starts_with($other, $sound . '.')) {
					$f->fail('%1$s has a transposition, so %2$s below it cannot have one', [$sound, $other]);
				}
			}
		}
		return $rows;
	}

	/**
	 * @return list<SoundRow>
	 */
	private function sounds(mixed $value): array {
		$f = $this->fields;
		$rows = [];
		foreach ($f->rows($value, $f->label('Sounds')) as $row) {
			$row = $f->table($row, $f->label('Sounds'));
			$sound = $this->soundId($row['sound'] ?? null);
			$rows[] = ['sound' => $sound, 'soundfont' => $this->soundFont($f->text($row['soundfont'] ?? null, $f->label('SoundFont of %s', $sound)))]
				+ $this->values($row, $sound);
		}
		$this->once(array_column($rows, 'sound'), $f->label('Sounds'));
		return $rows;
	}

	/**
	 * @return list<PartSound>
	 */
	private function partSounds(mixed $value): array {
		$f = $this->fields;
		$rows = [];
		foreach ($f->rows($value, $f->label('Sounds of parts')) as $row) {
			$row = $f->table($row, $f->label('Sounds of parts'));
			$part = $f->text($row['part'] ?? null, $f->label('Part'));
			$soundfont = $f->optionalText($row['soundfont'] ?? null, $f->label('SoundFont of %s', $part));
			$sound = ['part' => $part, 'soundfont' => $soundfont !== '' ? $this->soundFont($soundfont) : null] + $this->values($row, $part);
			if (array_filter($sound, fn (mixed $value) => $value === null) === array_diff_key($sound, ['part' => true])) {
				$f->fail('The sound of %s needs at least one value', [$part]);
			}
			$rows[] = $sound;
		}
		$this->once(array_column($rows, 'part'), $f->label('Sounds of parts'));
		return $rows;
	}

	/**
	 * Bank, program, swell and fade-in of a sound, each optional.
	 *
	 * @param array<array-key, mixed> $row
	 * @return array{bank: ?int, program: ?int, swell: ?float, fadeIn: ?float}
	 */
	private function values(array $row, string $name): array {
		$f = $this->fields;
		return [
			'bank' => $f->integer($row['bank'] ?? null, $f->label('Bank of %s', $name), 0, 128),
			'program' => $f->integer($row['program'] ?? null, $f->label('Program of %s', $name), 0, 127),
			'swell' => $f->number($row['swell'] ?? null, $f->label('Swell of %s', $name), 0, 1, true),
			'fadeIn' => $f->number($row['fadeIn'] ?? null, $f->label('Fade-in of %s', $name), 0, 10),
		];
	}

	/**
	 * The name of an uploaded SoundFont or of MuseScore's own, since the container plays no
	 * other.
	 */
	private function soundFont(string $name): string {
		if ($name !== SoundFonts::BUILT_IN && !in_array($name, $this->soundFonts->names(), true)) {
			$this->fields->fail('Upload the SoundFont %s first', [$name]);
		}
		return $name;
	}

	private function soundId(mixed $value): string {
		$f = $this->fields;
		$sound = $f->text($value, $f->label('Instrument sound'));
		if (preg_match(self::SOUND_ID, $sound) !== 1) {
			$f->fail('%s is no instrument sound such as brass.trumpet', [$sound]);
		}
		// X-Satz keeps the sounds of single parts under sounds.parts and reads the values of a
		// sound from the same table as the sounds of its members.
		$segments = explode('.', $sound);
		if ($segments[0] === 'parts' || array_intersect($segments, self::VALUE_KEYS) !== []) {
			$f->fail('%s is no instrument sound such as brass.trumpet', [$sound]);
		}
		return $sound;
	}

	/**
	 * @param list<string> $names
	 */
	private function once(array $names, string $label): void {
		$seen = [];
		foreach ($names as $name) {
			$key = mb_strtolower($name);
			if (isset($seen[$key])) {
				$this->fields->fail('%1$s names %2$s twice', [$label, $name]);
			}
			$seen[$key] = true;
		}
	}
}
