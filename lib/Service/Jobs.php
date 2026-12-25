<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Service;

use OCA\XPult\AppInfo\Application;
use OCA\XPult\Db\Job;
use OCA\XPult\Db\JobMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * The jobs of the managers and the queue the container works through, one job at a time.
 *
 * Pult keeps the queue, so the management page shows it while the container is down, and
 * the container asks for the next job instead of being sent one. A distribution or an archive
 * starts as a preview; only a preview without problems can be confirmed, and the run that
 * follows compares its plan with the preview's before it changes anything.
 */
class Jobs {
	// The container asks for work every few seconds and reports every ten seconds during a
	// job. After this long without either it counts as down: some steps of a build, such as
	// reading a large logo, keep it from reporting for a quarter of a minute, and longer on
	// a slow server.
	public const BACKEND_TIMEOUT = 90;
	private const SEEN_KEY = 'backend_seen';
	private const MUSICXML = ['musicxml', 'xml', 'mxl'];

	public function __construct(
		private JobMapper $mapper,
		private JobPayload $payload,
		private Access $access,
		private Workspaces $workspaces,
		private IRootFolder $rootFolder,
		private IAppConfig $appConfig,
		private IUserManager $userManager,
		private ITimeFactory $time,
		private IL10N $l,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @throws InvalidJob
	 */
	public function start(IUser $user, int $workspace, string $action, ?int $piece): Job {
		if (!$this->access->canManage($user, $workspace)) {
			throw new InvalidJob($this->l->t('You may not manage this folder'));
		}
		if (!in_array($action, Job::ACTIONS, true)) {
			throw new InvalidJob($this->l->t('Unknown job'));
		}
		if ($action === Job::CHECK) {
			$piece = null;
		} elseif ($piece === null || !$this->isPieceOf($user, $piece, $workspace)) {
			throw new InvalidJob($this->l->t('The piece is no folder of the current folder'));
		}
		foreach ($this->mapper->active($workspace) as $active) {
			if ($active->getAction() === $action && $active->getPiece() === $piece) {
				throw new InvalidJob($this->l->t('This job is waiting or running already'));
			}
		}
		$job = new Job();
		$job->setWorkspace($workspace);
		$job->setPiece($piece);
		$job->setAction($action);
		$job->setMode(in_array($action, [Job::DISTRIBUTE, Job::ARCHIVE], true) ? Job::PREVIEW : Job::RUN);
		$job->setUserId($user->getUID());
		// Refused now rather than in the queue: a folder the manager cannot see stops the job
		// before anybody waits for it.
		$this->payload->of($job);
		return $this->queue($job);
	}

	/**
	 * Starts the run of a preview without problems.
	 *
	 * @throws InvalidJob
	 */
	public function confirm(IUser $user, int $previewId): Job {
		$preview = $this->mapper->byId($previewId);
		if ($preview === null || !$this->access->canManage($user, $preview->getWorkspace())) {
			throw new InvalidJob($this->l->t('The preview was not found'));
		}
		if ($preview->getMode() !== Job::PREVIEW || $preview->getState() !== Job::DONE || $preview->hasProblems()) {
			throw new InvalidJob($this->l->t('Only a finished preview without problems can be confirmed'));
		}
		if ($this->mapper->hasRunOf($previewId)) {
			throw new InvalidJob($this->l->t('This preview was confirmed already, start a new preview'));
		}
		foreach ($this->mapper->active($preview->getWorkspace()) as $active) {
			if ($active->getAction() === $preview->getAction() && $active->getPiece() === $preview->getPiece()) {
				throw new InvalidJob($this->l->t('This job is waiting or running already'));
			}
		}
		$job = new Job();
		$job->setWorkspace($preview->getWorkspace());
		$job->setPiece($preview->getPiece());
		$job->setAction($preview->getAction());
		$job->setMode(Job::RUN);
		$job->setUserId($user->getUID());
		$job->setPreviewId($preview->getId());
		$this->payload->of($job, $preview);
		return $this->queue($job);
	}

	/**
	 * @throws InvalidJob
	 */
	public function cancel(IUser $user, int $id): void {
		$job = $this->mapper->byId($id);
		if ($job === null || !$this->access->canManage($user, $job->getWorkspace())) {
			throw new InvalidJob($this->l->t('The job was not found'));
		}
		// Guarded in the database as well, since the container may claim the job meanwhile.
		if ($job->getState() !== Job::QUEUED || !$this->mapper->cancel($id, $this->time->getTime())) {
			throw new InvalidJob($this->l->t('Only a waiting job can be cancelled'));
		}
	}

	/**
	 * The next job for the container with what it needs, or null when there is none. A job
	 * whose folders are gone since it was queued, whose manager may no longer manage its
	 * folder or that cannot be prepared ends as failed and the next one is taken.
	 *
	 * The container claims only when it has no job, so a job still running then is one whose
	 * end never reached Pult; it ends as failed rather than locking its piece.
	 *
	 * @return ?array<string, mixed>
	 */
	public function claim(): ?array {
		$this->seen();
		$this->endRunning($this->l->t('The container did not report the end of the job'));
		while (true) {
			$next = $this->mapper->queued(1)[0] ?? null;
			if ($next === null) {
				return null;
			}
			if (!$this->mapper->claim($next->getId(), $this->time->getTime())) {
				continue;
			}
			$user = $this->userManager->get($next->getUserId());
			if ($user === null || !$this->access->canManage($user, $next->getWorkspace())) {
				$this->finish($next->getId(), Job::FAILED, $this->l->t('%s may no longer manage this folder', [$next->getUserId()]), null);
				continue;
			}
			$previewId = $next->getPreviewId();
			$preview = $previewId !== null ? $this->mapper->byId($previewId) : null;
			try {
				return $this->payload->of($next, $preview);
			} catch (InvalidJob $e) {
				$this->finish($next->getId(), Job::FAILED, $e->getMessage(), null);
			} catch (\Throwable $e) {
				$this->logger->error('Pult could not prepare job ' . $next->getId(), ['exception' => $e]);
				$this->finish($next->getId(), Job::FAILED, $this->l->t('The job could not be prepared: %s', [$e->getMessage()]), null);
			}
		}
	}

	/**
	 * @throws InvalidJob
	 */
	public function progress(int $id, string $text): void {
		$job = $this->running($id);
		$job->setProgress(mb_substr($text, 0, 1000));
		$this->mapper->update($job);
	}

	/**
	 * @param ?array<string, mixed> $result
	 * @throws InvalidJob
	 */
	public function finish(int $id, string $state, string $log, ?array $result): void {
		if (!in_array($state, [Job::DONE, Job::FAILED], true)) {
			throw new InvalidJob($this->l->t('A job ends as done or failed'));
		}
		$job = $this->running($id);
		$job->setState($state);
		$job->setLog($log);
		$job->setResult($result === null ? null : json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
		$job->setFinished($this->time->getTime());
		$job->setProgress(null);
		$this->mapper->update($job);
	}

	/**
	 * Ends the jobs a container left running when it stopped, called when it starts again.
	 */
	public function reset(): void {
		$this->seen();
		$this->endRunning($this->l->t('The container restarted during the job'));
	}

	private function endRunning(string $reason): void {
		foreach ($this->mapper->running() as $job) {
			$job->setState(Job::FAILED);
			$job->setLog(trim(($job->getLog() ?? '') . "\n" . $reason));
			$job->setFinished($this->time->getTime());
			$job->setProgress(null);
			$this->mapper->update($job);
		}
	}

	/**
	 * The container works on a job, during which it does not ask for the next one.
	 */
	public function alive(): void {
		$this->seen();
	}

	public function backendRunning(): bool {
		$seen = $this->appConfig->getValueInt(Application::APP_ID, self::SEEN_KEY, 0, lazy: true);
		return $this->time->getTime() - $seen <= self::BACKEND_TIMEOUT;
	}

	public function forget(int $workspace): void {
		$this->mapper->deleteOf($workspace);
	}

	/**
	 * What the management page shows: the pieces with their state, the waiting and running
	 * jobs, the last jobs and whether the container runs.
	 *
	 * @return array<string, mixed>
	 */
	public function overview(IUser $user, int $workspace): array {
		return [
			'pieces' => $this->pieces($user, $workspace),
			'active' => array_map(fn (Job $job) => $job->toArray(), $this->mapper->active($workspace)),
			'recent' => array_map(fn (Job $job) => $job->toArray(), $this->mapper->recent($workspace, 20)),
			'backendRunning' => $this->backendRunning(),
		];
	}

	/**
	 * The folders of the current folder as pieces, with a state from their files and from the
	 * last distributions and checks:
	 * unbuilt without a PDF, outdated when the MusicXML is newer than a PDF, problems when the
	 * last preview or check since the newest file had problems, distributed when a run ended
	 * after the newest file, built otherwise.
	 *
	 * @return list<array{id: int, name: string, musicxml: bool, state: string}>
	 */
	public function pieces(IUser $user, int $workspace): array {
		$folder = $this->rootFolder->getUserFolder($user->getUID())->getFirstNodeById($workspace);
		if (!$folder instanceof Folder) {
			return [];
		}
		$names = $this->workspaces->get($workspace)['names'];
		$ended = $this->mapper->ended($workspace);
		$pieces = [];
		foreach ($folder->getDirectoryListing() as $node) {
			if (!$node instanceof Folder || str_starts_with($node->getName(), '.')) {
				continue;
			}
			$files = $this->files($node, $names['musicxmlPath'], $names['pdfPath'], $names['audioPath']);
			$pieces[] = [
				'id' => $node->getId(),
				'name' => $node->getName(),
				'musicxml' => $files['musicxml'] !== null,
				'state' => $this->state($node, $files, $ended),
			];
		}
		usort($pieces, fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));
		return $pieces;
	}

	/**
	 * @param array{musicxml: ?int, oldestPdf: ?int, newest: ?int} $files modification times
	 * @param list<Job> $ended newest first
	 */
	private function state(Folder $piece, array $files, array $ended): string {
		if ($files['oldestPdf'] === null) {
			return 'unbuilt';
		}
		if ($files['musicxml'] !== null && $files['musicxml'] > $files['oldestPdf']) {
			return 'outdated';
		}
		$newest = (int)$files['newest'];
		foreach ($ended as $job) {
			if ((int)$job->getFinished() < $newest) {
				break;
			}
			$mine = $job->getPiece() === $piece->getId();
			if ($mine && $job->getMode() === Job::RUN && $job->getState() === Job::DONE) {
				return 'distributed';
			}
			if (($mine || $job->getAction() === Job::CHECK) && $job->getState() === Job::DONE && $this->problemsFor($job, $piece)) {
				return 'problems';
			}
		}
		return 'built';
	}

	private function problemsFor(Job $job, Folder $piece): bool {
		if ($job->getAction() !== Job::CHECK) {
			return $job->hasProblems();
		}
		foreach ((array)(($job->resultData() ?? [])['pieces'] ?? []) as $checked) {
			if (is_array($checked) && basename((string)($checked['folder'] ?? '')) === $piece->getName() && ($checked['problems'] ?? []) !== []) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The modification times of the MusicXML named after the piece, of its oldest PDF and of
	 * its newest PDF, MP3 or MIDI, in the folders for PDFs and audio the settings name.
	 *
	 * @return array{musicxml: ?int, oldestPdf: ?int, newest: ?int}
	 */
	private function files(Folder $piece, string $musicxmlPath, string $pdfPath, string $audioPath): array {
		$result = ['musicxml' => null, 'oldestPdf' => null, 'newest' => null];
		// The folder for MusicXML first, then the folder of the piece, where pieces lie from
		// before the folder was set, as the container looks for them.
		foreach (array_unique([$musicxmlPath, '']) as $path) {
			$folder = $path === '' ? $piece : ($piece->nodeExists($path) ? $piece->get($path) : null);
			if (!$folder instanceof Folder || $result['musicxml'] !== null) {
				continue;
			}
			foreach ($folder->getDirectoryListing() as $node) {
				$info = pathinfo($node->getName());
				if ($node instanceof File && $info['filename'] === $piece->getName() && in_array(strtolower($info['extension'] ?? ''), self::MUSICXML, true)) {
					$result['musicxml'] = $node->getMTime();
				}
			}
		}
		foreach (array_unique([$pdfPath, $audioPath]) as $path) {
			$folder = $path === '' ? $piece : ($piece->nodeExists($path) ? $piece->get($path) : null);
			if (!$folder instanceof Folder) {
				continue;
			}
			foreach ($folder->getDirectoryListing() as $node) {
				$extension = strtolower(pathinfo($node->getName(), PATHINFO_EXTENSION));
				if (!$node instanceof File || !in_array($extension, ['pdf', 'mp3', 'mid'], true)) {
					continue;
				}
				$time = $node->getMTime();
				$result['newest'] = max($result['newest'] ?? 0, $time);
				if ($extension === 'pdf' && $path === $pdfPath) {
					$result['oldestPdf'] = min($result['oldestPdf'] ?? PHP_INT_MAX, $time);
				}
			}
		}
		return $result;
	}

	private function isPieceOf(IUser $user, int $piece, int $workspace): bool {
		$node = $this->rootFolder->getUserFolder($user->getUID())->getFirstNodeById($piece);
		return $node instanceof Folder && $node->getParent()->getId() === $workspace;
	}

	/**
	 * @throws InvalidJob
	 */
	private function running(int $id): Job {
		$job = $this->mapper->byId($id);
		if ($job === null || $job->getState() !== Job::RUNNING) {
			throw new InvalidJob($this->l->t('The job is not running'));
		}
		return $job;
	}

	private function queue(Job $job): Job {
		$job->setState(Job::QUEUED);
		$job->setCreated($this->time->getTime());
		return $this->mapper->insert($job);
	}

	/**
	 * Notes that the container called. Written at most every ten seconds, the key
	 * lazy, so that its polls cost the other requests nothing.
	 */
	private function seen(): void {
		$now = $this->time->getTime();
		if ($now - $this->appConfig->getValueInt(Application::APP_ID, self::SEEN_KEY, 0, lazy: true) >= 10) {
			$this->appConfig->setValueInt(Application::APP_ID, self::SEEN_KEY, $now, lazy: true);
		}
	}
}
