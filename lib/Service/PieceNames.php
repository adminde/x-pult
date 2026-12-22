<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Service;

/**
 * Reads the piece, the kind and the label from the name of a file in a section folder.
 *
 * The rule is the one X-Satz applies to files in the sections it cannot place
 * (PIECE_END in xsatz/distribute.py): the piece name ends at the first " - ", "_" or " (",
 * and the rest of the name tells the files of one piece apart. A piece whose own name
 * contains one of these is cut short, in X-Satz as well.
 */
final class PieceNames {
	private const PIECE_END = '/ - |_| \(/u';

	private const KINDS = [
		'pdf' => 'pdf',
		'mp3' => 'audio',
		'mid' => 'midi',
		'mp4' => 'video',
		'mov' => 'video',
	];

	/**
	 * Returns 'pdf', 'audio', 'midi' or 'video', or null for every other file and for
	 * hidden files, which members never see.
	 */
	public static function kindOf(string $fileName): ?string {
		if (str_starts_with($fileName, '.')) {
			return null;
		}
		$dot = strrpos($fileName, '.');
		if ($dot === false) {
			return null;
		}
		return self::KINDS[strtolower(substr($fileName, $dot + 1))] ?? null;
	}

	public static function pieceOf(string $fileName): string {
		return trim(self::split($fileName)[0]);
	}

	/**
	 * The rest of the name after the piece, which names the part or the recording.
	 */
	public static function labelOf(string $fileName): string {
		$rest = preg_replace('/^( - |_)/u', '', self::split($fileName)[1]) ?? '';
		return trim($rest);
	}

	/**
	 * @return array{string, string} the piece and the rest of the stem, separator included
	 */
	private static function split(string $fileName): array {
		$stem = self::stem($fileName);
		if (preg_match(self::PIECE_END, $stem, $match, PREG_OFFSET_CAPTURE) !== 1) {
			return [$stem, ''];
		}
		$end = $match[0][1];
		return [substr($stem, 0, $end), substr($stem, $end)];
	}

	private static function stem(string $fileName): string {
		$dot = strrpos($fileName, '.');
		return $dot === false || $dot === 0 ? $fileName : substr($fileName, 0, $dot);
	}
}
