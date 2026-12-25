<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * The jobs the managers start and the container works through: build, distribute, archive
 * and check, with their state, log and result.
 */
class Version1200Date20261222000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if ($schema->hasTable('pult_jobs')) {
			return null;
		}
		$table = $schema->createTable('pult_jobs');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$table->addColumn('workspace', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('piece', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
		$table->addColumn('action', Types::STRING, ['notnull' => true, 'length' => 16]);
		$table->addColumn('mode', Types::STRING, ['notnull' => true, 'length' => 16]);
		$table->addColumn('state', Types::STRING, ['notnull' => true, 'length' => 16]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('created', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('started', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
		$table->addColumn('finished', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
		$table->addColumn('progress', Types::TEXT, ['notnull' => false]);
		$table->addColumn('log', Types::TEXT, ['notnull' => false]);
		$table->addColumn('result', Types::TEXT, ['notnull' => false]);
		$table->addColumn('preview_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['state'], 'pult_jobs_state');
		$table->addIndex(['workspace'], 'pult_jobs_workspace');
		return $schema;
	}
}
