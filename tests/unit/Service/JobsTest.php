<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Tests\Unit\Service;

use OCA\XPult\Db\Job;
use OCA\XPult\Db\JobMapper;
use OCA\XPult\Service\Access;
use OCA\XPult\Service\InvalidJob;
use OCA\XPult\Service\JobPayload;
use OCA\XPult\Service\Jobs;
use OCA\XPult\Service\Workspaces;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class JobsTest extends TestCase {
	private const NOW = 1_800_000_000;

	private JobMapper&MockObject $mapper;
	private JobPayload&MockObject $payload;
	private Access&MockObject $access;
	private Workspaces&MockObject $workspaces;
	private IRootFolder&MockObject $rootFolder;
	private IAppConfig&MockObject $appConfig;
	private Folder&MockObject $userFolder;
	private IUserManager&MockObject $userManager;
	private Jobs $jobs;
	private IUser $user;

	protected function setUp(): void {
		parent::setUp();
		$this->mapper = $this->createMock(JobMapper::class);
		$this->payload = $this->createMock(JobPayload::class);
		$this->access = $this->createMock(Access::class);
		$this->workspaces = $this->createMock(Workspaces::class);
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, array $parameters = []) => vsprintf($text, $parameters));
		// Nextcloud 36 declares getUserFolder() to return IUserFolder, which 35 does not have.
		$this->userFolder = $this->createMock(interface_exists('OCP\\Files\\IUserFolder') ? 'OCP\\Files\\IUserFolder' : Folder::class);
		$this->rootFolder->method('getUserFolder')->willReturn($this->userFolder);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('manager1');
		$this->user = $user;
		$this->mapper->method('insert')->willReturnArgument(0);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->userManager->method('get')->willReturnCallback(fn (string $uid) => $uid === 'manager1' ? $user : null);
		$this->jobs = new Jobs($this->mapper, $this->payload, $this->access, $this->workspaces, $this->rootFolder, $this->appConfig,
			$this->userManager, $time, $l10n, $this->createMock(LoggerInterface::class));
	}

	private function job(int $id, string $action, string $mode, string $state, ?int $piece = 5, ?array $result = null, int $finished = self::NOW): Job {
		$job = new Job();
		$job->setId($id);
		$job->setWorkspace(41);
		$job->setPiece($piece);
		$job->setAction($action);
		$job->setMode($mode);
		$job->setState($state);
		$job->setUserId('manager1');
		$job->setFinished($finished);
		if ($result !== null) {
			$job->setResult(json_encode($result));
		}
		return $job;
	}

	private function pieceInWorkspace(int $piece = 5, int $workspace = 41): void {
		$parent = $this->createMock(Folder::class);
		$parent->method('getId')->willReturn($workspace);
		$folder = $this->createMock(Folder::class);
		$folder->method('getParent')->willReturn($parent);
		$this->userFolder->method('getFirstNodeById')->willReturnMap([[$piece, $folder]]);
	}

	public function testABuildIsQueuedAsRunAndADistributionAsPreview(): void {
		$this->access->method('canManage')->willReturn(true);
		$this->pieceInWorkspace();
		$this->mapper->method('active')->willReturn([]);

		$build = $this->jobs->start($this->user, 41, Job::BUILD, 5);
		$distribution = $this->jobs->start($this->user, 41, Job::DISTRIBUTE, 5);

		$this->assertSame([Job::RUN, Job::QUEUED, 'manager1', self::NOW], [$build->getMode(), $build->getState(), $build->getUserId(), $build->getCreated()]);
		$this->assertSame(Job::PREVIEW, $distribution->getMode());
	}

	public function testStartRefusesAFolderTheUserDoesNotManage(): void {
		$this->access->method('canManage')->willReturn(false);
		$this->mapper->expects($this->never())->method('insert');

		$this->expectException(InvalidJob::class);
		$this->jobs->start($this->user, 41, Job::BUILD, 5);
	}

	public function testStartRefusesAPieceOutsideTheCurrentFolder(): void {
		$this->access->method('canManage')->willReturn(true);
		$this->pieceInWorkspace(5, 99);
		$this->mapper->expects($this->never())->method('insert');

		$this->expectExceptionMessage('The piece is no folder of the current folder');
		$this->jobs->start($this->user, 41, Job::BUILD, 5);
	}

	public function testStartRefusesTheSameJobTwice(): void {
		$this->access->method('canManage')->willReturn(true);
		$this->pieceInWorkspace();
		$this->mapper->method('active')->willReturn([$this->job(1, Job::BUILD, Job::RUN, Job::RUNNING)]);
		$this->mapper->expects($this->never())->method('insert');

		$this->expectExceptionMessage('This job is waiting or running already');
		$this->jobs->start($this->user, 41, Job::BUILD, 5);
	}

	public function testStartRefusesWhatThePayloadCannotFind(): void {
		$this->access->method('canManage')->willReturn(true);
		$this->pieceInWorkspace();
		$this->mapper->method('active')->willReturn([]);
		$this->payload->method('of')->willThrowException(new InvalidJob('The folder of the section Flutes is not in your files'));
		$this->mapper->expects($this->never())->method('insert');

		$this->expectExceptionMessage('Flutes');
		$this->jobs->start($this->user, 41, Job::DISTRIBUTE, 5);
	}

	public function testOnlyAPreviewWithoutProblemsCanBeConfirmed(): void {
		$this->access->method('canManage')->willReturn(true);
		$this->mapper->method('active')->willReturn([]);
		$this->mapper->method('byId')->willReturnMap([
			[1, $this->job(1, Job::DISTRIBUTE, Job::PREVIEW, Job::DONE, 5, ['problems' => ['Trombone has no section']])],
			[2, $this->job(2, Job::DISTRIBUTE, Job::PREVIEW, Job::DONE, 5, ['problems' => []])],
		]);

		$run = $this->jobs->confirm($this->user, 2);
		$this->assertSame([Job::RUN, 2, Job::DISTRIBUTE, 5], [$run->getMode(), $run->getPreviewId(), $run->getAction(), $run->getPiece()]);
		$this->expectExceptionMessage('Only a finished preview without problems can be confirmed');
		$this->jobs->confirm($this->user, 1);
	}

	public function testOnlyAWaitingJobCanBeCancelled(): void {
		$this->access->method('canManage')->willReturn(true);
		$waiting = $this->job(1, Job::BUILD, Job::RUN, Job::QUEUED);
		$this->mapper->method('byId')->willReturnMap([[1, $waiting], [2, $this->job(2, Job::BUILD, Job::RUN, Job::RUNNING)]]);

		$this->mapper->expects($this->once())->method('cancel')->with(1, self::NOW)->willReturn(true);

		$this->jobs->cancel($this->user, 1);
		$this->expectExceptionMessage('Only a waiting job can be cancelled');
		$this->jobs->cancel($this->user, 2);
	}

	public function testACancelLosesToAClaimThatCameFirst(): void {
		$this->access->method('canManage')->willReturn(true);
		$this->mapper->method('byId')->willReturn($this->job(1, Job::BUILD, Job::RUN, Job::QUEUED));
		// The container claimed the job between the read and the update.
		$this->mapper->method('cancel')->willReturn(false);

		$this->expectExceptionMessage('Only a waiting job can be cancelled');
		$this->jobs->cancel($this->user, 1);
	}

	public function testAPreviewIsConfirmedOnlyOnce(): void {
		$this->access->method('canManage')->willReturn(true);
		$this->mapper->method('active')->willReturn([]);
		$this->mapper->method('byId')->willReturn($this->job(2, Job::DISTRIBUTE, Job::PREVIEW, Job::DONE, 5, ['problems' => []]));
		$this->mapper->method('hasRunOf')->with(2)->willReturn(true);
		$this->mapper->expects($this->never())->method('insert');

		$this->expectExceptionMessage('This preview was confirmed already, start a new preview');
		$this->jobs->confirm($this->user, 2);
	}

	public function testAClaimSkipsAJobAnotherClaimTookFirst(): void {
		$this->access->method('canManage')->willReturn(true);
		$first = $this->job(1, Job::BUILD, Job::RUN, Job::QUEUED);
		$second = $this->job(2, Job::BUILD, Job::RUN, Job::QUEUED);
		$this->mapper->method('queued')->willReturnOnConsecutiveCalls([$first], [$second]);
		$this->mapper->method('claim')->willReturnMap([[1, self::NOW, false], [2, self::NOW, true]]);
		$this->payload->method('of')->willReturnCallback(fn (Job $job) => ['id' => $job->getId()]);

		$this->assertSame(['id' => 2], $this->jobs->claim());
	}

	public function testAClaimEndsAJobWhoseFoldersAreGoneAndTakesTheNext(): void {
		$this->access->method('canManage')->willReturn(true);
		$gone = $this->job(1, Job::BUILD, Job::RUN, Job::QUEUED);
		$this->mapper->method('queued')->willReturnOnConsecutiveCalls([$gone], []);
		$this->mapper->method('claim')->willReturn(true);
		$this->payload->method('of')->willThrowException(new InvalidJob('The current folder is not in your files any more'));
		$this->mapper->method('byId')->willReturnCallback(function () use ($gone) {
			$gone->setState(Job::RUNNING);
			return $gone;
		});

		$this->assertNull($this->jobs->claim());
		$this->assertSame([Job::FAILED, 'The current folder is not in your files any more'], [$gone->getState(), $gone->getLog()]);
	}

	public function testAClaimEndsTheJobsTheContainerLeftRunning(): void {
		// The container claims only when it has no job, so a job still running is one whose
		// end never reached Pult.
		$left = $this->job(1, Job::BUILD, Job::RUN, Job::RUNNING);
		$this->mapper->method('running')->willReturn([$left]);
		$this->mapper->method('queued')->willReturn([]);

		$this->assertNull($this->jobs->claim());
		$this->assertSame([Job::FAILED, 'The container did not report the end of the job'], [$left->getState(), $left->getLog()]);
	}

	public function testAClaimEndsAJobThatCannotBePreparedAndTakesTheNext(): void {
		$broken = $this->job(1, Job::BUILD, Job::RUN, Job::QUEUED);
		$this->mapper->method('queued')->willReturnOnConsecutiveCalls([$broken], []);
		$this->mapper->method('claim')->willReturn(true);
		$this->access->method('canManage')->willReturn(true);
		$this->payload->method('of')->willThrowException(new \RuntimeException('storage not available'));
		$this->mapper->method('byId')->willReturnCallback(function () use ($broken) {
			$broken->setState(Job::RUNNING);
			return $broken;
		});

		$this->assertNull($this->jobs->claim());
		$this->assertSame([Job::FAILED, 'The job could not be prepared: storage not available'], [$broken->getState(), $broken->getLog()]);
	}

	public function testAClaimEndsAJobOfSomebodyWhoNoLongerManagesTheFolder(): void {
		$job = $this->job(1, Job::DISTRIBUTE, Job::RUN, Job::QUEUED);
		$this->mapper->method('queued')->willReturnOnConsecutiveCalls([$job], []);
		$this->mapper->method('claim')->willReturn(true);
		$this->access->method('canManage')->willReturn(false);
		$this->payload->expects($this->never())->method('of');
		$this->mapper->method('byId')->willReturnCallback(function () use ($job) {
			$job->setState(Job::RUNNING);
			return $job;
		});

		$this->assertNull($this->jobs->claim());
		$this->assertSame([Job::FAILED, 'manager1 may no longer manage this folder'], [$job->getState(), $job->getLog()]);
	}

	public function testResetEndsTheJobsAContainerLeftRunning(): void {
		$left = $this->job(1, Job::BUILD, Job::RUN, Job::RUNNING);
		$this->mapper->method('running')->willReturn([$left]);

		$this->jobs->reset();

		$this->assertSame([Job::FAILED, 'The container restarted during the job'], [$left->getState(), $left->getLog()]);
	}

	public function testTheContainerCountsAsDownAfterNinetySecondsWithoutARequest(): void {
		$this->appConfig->method('getValueInt')->willReturnOnConsecutiveCalls(self::NOW - 90, self::NOW - 91);

		$this->assertTrue($this->jobs->backendRunning());
		$this->assertFalse($this->jobs->backendRunning());
	}

	public function testAContainerThatWorksOnAJobCountsAsRunning(): void {
		$this->appConfig->method('getValueInt')->willReturn(self::NOW - 31);
		$this->appConfig->expects($this->once())->method('setValueInt')->with('pult', 'backend_seen', self::NOW);

		$this->jobs->alive();
	}

	/**
	 * @param array<string, int> $files name => modification time
	 */
	private function folder(string $name, int $id, array $files): Folder&MockObject {
		$nodes = [];
		$inner = [];
		foreach ($files as $file => $time) {
			if (str_contains($file, '/')) {
				[$folder, $file] = explode('/', $file, 2);
				$inner[$folder][$file] = $time;
				continue;
			}
			$node = $this->createMock(File::class);
			$node->method('getName')->willReturn($file);
			$node->method('getMTime')->willReturn($time);
			$nodes[] = $node;
		}
		$folder = $this->createMock(Folder::class);
		$folder->method('getName')->willReturn($name);
		$folder->method('getId')->willReturn($id);
		$folder->method('getDirectoryListing')->willReturn($nodes);
		$subfolders = [];
		foreach ($inner as $folderName => $folderFiles) {
			$subfolders[$folderName] = $this->folder($folderName, 0, $folderFiles);
		}
		$folder->method('nodeExists')->willReturnCallback(fn (string $path) => isset($subfolders[$path]));
		$folder->method('get')->willReturnCallback(fn (string $path) => $subfolders[$path]);
		return $folder;
	}

	/**
	 * @param list<Job> $ended
	 * @return array<string, string> piece => state
	 */
	private function states(array $folders, array $ended): array {
		$workspace = $this->createMock(Folder::class);
		$workspace->method('getDirectoryListing')->willReturn($folders);
		$this->userFolder->method('getFirstNodeById')->with(41)->willReturn($workspace);
		$this->workspaces->method('get')->willReturn(['names' => ['musicxmlPath' => 'Data', 'pdfPath' => '', 'audioPath' => '']]);
		$this->mapper->method('ended')->willReturn($ended);
		return array_column($this->jobs->pieces($this->user, 41), 'state', 'name');
	}

	public function testPiecesGetTheirStateFromTheirFilesAndTheLastJobs(): void {
		$t = self::NOW - 1000;
		$this->assertSame([
			'Built' => 'built',
			'Distributed' => 'distributed',
			'Empty' => 'unbuilt',
			'Outdated' => 'outdated',
			'Problems' => 'problems',
			'Stale' => 'built',
		], $this->states([
			$this->folder('Empty', 1, ['Empty.musicxml' => $t]),
			$this->folder('Outdated', 2, ['Outdated.musicxml' => $t + 10, 'Outdated.pdf' => $t]),
			$this->folder('Built', 3, ['Built.musicxml' => $t, 'Built.pdf' => $t + 10]),
			$this->folder('Distributed', 4, ['Distributed.musicxml' => $t, 'Distributed.pdf' => $t + 10]),
			$this->folder('Problems', 5, ['Problems.musicxml' => $t, 'Problems.pdf' => $t + 10]),
			// Built again after its distribution.
			$this->folder('Stale', 6, ['Stale.musicxml' => $t, 'Stale.pdf' => $t + 500]),
		], [
			$this->job(10, Job::DISTRIBUTE, Job::RUN, Job::DONE, 4, ['problems' => []], $t + 20),
			$this->job(11, Job::DISTRIBUTE, Job::PREVIEW, Job::DONE, 5, ['problems' => ['Trombone has no section']], $t + 20),
			$this->job(12, Job::DISTRIBUTE, Job::RUN, Job::DONE, 6, ['problems' => []], $t + 20),
		]));
	}

	public function testTheMusicXmlCountsInItsFolderAndInTheFolderOfThePiece(): void {
		$t = self::NOW - 1000;
		$this->assertSame(['Moved' => 'outdated', 'Old' => 'built'], $this->states([
			$this->folder('Moved', 1, ['Data/Moved.musicxml' => $t + 10, 'Moved.pdf' => $t]),
			$this->folder('Old', 2, ['Old.musicxml' => $t, 'Old.pdf' => $t + 10]),
		], []));
	}

	public function testACheckMarksThePiecesItFoundProblemsIn(): void {
		$t = self::NOW - 1000;
		$this->assertSame(['Clean' => 'built', 'Faulty' => 'problems'], $this->states([
			$this->folder('Faulty', 1, ['Faulty.pdf' => $t]),
			$this->folder('Clean', 2, ['Clean.pdf' => $t]),
		], [
			$this->job(10, Job::CHECK, Job::RUN, Job::DONE, null, ['pieces' => [
				['folder' => '/Current/Faulty', 'problems' => ['a file of the piece is misnamed']],
				['folder' => '/Current/Clean', 'problems' => []],
			]], $t + 20),
		]));
	}
}
