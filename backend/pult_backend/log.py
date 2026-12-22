# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
"""The log of a job: every line goes to the management page as the progress of the job."""

from __future__ import annotations

import logging
from collections.abc import Awaitable, Callable

logger = logging.getLogger(__name__)


class Log:
    def __init__(self, progress: Callable[[str], Awaitable[None]] | None = None) -> None:
        self.lines: list[str] = []
        self._progress = progress

    async def line(self, text: str) -> None:
        self.lines.append(text)
        if self._progress is None:
            return
        # The progress only shows the page how far a job is; the whole log reaches Pult when
        # the job ends, so a progress that fails, such as while Nextcloud restarts, must not
        # end the job.
        try:
            await self._progress(text)
        except Exception as exc:  # noqa: BLE001
            logger.warning("progress did not reach Pult: %s", exc)

    @property
    def text(self) -> str:
        return "\n".join(self.lines)
