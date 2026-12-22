<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\AppInfo;

use OCA\XPult\Service\Access;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\INavigationManager;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\L10N\IFactory;

class Application extends App implements IBootstrap {
	public const APP_ID = 'pult';

	public function __construct(array $urlParams = []) {
		parent::__construct(self::APP_ID, $urlParams);
	}

	public function register(IRegistrationContext $context): void {
	}

	/**
	 * The navigation entry is registered here instead of in info.xml because only readers
	 * may see it, and readers can be single people: the group limit of Nextcloud's app
	 * management knows groups only. The closure runs when the navigation is built, after
	 * login, and returning null leaves the entry out.
	 */
	public function boot(IBootContext $context): void {
		$context->injectFn(function (INavigationManager $navigation): void {
			$navigation->add(function (): ?array {
				$server = $this->getContainer();
				$user = $server->get(IUserSession::class)->getUser();
				if (!$server->get(Access::class)->canRead($user)) {
					return null;
				}
				$urlGenerator = $server->get(IURLGenerator::class);
				return [
					'id' => self::APP_ID,
					'app' => self::APP_ID,
					'order' => 10,
					'href' => $urlGenerator->linkToRoute('pult.page.index'),
					'icon' => $urlGenerator->imagePath(self::APP_ID, 'app.svg'),
					'name' => $server->get(IFactory::class)->get(self::APP_ID)->t('Pult'),
				];
			});
		});
	}
}
