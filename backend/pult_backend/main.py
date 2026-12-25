# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
"""The app AppAPI starts: the lifecycle endpoints of the ExApp contract and the worker.

Nobody but AppAPI reaches the container, so it serves no routes of its own: the worker fetches
its jobs from Pult.
"""

from __future__ import annotations

import asyncio
import contextlib
from collections.abc import AsyncIterator

from fastapi import FastAPI
from nc_py_api import AsyncNextcloudApp
from nc_py_api.ex_app import run_app, set_handlers

from .worker import work


async def enabled(enabled: bool, nc: AsyncNextcloudApp) -> str:
    return ""


@contextlib.asynccontextmanager
async def lifespan(app: FastAPI) -> AsyncIterator[None]:
    # The worker starts with the container, not with /enabled: AppAPI calls /enabled when the
    # app is enabled, not when its container restarts.
    worker = asyncio.create_task(work())
    yield
    worker.cancel()


def create_app() -> FastAPI:
    app = FastAPI(lifespan=lifespan)
    set_handlers(app, enabled, default_init=False)
    return app


def main() -> None:
    # The asyncio loop and not uvloop, which uvicorn takes when it is installed: under uvloop
    # about one build in five failed with "[Errno 9] Bad file descriptor" while MuseScore ran
    # in a thread and the worker talked to Nextcloud, and none in twenty without it.
    run_app(create_app(), log_level="info", loop="asyncio")


if __name__ == "__main__":
    main()
