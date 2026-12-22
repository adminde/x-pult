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
use OCP\Files\IRootFolder;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Server;
use PHPUnit\Framework\TestCase;

/**
 * Jobs against the database and the seeded folders of dev/seed.py: the manager manages the
 * current folder Current with the piece Etude, whose sections lie in the admin's Sections.
 */
class JobsTest extends TestCase {
	private Jobs $jobs;
	private JobMapper $mapper;
	private IUser $manager;
	private int $current;
	private int $piece;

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
		// The tests start with an empty queue and leave one behind.
		$this->mapper->deleteOf($this->current);
	}

	protected function tearDown(): void {
		$this->mapper->deleteOf($this->current);
		parent::tearDown();
	}

	public function testAStartedJobHasAnIdAndTheContainerClaimsItWithTheManagersPaths(): void {
		$job = $this->jobs->start($this->manager, $this->current, Job::BUILD, $this->piece);
		$this->assertGreaterThan(0, $job->getId());

		$claimed = $this->jobs->claim();

		$this->assertNotNull($claimed);
		$this->assertSame([$job->getId(), 'manager', '/Current', '/Current/Etude'],
			[$claimed['id'], $claimed['user'], $claimed['workspace'], $claimed['piece']]);
		$this->assertEquals((object)['Trumpet 1' => '/Sections/Trumpet 1', 'Conductor' => '/Sections/Conductor'], $claimed['sections']);
		$this->assertSame(Job::RUNNING, $this->mapper->byId($job->getId())?->getState());
		$this->assertNull($this->jobs->claim());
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
