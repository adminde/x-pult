<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Db;

use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * A job a manager started: what to do with which piece of which current folder, and how far
 * the container got with it.
 *
 * @method int getWorkspace()
 * @method void setWorkspace(int $workspace)
 * @method ?int getPiece()
 * @method void setPiece(?int $piece)
 * @method string getAction()
 * @method void setAction(string $action)
 * @method string getMode()
 * @method void setMode(string $mode)
 * @method string getState()
 * @method void setState(string $state)
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method int getCreated()
 * @method void setCreated(int $created)
 * @method ?int getStarted()
 * @method void setStarted(?int $started)
 * @method ?int getFinished()
 * @method void setFinished(?int $finished)
 * @method ?string getProgress()
 * @method void setProgress(?string $progress)
 * @method ?string getLog()
 * @method void setLog(?string $log)
 * @method ?string getResult()
 * @method void setResult(?string $result)
 * @method ?int getPreviewId()
 * @method void setPreviewId(?int $previewId)
 *
 * The id stays unset until the job is inserted: QBMapper::insert takes the id the database
 * gives only for an entity without one.
 * @psalm-suppress PropertyNotSetInConstructor
 */
class Job extends Entity {
	public const BUILD = 'build';
	public const DISTRIBUTE = 'distribute';
	public const ARCHIVE = 'archive';
	public const CHECK = 'check';
	public const ACTIONS = [self::BUILD, self::DISTRIBUTE, self::ARCHIVE, self::CHECK];

	// Distribute and archive start as a preview: the plan, nothing changed. A manager
	// confirms a preview without problems, which starts the run.
	public const PREVIEW = 'preview';
	public const RUN = 'run';

	public const QUEUED = 'queued';
	public const RUNNING = 'running';
	public const DONE = 'done';
	public const FAILED = 'failed';
	public const CANCELLED = 'cancelled';

	protected int $workspace = 0;
	protected ?int $piece = null;
	protected string $action = '';
	protected string $mode = '';
	protected string $state = '';
	protected string $userId = '';
	protected int $created = 0;
	protected ?int $started = null;
	protected ?int $finished = null;
	protected ?string $progress = null;
	protected ?string $log = null;
	protected ?string $result = null;
	protected ?int $previewId = null;

	public function __construct() {
		$this->addType('workspace', Types::BIGINT);
		$this->addType('piece', Types::BIGINT);
		$this->addType('created', Types::BIGINT);
		$this->addType('started', Types::BIGINT);
		$this->addType('finished', Types::BIGINT);
		$this->addType('previewId', Types::BIGINT);
	}

	/**
	 * The result as the container sent it, null before the job ended or without one.
	 *
	 * @return ?array<string, mixed>
	 */
	public function resultData(): ?array {
		$result = $this->getResult();
		if ($result === null) {
			return null;
		}
		$data = json_decode($result, true);
		return is_array($data) ? $data : null;
	}

	/**
	 * Whether the result names problems, as every plan and check of X-Satz does.
	 */
	public function hasProblems(): bool {
		$result = $this->resultData() ?? [];
		if (($result['problems'] ?? []) !== []) {
			return true;
		}
		foreach ((array)($result['pieces'] ?? []) as $piece) {
			if (is_array($piece) && ($piece['problems'] ?? []) !== []) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function toArray(): array {
		return [
			'id' => $this->getId(),
			'workspace' => $this->getWorkspace(),
			'piece' => $this->getPiece(),
			'action' => $this->getAction(),
			'mode' => $this->getMode(),
			'state' => $this->getState(),
			'user' => $this->getUserId(),
			'created' => $this->getCreated(),
			'started' => $this->getStarted(),
			'finished' => $this->getFinished(),
			'progress' => $this->getProgress(),
			'log' => $this->getLog(),
			'result' => $this->resultData(),
			'previewId' => $this->getPreviewId(),
		];
	}
}
