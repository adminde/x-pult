<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Unit\Service;

use OCA\XPult\Service\Fields;
use OCA\XPult\Service\Settings;
use OCA\XPult\Service\SoundFonts;
use OCA\XPult\Service\SoundValidator;
use OCA\XPult\Service\Workspaces;
use OCA\XPult\Service\WorkspaceValidator;
use OCA\XPult\Service\XSatzSettings;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

class XSatzSettingsTest extends TestCase {
	private function soundValidator(Fields $fields): SoundValidator {
		$soundFonts = $this->createMock(SoundFonts::class);
		$soundFonts->method('names')->willReturn(['SF', 'Sonatina_Symphonic_Orchestra']);
		return new SoundValidator($fields, $soundFonts);
	}

	private function of(array $sound, array $document): array {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, array $parameters = []) => vsprintf($text, $parameters));
		$fields = new Fields($l10n);
		$settings = $this->createMock(Settings::class);
		$settings->method('sound')->willReturn($this->soundValidator($fields)->validate($sound));
		$workspaces = $this->createMock(Workspaces::class);
		$workspaces->method('get')->with(41)->willReturn((new WorkspaceValidator($fields))->validate($document));
		return json_decode((new XSatzSettings($settings, $workspaces))->json(41), true, flags: JSON_THROW_ON_ERROR);
	}

	private function json(array $document, array $sound = []): string {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, array $parameters = []) => vsprintf($text, $parameters));
		$fields = new Fields($l10n);
		$settings = $this->createMock(Settings::class);
		$settings->method('sound')->willReturn($this->soundValidator($fields)->validate($sound));
		$workspaces = $this->createMock(Workspaces::class);
		$workspaces->method('get')->willReturn((new WorkspaceValidator($fields))->validate($document));
		return (new XSatzSettings($settings, $workspaces))->json(41);
	}

	/**
	 * The settings of x-satz.example.conf of X-Satz, without its paths, which the container
	 * adds. The sounds differ in form only: the example names the SoundFont, swell and fade-in
	 * once for the brass family, the settings page names them for every sound.
	 */
	public function testOfMatchesTheExampleConf(): void {
		$brass = ['soundfont' => 'Sonatina_Symphonic_Orchestra', 'swell' => 0.5, 'fade_in' => 0.01];
		$this->assertSame([
			'output' => ['mscz' => false, 'midi' => false],
			'audio' => [
				'softer' => 21.0,
				'count_in' => ['key' => 31, 'dynamic' => 'f'],
				'transpose' => ['brass' => ['trumpet' => -2, 'trombone' => -2, 'euphonium' => -2, 'tuba' => -14]],
				'sounds' => [
					'brass' => [
						'trumpet' => ['soundfont' => $brass['soundfont'], 'program' => 27, 'swell' => 0.5, 'fade_in' => 0.01],
						'trombone' => ['soundfont' => $brass['soundfont'], 'program' => 31, 'swell' => 0.5, 'fade_in' => 0.01],
						'euphonium' => ['soundfont' => $brass['soundfont'], 'program' => 29, 'swell' => 0.5, 'fade_in' => 0.01],
						'tuba' => ['soundfont' => $brass['soundfont'], 'program' => 34, 'swell' => 0.5, 'fade_in' => 0.01],
					],
					'parts' => ['Trumpet 3' => ['program' => 28]],
				],
				'tags' => ['album' => 'Marches', 'artist' => 'The Band', 'album_artist' => 'The Band', 'genre' => 'Brass band'],
			],
			'groups' => [
				'Brass' => ['parts' => ['Trumpet*', 'Trombone*', 'Euphonium', 'Tuba']],
				'Rhythm' => ['parts' => ['Hi-Hat', 'Toms', 'Timpani*']],
			],
			'distribute' => [
				'pdf_path' => 'Sheets',
				'audio_path' => 'Audio',
				'video_path' => 'Video',
				'score_name' => 'Score',
				'band_name' => 'Full band',
				'sections' => [
					'Trumpet 1' => ['parts' => ['Trumpet 1*']],
					'Trumpet 2' => ['parts' => ['Trumpet 2*']],
					'Trombones' => ['parts' => ['Trombone*']],
					'Low brass' => ['parts' => ['Euphonium', 'Tuba']],
					'Percussion' => ['parts' => ['Hi-Hat', 'Toms', 'Timpani*'], 'files' => ['part', 'practice', 'band', 'group-score', 'group-audio'], 'flat' => false],
					'Conductor' => ['files' => ['score', 'band', 'group-score', 'group-audio'], 'groups' => ['*']],
				],
				'missing' => ['Trumpet 2' => ['Trumpet 2' => 'Trumpet 1']],
			],
		], $this->of(SoundValidatorTest::exampleSound(), WorkspaceValidatorTest::exampleDocument()));
	}

	public function testEmptySettingsGiveOnlyTheOutput(): void {
		$this->assertSame(['output' => ['mscz' => false, 'midi' => false]], $this->of([], []));
	}

	public function testColourAndFamilyWithMembers(): void {
		$settings = $this->of(['sounds' => [
			['sound' => 'brass', 'soundfont' => 'SF', 'swell' => 0.5],
			['sound' => 'brass.tuba', 'soundfont' => 'SF', 'program' => 34],
		]], ['theme' => ['color' => '#0082C9']]);

		$this->assertSame(['color' => '#0082c9'], $settings['theme']);
		$this->assertSame(['brass' => ['soundfont' => 'SF', 'swell' => 0.5, 'tuba' => ['soundfont' => 'SF', 'program' => 34]]], $settings['audio']['sounds']);
	}

	public function testRulesAreSentOnlyWhenTurnedOn(): void {
		$this->assertArrayNotHasKey('theme', $this->of([], ['theme' => ['rules' => false]]));
		$this->assertSame(['rules' => true], $this->of([], ['theme' => ['rules' => true]])['theme']);
	}

	public function testTablesStayTablesInTheJson(): void {
		// settings_from_dict refuses a list where it reads a table, and PHP encodes an empty or
		// numbered array as a list.
		$json = $this->json([
			'sections' => [['fileId' => 11, 'name' => '0']],
			'groups' => [['name' => '0', 'parts' => ['Trumpet 1']]],
			'missing' => [['part' => '1', 'section' => '0', 'reader' => 'Trumpet 1']],
		], ['partSounds' => [['part' => '0', 'program' => 28]]]);

		$this->assertStringContainsString('"sections":{"0":{}}', $json);
		$this->assertStringContainsString('"groups":{"0":{"parts":["Trumpet 1"]}}', $json);
		$this->assertStringContainsString('"missing":{"1":{"0":"Trumpet 1"}}', $json);
		$this->assertStringContainsString('"parts":{"0":{"program":28}}', $json);
	}
}
