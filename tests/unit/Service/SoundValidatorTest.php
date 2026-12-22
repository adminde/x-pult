<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Unit\Service;

use OCA\XPult\Service\Fields;
use OCA\XPult\Service\InvalidSettings;
use OCA\XPult\Service\SoundFonts;
use OCA\XPult\Service\SoundValidator;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

class SoundValidatorTest extends TestCase {
	private SoundValidator $validator;

	protected function setUp(): void {
		parent::setUp();
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, array $parameters = []) => vsprintf($text, $parameters));
		$soundFonts = $this->createMock(SoundFonts::class);
		$soundFonts->method('names')->willReturn(['SF', 'Sonatina_Symphonic_Orchestra']);
		$this->validator = new SoundValidator(new Fields($l10n), $soundFonts);
	}

	/**
	 * The sound of x-satz.example.conf of X-Satz, without the SoundFont folder.
	 */
	public static function exampleSound(): array {
		return [
			'softer' => 21,
			'reverb' => null,
			'countIn' => ['key' => 31, 'dynamic' => 'f'],
			'transpose' => [
				['sound' => 'brass.trumpet', 'semitones' => -2],
				['sound' => 'brass.trombone', 'semitones' => -2],
				['sound' => 'brass.euphonium', 'semitones' => -2],
				['sound' => 'brass.tuba', 'semitones' => -14],
			],
			'sounds' => [
				['sound' => 'brass.trumpet', 'soundfont' => 'Sonatina_Symphonic_Orchestra', 'bank' => null, 'program' => 27, 'swell' => 0.5, 'fadeIn' => 0.01],
				['sound' => 'brass.trombone', 'soundfont' => 'Sonatina_Symphonic_Orchestra', 'bank' => null, 'program' => 31, 'swell' => 0.5, 'fadeIn' => 0.01],
				['sound' => 'brass.euphonium', 'soundfont' => 'Sonatina_Symphonic_Orchestra', 'bank' => null, 'program' => 29, 'swell' => 0.5, 'fadeIn' => 0.01],
				['sound' => 'brass.tuba', 'soundfont' => 'Sonatina_Symphonic_Orchestra', 'bank' => null, 'program' => 34, 'swell' => 0.5, 'fadeIn' => 0.01],
			],
			'partSounds' => [
				['part' => 'Trumpet 3', 'soundfont' => null, 'bank' => null, 'program' => 28, 'swell' => null, 'fadeIn' => null],
			],
		];
	}

	public function testAcceptsTheSoundOfTheExampleConf(): void {
		$sound = $this->validator->validate(self::exampleSound());

		$this->assertSame(21.0, $sound['softer']);
		$this->assertNull($sound['reverb']);
		$this->assertSame(['key' => 31, 'dynamic' => 'f'], $sound['countIn']);
		$this->assertSame(['sound' => 'brass.tuba', 'semitones' => -14], $sound['transpose'][3]);
		$this->assertSame(0.5, $sound['sounds'][0]['swell']);
		$this->assertSame(['part' => 'Trumpet 3', 'soundfont' => null, 'bank' => null, 'program' => 28, 'swell' => null, 'fadeIn' => null], $sound['partSounds'][0]);
	}

	public function testEmptyFieldsMeanNothingIsSet(): void {
		$sound = $this->validator->validate(['softer' => '', 'reverb' => null, 'countIn' => null]);

		$this->assertSame(['softer' => null, 'reverb' => null, 'countIn' => null, 'transpose' => [], 'sounds' => [], 'partSounds' => []], $sound);
	}

	public function testRefusesSwellOfOne(): void {
		$sound = self::exampleSound();
		$sound['sounds'][0]['swell'] = 1;

		$this->expectException(InvalidSettings::class);
		$this->expectExceptionMessage('brass.trumpet');
		$this->validator->validate($sound);
	}

	public function testRefusesCountInKey128(): void {
		$this->expectException(InvalidSettings::class);
		$this->validator->validate(['countIn' => ['key' => 128, 'dynamic' => 'f']]);
	}

	public function testRefusesUnknownDynamic(): void {
		$this->expectException(InvalidSettings::class);
		$this->validator->validate(['countIn' => ['key' => 31, 'dynamic' => 'sfz']]);
	}

	public function testRefusesReverbAboveOne(): void {
		$this->expectException(InvalidSettings::class);
		$this->validator->validate(['reverb' => 1.5]);
	}

	public function testRefusesSoundWithoutSoundfont(): void {
		$this->expectException(InvalidSettings::class);
		$this->validator->validate(['sounds' => [['sound' => 'brass.trumpet', 'soundfont' => '', 'program' => 27]]]);
	}

	public function testRefusesTranspositionBeyondFourOctaves(): void {
		$this->expectException(InvalidSettings::class);
		$this->validator->validate(['transpose' => [['sound' => 'brass.tuba', 'semitones' => -49]]]);
	}

	public function testRefusesASoundTwice(): void {
		$this->expectException(InvalidSettings::class);
		$this->validator->validate(['transpose' => [
			['sound' => 'brass.tuba', 'semitones' => -14],
			['sound' => 'brass.tuba', 'semitones' => -2],
		]]);
	}

	public function testRefusesTranspositionOfAFamilyAndOfOneOfIt(): void {
		// X-Satz reads both as nested tables, where brass cannot be a number and a table.
		$this->expectException(InvalidSettings::class);
		$this->validator->validate(['transpose' => [
			['sound' => 'brass', 'semitones' => -2],
			['sound' => 'brass.tuba', 'semitones' => -14],
		]]);
	}

	public function testRefusesSoundNameWithSpaces(): void {
		$this->expectException(InvalidSettings::class);
		$this->validator->validate(['transpose' => [['sound' => 'brass trumpet', 'semitones' => -2]]]);
	}

	public function testRefusesPartSoundWithoutPart(): void {
		$this->expectException(InvalidSettings::class);
		$this->validator->validate(['partSounds' => [['part' => ' ', 'program' => 28]]]);
	}

	public function testRefusesTheSoundNamedParts(): void {
		// X-Satz keeps the sounds of single parts under sounds.parts.
		$this->expectException(InvalidSettings::class);
		$this->validator->validate(['sounds' => [['sound' => 'parts.trumpet', 'soundfont' => 'SF']]]);
	}

	public function testRejectsASoundNamedLikeOneOfItsValues(): void {
		// brass.bank would be read as the bank of brass.
		$this->expectExceptionMessage('brass.bank is no instrument sound such as brass.trumpet');
		$this->validator->validate(['transpose' => [['sound' => 'brass.bank', 'semitones' => -2]]]);
	}

	public function testRejectsAPartSoundWithoutAnyValue(): void {
		$this->expectExceptionMessage('The sound of Trumpet 3 needs at least one value');
		$this->validator->validate(['partSounds' => [['part' => 'Trumpet 3']]]);
	}

	public function testRefusesASoundFontThatIsNotUploaded(): void {
		$this->expectException(InvalidSettings::class);
		$this->expectExceptionMessage('Upload the SoundFont Other first');
		$this->validator->validate(['sounds' => [['sound' => 'brass.trumpet', 'soundfont' => 'Other', 'program' => 27]]]);
	}

	public function testRefusesASoundFontOfAPartThatIsNotUploaded(): void {
		$this->expectException(InvalidSettings::class);
		$this->expectExceptionMessage('Upload the SoundFont sf first');
		$this->validator->validate(['partSounds' => [['part' => 'Trumpet 3', 'soundfont' => 'sf']]]);
	}

	public function testTakesTheSoundFontOfMuseScore(): void {
		$sound = $this->validator->validate(['sounds' => [['sound' => 'brass', 'soundfont' => 'MS Basic']]]);

		$this->assertSame('MS Basic', $sound['sounds'][0]['soundfont']);
	}
}
