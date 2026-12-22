<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<Job>
 */
class JobMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'pult_jobs', Job::class);
	}

	public function byId(int $id): ?Job {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/**
	 * The queued jobs, oldest first.
	 *
	 * @return list<Job>
	 */
	public function queued(int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('state', $qb->createNamedParameter(Job::QUEUED)))
			->orderBy('id', 'ASC')
			->setMaxResults($limit);
		return $this->findEntities($qb);
	}

	/**
	 * Marks a queued job as running. False when another claim took it first, so that no job
	 * runs twice even when two requests claim at the same time.
	 */
	public function claim(int $id, int $now): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('state', $qb->createNamedParameter(Job::RUNNING))
			->set('started', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('state', $qb->createNamedParameter(Job::QUEUED)));
		return $qb->executeStatement() === 1;
	}

	/**
	 * Cancels a job that still waits. False when the container claimed it first.
	 */
	public function cancel(int $id, int $now): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('state', $qb->createNamedParameter(Job::CANCELLED))
			->set('finished', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('state', $qb->createNamedParameter(Job::QUEUED)));
		return $qb->executeStatement() === 1;
	}

	/**
	 * Whether a run was started from the preview.
	 */
	public function hasRunOf(int $previewId): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')->from($this->getTableName())
			->where($qb->expr()->eq('preview_id', $qb->createNamedParameter($previewId, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);
		$result = $qb->executeQuery();
		$found = $result->fetchOne() !== false;
		$result->closeCursor();
		return $found;
	}

	/**
	 * The queued and running jobs of a current folder.
	 *
	 * @return list<Job>
	 */
	public function active(int $workspace): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('workspace', $qb->createNamedParameter($workspace, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->in('state', $qb->createNamedParameter([Job::QUEUED, Job::RUNNING], IQueryBuilder::PARAM_STR_ARRAY)))
			->orderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	/**
	 * The running jobs, which the container left behind when it restarted.
	 *
	 * @return list<Job>
	 */
	public function running(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('state', $qb->createNamedParameter(Job::RUNNING)));
		return $this->findEntities($qb);
	}

	/**
	 * The jobs of a current folder, newest first.
	 *
	 * @return list<Job>
	 */
	public function recent(int $workspace, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('workspace', $qb->createNamedParameter($workspace, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'DESC')
			->setMaxResults($limit);
		return $this->findEntities($qb);
	}

	/**
	 * The ended jobs of a current folder that tell the state of its pieces: the previews and
	 * runs of distributions and the checks, newest first.
	 *
	 * @return list<Job>
	 */
	public function ended(int $workspace): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('workspace', $qb->createNamedParameter($workspace, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->in('state', $qb->createNamedParameter([Job::DONE, Job::FAILED], IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($qb->expr()->in('action', $qb->createNamedParameter([Job::DISTRIBUTE, Job::CHECK], IQueryBuilder::PARAM_STR_ARRAY)))
			->orderBy('id', 'DESC')
			->setMaxResults(200);
		return $this->findEntities($qb);
	}

	public function deleteOf(int $workspace): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('workspace', $qb->createNamedParameter($workspace, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}
}
