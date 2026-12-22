<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Service;

use OCP\IL10N;

/**
 * Checks of single values as X-Satz's config.py makes them, so that settings saved here never
 * fail there. Every check returns the value cleaned up and throws InvalidSettings naming the
 * field otherwise. An empty optional number or folder comes back as null and an empty
 * optional text as '', because a field left empty means that X-Satz uses its own default.
 */
class Fields {
	// The characters X-Satz refuses in texts that become part of file names (UNSAFE in parts.py).
	private const UNSAFE = '/[<>:"\/\\\\|?*]/';

	public function __construct(
		private IL10N $l,
	) {
	}

	/**
	 * @param non-empty-string $text an English sentence of l10n/, with %s for $parameters
	 * @param list<string> $parameters
	 */
	public function fail(string $text, array $parameters = []): never {
		throw new InvalidSettings($this->l->t($text, $parameters));
	}

	/**
	 * @param non-empty-string $text
	 */
	public function label(string $text, string ...$parameters): string {
		return $this->l->t($text, $parameters);
	}

	/**
	 * @return array<array-key, mixed>
	 */
	public function table(mixed $value, string $label): array {
		if ($value === null) {
			return [];
		}
		if (!is_array($value)) {
			$this->fail('%s must be a table', [$label]);
		}
		return $value;
	}

	/**
	 * @return list<mixed>
	 */
	public function rows(mixed $value, string $label): array {
		if ($value === null) {
			return [];
		}
		if (!is_array($value) || !array_is_list($value)) {
			$this->fail('%s must be a list', [$label]);
		}
		return $value;
	}

	public function text(mixed $value, string $label): string {
		$text = $this->optionalText($value, $label);
		if ($text === '') {
			$this->fail('%s must not be empty', [$label]);
		}
		return $text;
	}

	public function optionalText(mixed $value, string $label): string {
		if ($value === null) {
			return '';
		}
		if (!is_string($value)) {
			$this->fail('%s must be a text', [$label]);
		}
		return trim($value);
	}

	public function fileWord(mixed $value, string $label): string {
		$text = $this->text($value, $label);
		if (preg_match(self::UNSAFE, $text) === 1) {
			$this->fail('%s must not hold characters that file names do not allow', [$label]);
		}
		return $text;
	}

	/**
	 * Patterns of part names, with * for any text. Empty ones are dropped.
	 *
	 * @return list<string>
	 */
	public function patterns(mixed $value, string $label): array {
		$patterns = [];
		foreach ($this->rows($value, $label) as $item) {
			if (!is_string($item)) {
				$this->fail('%s must be a list of texts', [$label]);
			}
			if (trim($item) !== '') {
				$patterns[] = trim($item);
			}
		}
		return array_values(array_unique($patterns));
	}

	/**
	 * A number from $low to $high; with $open the ends themselves are not allowed.
	 */
	public function number(mixed $value, string $label, ?float $low = null, ?float $high = null, bool $open = false): ?float {
		if ($value === null || $value === '') {
			return null;
		}
		if (!is_int($value) && !is_float($value)) {
			$this->fail('%s must be a number', [$label]);
		}
		$number = (float)$value;
		if ($low !== null && $high !== null) {
			$outside = $open ? ($number <= $low || $number >= $high) : ($number < $low || $number > $high);
			if ($outside) {
				$this->fail($open ? '%1$s must lie between %2$s and %3$s' : '%1$s must be from %2$s to %3$s',
					[$label, self::format($low), self::format($high)]);
			}
		}
		return $number;
	}

	public function integer(mixed $value, string $label, int $low, int $high): ?int {
		if ($value === null || $value === '') {
			return null;
		}
		if (!is_int($value) || $value < $low || $value > $high) {
			$this->fail('%1$s must be a whole number from %2$s to %3$s', [$label, (string)$low, (string)$high]);
		}
		return $value;
	}

	public function bool(mixed $value, string $label): bool {
		if ($value === null) {
			return false;
		}
		if (!is_bool($value)) {
			$this->fail('%s must be on or off', [$label]);
		}
		return $value;
	}

	/**
	 * The file id of a folder, or null when none is chosen.
	 */
	public function folder(mixed $value, string $label): ?int {
		if ($value === null) {
			return null;
		}
		if (!is_int($value) || $value <= 0) {
			$this->fail('%s must be a folder', [$label]);
		}
		return $value;
	}

	private static function format(float $number): string {
		return rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
	}
}
