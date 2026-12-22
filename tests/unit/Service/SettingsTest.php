<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Unit\Service;

use OCA\XPult\Service\Settings;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

class SettingsTest extends TestCase {
	/** @var array<string, array> */
	private array $stored = [];
	private Settings $settings;

	protected function setUp(): void {
		parent::setUp();
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueArray')->willReturnCallback(fn (string $app, string $key) => $this->stored[$key] ?? []);
		$appConfig->method('setValueArray')->willReturnCallback(function (string $app, string $key, array $value): bool {
			$this->stored[$key] = $value;
			return true;
		});
		$appConfig->method('deleteKey')->willReturnCallback(function (string $app, string $key): void {
			unset($this->stored[$key]);
		});
		$this->settings = new Settings($appConfig);
	}

	public function testInstanceRoundTrips(): void {
		$this->settings->saveInstance(['members'], ['member3'], ['directors'], ['manager1'], ['softer' => 21.0]);
		$this->settings->saveCurrentFolders([41, 42]);

		$this->assertSame(['members'], $this->settings->readGroups());
		$this->assertSame(['member3'], $this->settings->readUsers());
		$this->assertSame(['directors'], $this->settings->manageGroups());
		$this->assertSame(['manager1'], $this->settings->manageUsers());
		$this->assertSame([41, 42], $this->settings->currentFolders());
		$this->assertSame(['softer' => 21.0], $this->settings->sound());
	}

	public function testNothingStoredGivesEmptyLists(): void {
		$this->assertSame([], $this->settings->manageGroups());
		$this->assertSame([], $this->settings->currentFolders());
		$this->assertSame([], $this->settings->sound());
	}

	public function testLegacySectionsAndTheirFolder(): void {
		// What step 1 stored: the section folders of the whole instance.
		$this->stored['sections'] = [['fileId' => '12', 'name' => 'Trumpet 1'], ['broken' => true]];

		$this->assertSame([['fileId' => 12, 'name' => 'Trumpet 1']], $this->settings->legacySections());

		$this->settings->saveLegacySections([], 41);
		$this->assertSame([], $this->settings->legacySections());
		$this->assertSame(41, $this->settings->legacyFolder());

		$this->settings->saveLegacySections([['fileId' => 12, 'name' => 'Trumpet 1']], null);
		$this->assertSame([['fileId' => 12, 'name' => 'Trumpet 1']], $this->settings->legacySections());
		$this->assertNull($this->settings->legacyFolder());
	}
}
