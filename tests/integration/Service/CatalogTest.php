<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Integration\Service;

use OCA\XPult\Service\Catalog;
use OCA\XPult\Service\Settings;
use OCP\Files\IRootFolder;
use OCP\Server;
use PHPUnit\Framework\TestCase;

/**
 * Runs inside the instance of dev/compose.yaml against the files of dev/seed.py. The
 * settings are replaced for each test and restored afterwards.
 */
class CatalogTest extends TestCase {
	private Settings $settings;
	private Catalog $catalog;
	private IRootFolder $rootFolder;
	/** @var array{list<string>, list<string>, list<array{fileId: int, name: string}>} */
	private array $saved;
	private int $percussionId;
	private int $conductorId;

	protected function setUp(): void {
		parent::setUp();
		$this->settings = Server::get(Settings::class);
		$this->catalog = Server::get(Catalog::class);
		$this->rootFolder = Server::get(IRootFolder::class);
		$this->saved = [$this->settings->readGroups(), $this->settings->readUsers(), $this->settings->sections()];

		$admin = $this->rootFolder->getUserFolder('admin');
		$this->percussionId = $admin->get('Sections/Percussion')->getId();
		$this->conductorId = $admin->get('Sections/Conductor')->getId();
		$this->settings->save(['members'], [], [
			['fileId' => $this->percussionId, 'name' => 'Percussion'],
			['fileId' => $this->conductorId, 'name' => 'Conductor'],
		]);
	}

	protected function tearDown(): void {
		$this->settings->save(...$this->saved);
		parent::tearDown();
	}

	public function testMember2SeesPercussionUnderRenamedPath(): void {
		$this->assertSame([['id' => $this->percussionId, 'name' => 'Percussion']], $this->catalog->sections('member2'));

		$pieces = $this->catalog->pieces('member2', $this->percussionId);

		$this->assertSame(['March', 'Polka'], array_column($pieces, 'name'));
		foreach ($pieces as $piece) {
			foreach ($piece['files'] as $file) {
				$this->assertStringStartsWith('/My drums/', $file['path']);
			}
		}
	}

	public function testRenamedSectionFolderStillResolves(): void {
		$admin = $this->rootFolder->getUserFolder('admin');
		$folder = $admin->get('Sections/Conductor');
		$folder->move($admin->getPath() . '/Sections/Conductor renamed');
		try {
			$this->assertSame([['id' => $this->conductorId, 'name' => 'Conductor']], $this->catalog->sections('conductor'));
			$this->assertSame(['March', 'Overture'], array_column($this->catalog->pieces('conductor', $this->conductorId), 'name'));
		} finally {
			$admin->get('Sections/Conductor renamed')->move($admin->getPath() . '/Sections/Conductor');
		}
	}
}
