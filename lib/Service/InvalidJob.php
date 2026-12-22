<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Service;

/**
 * A job that cannot start or change as asked. The message is translated, so the management
 * page shows it as it is.
 */
class InvalidJob extends \InvalidArgumentException {
}
