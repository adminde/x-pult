<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Unit\Controller;

use OCA\XPult\Controller\SettingsController;
use OCA\XPult\Service\Fields;
use OCA\XPult\Service\InvalidSettings;
use OCA\XPult\Service\Settings;
use OCA\XPult\Service\SoundFonts;
use OCA\XPult\Service\SoundValidator;
use OCP\AppFramework\Http;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class SettingsControllerTest extends TestCase {
	private Settings&MockObject $settings;
	private IGroupManager&MockObject $groupManager;
	private IUserManager&MockObject $userManager;
	private SoundFonts&MockObject $soundFonts;
	private IRequest&MockObject $request;
	private SettingsController $controller;

	protected function setUp(): void {
		parent::setUp();
		$this->settings = $this->createMock(Settings::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, array $parameters = []) => vsprintf($text, $parameters));
		$this->soundFonts = $this->createMock(SoundFonts::class);
		$this->request = $this->createMock(IRequest::class);
		$this->controller = new SettingsController(
			$this->request,
			$this->settings,
			new SoundValidator(new Fields($l10n), $this->soundFonts),
			$this->soundFonts,
			$this->groupManager,
			$this->userManager,
			$l10n,
		);
		$this->groupManager->method('groupExists')->willReturnCallback(fn (string $gid) => $gid !== 'nobody');
		$this->userManager->method('userExists')->willReturn(true);
	}

	public function testSaveStoresTheInstance(): void {
		$this->settings->expects($this->once())->method('saveInstance')
			->with(['members'], ['member3'], ['directors'], ['manager1'], $this->callback(fn (array $sound) => $sound['softer'] === 21.0));

		$response = $this->controller->update(['members'], ['member3'], ['directors'], ['manager1'], ['softer' => 21]);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	public function testRejectsUnknownManagerGroup(): void {
		$this->settings->expects($this->never())->method('saveInstance');

		$response = $this->controller->update(['members'], [], ['nobody']);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['message' => 'Unknown group: nobody'], $response->getData());
	}

	public function testRejectsInvalidSound(): void {
		$this->settings->expects($this->never())->method('saveInstance');

		$response = $this->controller->update(sound: ['reverb' => 2]);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['message' => 'Reverb must be from 0 to 1'], $response->getData());
	}

	public function testPrincipalsListEveryGroupAndPerson(): void {
		// Not the sharees API: that one finds only whom the admin may share with.
		$group = $this->createMock(IGroup::class);
		$group->method('getGID')->willReturn('trumpet-1');
		$group->method('getDisplayName')->willReturn('Trumpet 1');
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('member3');
		$user->method('getDisplayName')->willReturn('Member Three');
		$this->groupManager->method('search')->with('t', 20)->willReturn([$group]);
		$this->userManager->method('searchDisplayName')->with('t', 20)->willReturn([$user]);

		$this->assertSame(['principals' => [
			['type' => 'group', 'id' => 'trumpet-1', 'label' => 'Trumpet 1'],
			['type' => 'user', 'id' => 'member3', 'label' => 'Member Three'],
		]], $this->controller->principals('t')->getData());
	}

	public function testUploadStoresTheSoundFontAndListsThemAll(): void {
		$file = tempnam(sys_get_temp_dir(), 'sf');
		file_put_contents($file, "RIFF\x00\x00\x00\x00sfbk");
		$this->request->method('getUploadedFile')->with('file')
			->willReturn(['name' => 'Brass.sf2', 'tmp_name' => $file, 'error' => UPLOAD_ERR_OK]);
		// As ISimpleFolder::newFile() does, which closes the stream it copied.
		$this->soundFonts->expects($this->once())->method('add')->with('Brass.sf2', $this->isType('resource'))
			->willReturnCallback(function (string $name, $stream): void {
				fclose($stream);
			});
		$list = [['name' => 'Brass', 'file' => 'Brass.sf2', 'size' => 12, 'modified' => 1]];
		$this->soundFonts->method('list')->willReturn($list);

		$response = $this->controller->uploadSoundFont();

		unlink($file);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['soundfonts' => $list], $response->getData());
	}

	public function testUploadWithoutFileFails(): void {
		$this->request->method('getUploadedFile')->willReturn(['error' => UPLOAD_ERR_INI_SIZE]);
		$this->soundFonts->expects($this->never())->method('add');

		$response = $this->controller->uploadSoundFont();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['message' => 'The SoundFont could not be uploaded'], $response->getData());
	}

	public function testUploadOfNoSoundFontSaysWhy(): void {
		$file = tempnam(sys_get_temp_dir(), 'sf');
		$this->request->method('getUploadedFile')->willReturn(['name' => 'a.zip', 'tmp_name' => $file, 'error' => UPLOAD_ERR_OK]);
		$this->soundFonts->method('add')->willThrowException(new InvalidSettings('The SoundFont must be an SF2 or SF3 file'));

		$response = $this->controller->uploadSoundFont();

		unlink($file);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['message' => 'The SoundFont must be an SF2 or SF3 file'], $response->getData());
	}

	public function testDeletesASoundFontNoSoundPlays(): void {
		$this->settings->method('sound')->willReturn(['sounds' => [['sound' => 'brass', 'soundfont' => 'Other']], 'partSounds' => []]);
		$this->soundFonts->expects($this->once())->method('delete')->with('Brass');
		$this->soundFonts->method('list')->willReturn([]);

		$response = $this->controller->deleteSoundFont('Brass');

		$this->assertSame(['soundfonts' => []], $response->getData());
	}

	public function testKeepsASoundFontASoundPlays(): void {
		$this->settings->method('sound')->willReturn(['sounds' => [], 'partSounds' => [['part' => 'Trumpet 3', 'soundfont' => 'Brass']]]);
		$this->soundFonts->expects($this->never())->method('delete');

		$response = $this->controller->deleteSoundFont('Brass');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame(['message' => 'The sound of Trumpet 3 plays Brass, choose another SoundFont first'], $response->getData());
	}
}
