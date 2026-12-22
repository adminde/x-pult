# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
"""The log of a job: every line goes to the management page as the progress of the job."""

from __future__ import annotations

from collections.abc import Awaitable, Callable


class Log:
    def __init__(self, progress: Callable[[str], Awaitable[None]] | None = None) -> None:
        self.lines: list[str] = []
        self._progress = progress

    async def line(self, text: str) -> None:
        self.lines.append(text)
        if self._progress is not None:
            await self._progress(text)

    @property
    def text(self) -> str:
        return "\n".join(self.lines)
