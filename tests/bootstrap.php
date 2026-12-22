<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// Three ways to run the tests, one bootstrap:
//
// 1. Inside a Nextcloud source checkout: the server's own test bootstrap boots Nextcloud.
// 2. Inside an installed Nextcloud such as the container of dev/compose.yaml, which has no
//    tests/ folder: lib/base.php boots it. This is how the "integration" suite runs, with
//    the real database and the seeded files.
// 3. Standalone, after `composer install`: only the OCP interfaces from nextcloud/ocp
//    are available, which is enough for the "unit" suite.
$serverBootstrap = __DIR__ . '/../../../tests/bootstrap.php';
$serverBase = __DIR__ . '/../../../lib/base.php';
if (file_exists($serverBootstrap)) {
	require_once $serverBootstrap;
	\OC_App::loadApp('pult');
	\OC_Hook::clear();
} elseif (file_exists($serverBase)) {
	require_once $serverBase;
	\OC_App::loadApp('pult');
} else {
	require_once __DIR__ . '/../vendor/autoload.php';
}
