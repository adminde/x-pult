<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Integration\Service;

use OCA\XPult\Db\Job;
use OCA\XPult\Db\JobMapper;
use OCA\XPult\Service\Jobs;
use OCA\XPult\Service\SoundFonts;
use OCA\XPult\Service\ThemeFiles;
use OCP\Files\IRootFolder;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Server;
use PHPUnit\Framework\TestCase;

/**
 * Jobs against the database and the seeded folders of dev/seed.py: the manager manages the
 * current folder Current with the piece Etude, whose sections lie in the admin's Desks.
 *
 * Every test runs in a transaction that it rolls back. A container that runs next to the tests
 * would otherwise claim their jobs before they do.
 */
class JobsTest extends TestCase {
	private Jobs $jobs;
	private JobMapper $mapper;
	private IUser $manager;
	private int $current;
	private int $piece;
	private IDBConnection $db;
	private string $png = "\x89PNG\r\n\x1a\n fake";

	protected function setUp(): void {
		parent::setUp();
		$this->jobs = Server::get(Jobs::class);
		$this->mapper = Server::get(JobMapper::class);
		$manager = Server::get(IUserManager::class)->get('manager');
		$this->assertNotNull($manager);
		$this->manager = $manager;
		$admin = Server::get(IRootFolder::class)->getUserFolder('admin');
		$this->current = $admin->get('Current')->getId();
		$this->piece = $admin->get('Current/Etude')->getId();
		// Outside the transaction: a rollback would forget the file but leave it on the disk.
		Server::get(ThemeFiles::class)->put($this->current, 'logo', 'Band.png', $this->png);
		$this->db = Server::get(IDBConnection::class);
		$this->db->beginTransaction();
		$this->mapper->deleteOf($this->current);
	}

	protected function tearDown(): void {
		$this->db->rollBack();
		// Only the file: IAppData keeps the folder in its cache for the next test of the run.
		Server::get(ThemeFiles::class)->delete($this->current, 'logo');
		parent::tearDown();
	}

	public function testAStartedJobHasAnIdAndTheContainerClaimsItWithTheManagersPaths(): void {
		$job = $this->jobs->start($this->manager, $this->current, Job::BUILD, $this->piece);
		$this->assertGreaterThan(0, $job->getId());

		$claimed = $this->jobs->claim();

		$this->assertNotNull($claimed);
		$this->assertSame([$job->getId(), 'manager', '/Current', '/Current/Etude'],
			[$claimed['id'], $claimed['user'], $claimed['workspace'], $claimed['piece']]);
		$this->assertEquals((object)['Front desk' => '/Desks/Front desk', 'Score desk' => '/Desks/Score desk'], $claimed['sections']);
		$this->assertSame(Job::RUNNING, $this->mapper->byId($job->getId())?->getState());
		$this->assertNull($this->jobs->claim());
	}

	public function testOnlyAWaitingJobIsCancelledInTheDatabase(): void {
		$waiting = $this->jobs->start($this->manager, $this->current, Job::BUILD, $this->piece);
		$this->assertTrue($this->mapper->cancel($waiting->getId(), 1));
		$this->assertSame(Job::CANCELLED, $this->mapper->byId($waiting->getId())?->getState());

		$claimed = $this->jobs->start($this->manager, $this->current, Job::BUILD, $this->piece);
		$this->assertNotNull($this->jobs->claim());
		$this->assertFalse($this->mapper->cancel($claimed->getId(), 1));
		$this->assertSame(Job::RUNNING, $this->mapper->byId($claimed->getId())?->getState());
	}

	public function testAPreviewKnowsWhetherARunWasStartedFromIt(): void {
		$preview = $this->jobs->start($this->manager, $this->current, Job::DISTRIBUTE, $this->piece);
		$this->assertFalse($this->mapper->hasRunOf($preview->getId()));

		$this->jobs->claim();
		$this->jobs->finish($preview->getId(), Job::DONE, '', ['operations' => [], 'problems' => []]);
		$this->jobs->confirm($this->manager, $preview->getId());

		$this->assertTrue($this->mapper->hasRunOf($preview->getId()));
	}

	public function testTheLogoComesWithTheJob(): void {
		$this->jobs->start($this->manager, $this->current, Job::BUILD, $this->piece);

		$claimed = $this->jobs->claim();

		$this->assertSame(['logo' => ['name' => 'logo.png', 'data' => base64_encode($this->png)], 'cover' => null],
			$claimed['pictures'] ?? null);
	}

	public function testTheUploadedSoundFontsComeWithTheJob(): void {
		$soundFonts = Server::get(SoundFonts::class);
		$stream = fopen('php://memory', 'r+');
		fwrite($stream, "RIFF\x04\x00\x00\x00sfbk");
		rewind($stream);
		$soundFonts->add('Integration test font.sf2', $stream);
		try {
			$this->jobs->start($this->manager, $this->current, Job::BUILD, $this->piece);

			$claimed = $this->jobs->claim();

			$fonts = array_column($claimed['soundfonts'] ?? [], null, 'name');
			$this->assertSame(['Integration test font', 'Integration test font.sf2', 12],
				[$fonts['Integration test font']['name'], $fonts['Integration test font']['file'], $fonts['Integration test font']['size']]);
		} finally {
			$soundFonts->delete('Integration test font');
		}
	}

	public function testARunCarriesThePreviewItWasConfirmedFrom(): void {
		$preview = $this->jobs->start($this->manager, $this->current, Job::DISTRIBUTE, $this->piece);
		$this->jobs->claim();
		$this->jobs->finish($preview->getId(), Job::DONE, 'planned', ['piece' => 'Etude', 'operations' => [], 'problems' => []]);

		$run = $this->jobs->confirm($this->manager, $preview->getId());
		$claimed = $this->jobs->claim();

		$this->assertSame([$run->getId(), Job::RUN, ['piece' => 'Etude', 'operations' => [], 'problems' => []]],
			[$claimed['id'] ?? null, $claimed['mode'] ?? null, $claimed['preview'] ?? null]);
	}
}
