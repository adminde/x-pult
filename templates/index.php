<?php
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The pieces page is a Vue app that mounts here. Util::addScript() loads js/<name>.mjs and
 * Util::addStyle() css/<name>.css, both written by the Vite build.
 */

use OCA\XPult\AppInfo\Application;

\OCP\Util::addScript(Application::APP_ID, Application::APP_ID . '-main');
\OCP\Util::addStyle(Application::APP_ID, Application::APP_ID . '-main');
?>
<div id="pult"></div>
