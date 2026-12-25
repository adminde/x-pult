# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
"""The worker: takes the jobs that managers started in Pult and carries them out as them.

Pult keeps the queue. The worker asks for the next job every few seconds, which also tells
Pult that the container runs, and reports progress and result back. During a job, which can take
many minutes, it asks for none and tells Pult separately that the container runs.
"""

from __future__ import annotations

import asyncio
import contextlib
import logging
import tempfile
import traceback
from collections.abc import AsyncIterator, Awaitable, Callable
from pathlib import Path

from nc_py_api import AsyncNextcloudApp
from xsatz.config import Settings

from .archive import archive, check_all
from .build import build
from .distribute import distribute
from .log import Log
from .remote import BASE, Remote
from .settings import settings_of

# Pult counts the container as down 90 seconds after it last asked for a job or reported that it
# runs, so both stay well below.
POLL_SECONDS = 3
ALIVE_SECONDS = 10
# After an error in the conversation with Pult, such as while Nextcloud restarts. Right after a
# deploy AppAPI refuses the container for a few seconds, until it has enabled the app.
RETRY_SECONDS = 10
# A job whose end never reaches Pult stays running there until the container restarts.
FINISH_TRIES = 5

Action = Callable[[dict, Settings, Remote, Path, Log], Awaitable[dict]]
ACTIONS: dict[str, Action] = {"build": build, "distribute": distribute, "archive": archive, "check": check_all}

logger = logging.getLogger(__name__)


async def run(job: dict, remote: Remote, log: Log, actions: dict[str, Action] = ACTIONS) -> tuple[str, dict | None]:
    """Carries out ``job`` and returns its state and result for Pult."""
    action = actions.get(job["action"])
    if action is None:
        await log.line(f"The container cannot do {job['action']} yet")
        return "failed", None
    with tempfile.TemporaryDirectory(prefix="pult-") as work:
        try:
            settings = settings_of(job, Path(work))
            return "done", await action(job, settings, remote, Path(work), log)
        except Exception as exc:  # noqa: BLE001 - every failure of a job ends up in its log
            logger.error("job %s failed\n%s", job["id"], traceback.format_exc())
            await log.line(str(exc) or type(exc).__name__)
            return "failed", None


@contextlib.asynccontextmanager
async def reported_alive(system: AsyncNextcloudApp, every: float = ALIVE_SECONDS) -> AsyncIterator[None]:
    """Tells Pult every few seconds that the container runs, for as long as the block takes."""
    ended = asyncio.Event()

    async def report() -> None:
        while not ended.is_set():
            try:
                await asyncio.wait_for(ended.wait(), every)
            except TimeoutError:
                try:
                    await system.ocs("POST", f"{BASE}/alive")
                except Exception as exc:  # noqa: BLE001 - the next report may get through
                    logger.warning("Pult did not hear that the container runs: %s", exc)

    task = asyncio.create_task(report())
    try:
        yield
    finally:
        # Not cancelled, since a call cut off would leave the connection the worker goes on
        # using in an unknown state.
        ended.set()
        await task


async def handle(system: AsyncNextcloudApp, job: dict) -> None:
    async def progress(text: str) -> None:
        await system.ocs("POST", f"{BASE}/jobs/{job['id']}/progress", json={"text": text})

    log = Log(progress)
    try:
        nc = AsyncNextcloudApp()
        await nc.set_user(job["user"])
    except Exception as exc:  # noqa: BLE001 - the job fails, the worker goes on
        await log.line(f"The container cannot act as {job['user']}: {exc}")
        state, result = "failed", None
    else:
        state, result = await run(job, Remote(nc), log)
    await finish(system, job, state, log, result)


async def finish(system: AsyncNextcloudApp, job: dict, state: str, log: Log, result: dict | None,
                 delay: float = RETRY_SECONDS) -> None:
    """Tells Pult how ``job`` ended, again a few times when Pult does not answer."""
    for attempt in range(1, FINISH_TRIES + 1):
        try:
            await system.ocs("POST", f"{BASE}/jobs/{job['id']}/finish", json={"state": state, "log": log.text, "result": result})
            return
        except Exception as exc:  # noqa: BLE001
            logger.warning("the end of job %s did not reach Pult (%s of %s): %s", job["id"], attempt, FINISH_TRIES, exc)
            if attempt < FINISH_TRIES:
                await asyncio.sleep(delay)


async def work() -> None:
    """Asks Pult for jobs until the container stops."""
    system = AsyncNextcloudApp()
    while True:
        try:
            await system.ocs("POST", f"{BASE}/reset")
            break
        except Exception as exc:  # noqa: BLE001 - Pult may not be reachable yet
            logger.warning("Pult is not reachable yet, trying again: %s", exc)
            await asyncio.sleep(RETRY_SECONDS)
    while True:
        try:
            job = (await system.ocs("POST", f"{BASE}/claim"))["job"]
            if job is None:
                await asyncio.sleep(POLL_SECONDS)
                continue
            logger.info("job %s: %s of %s for %s", job["id"], job["action"], job.get("piece") or job["workspace"], job["user"])
            async with reported_alive(system):
                await handle(system, job)
        except Exception:  # noqa: BLE001 - the worker has to outlive any single failure
            logger.error("the worker failed, trying again", exc_info=True)
            await asyncio.sleep(RETRY_SECONDS)
