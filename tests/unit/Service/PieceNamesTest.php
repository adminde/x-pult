<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Unit\Service;

use OCA\XPult\Service\PieceNames;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PieceNamesTest extends TestCase {
	/**
	 * The names follow X-Satz: "<piece> - <part>" for parts and practice files, with "_"
	 * or " (" as other ends of the piece name that X-Satz accepts.
	 *
	 * @return list<array{string, string, string, string}>
	 */
	public static function fileNames(): array {
		return [
			['March - Trumpet 1.pdf', 'pdf', 'March', 'Trumpet 1'],
			['March.pdf', 'pdf', 'March', ''],
			['March - Full band.mp3', 'audio', 'March', 'Full band'],
			['March - Trombone 1 (Bass).pdf', 'pdf', 'March', 'Trombone 1 (Bass)'],
			['March (slow).mp3', 'audio', 'March', '(slow)'],
			['March_Trumpet 1.pdf', 'pdf', 'March', 'Trumpet 1'],
			['March - Trumpet 1.MP3', 'audio', 'March', 'Trumpet 1'],
			['Medley - Part 2 - Trumpet 1.pdf', 'pdf', 'Medley', 'Part 2 - Trumpet 1'],
			['Warm-up.pdf', 'pdf', 'Warm-up', ''],
			['Ännchen & Co #2 - Trumpet 1.pdf', 'pdf', 'Ännchen & Co #2', 'Trumpet 1'],
			['March - Toms.mov', 'video', 'March', 'Toms'],
			['March - Trumpet 1.mid', 'midi', 'March', 'Trumpet 1'],
		];
	}

	#[DataProvider('fileNames')]
	public function testRecognisesKindPieceAndLabel(string $fileName, string $kind, string $piece, string $label): void {
		$this->assertSame($kind, PieceNames::kindOf($fileName));
		$this->assertSame($piece, PieceNames::pieceOf($fileName));
		$this->assertSame($label, PieceNames::labelOf($fileName));
	}

	public function testIgnoredNames(): void {
		$this->assertNull(PieceNames::kindOf('notes.txt'));
		$this->assertNull(PieceNames::kindOf('.hidden.pdf'));
		$this->assertNull(PieceNames::kindOf('March'));
	}
}
