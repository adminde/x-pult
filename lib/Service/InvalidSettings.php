<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\XPult\Service;

/**
 * A setting that X-Satz would refuse. The message is translated and names the field, so the
 * settings pages show it as it is.
 */
class InvalidSettings extends \InvalidArgumentException {
}
