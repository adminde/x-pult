# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
"""The archive of a piece and the check of a whole current folder, both planned by X-Satz.

An archive deletes the copies of the piece in the sections and moves its folder into the
archive. Like a distribution its run carries out only the plan the manager confirmed.
"""

from __future__ import annotations

import asyncio
from pathlib import Path, PurePosixPath

from xsatz.archive import DELETE, REMOVE, Survey, plan, survey
from xsatz.config import Settings
from xsatz.distribute import check, collect, load_tag_sources
from xsatz.distribute import plan as plan_distribution
from xsatz.files import Entry, Listing

from .distribute import CHANGED
from .log import Log
from .remote import Remote


async def survey_of(job: dict, settings: Settings, remote: Remote, work: Path) -> Survey:
    """What the archive of the piece of ``job`` needs to know of the folders as they are now."""
    names = settings.distribute
    folder, archive = PurePosixPath(job["piece"]), PurePosixPath(job["archive"])
    sections = [PurePosixPath(section.folder) for section in names.sections]
    listing = await remote.listing([folder, *sections])
    # Of the archive only whether it and the target in it exist counts.
    known = [Entry(archive, folder=True)] if await remote.exists(archive) else []
    target = archive / folder.name
    if await remote.exists(target):
        known.append(Entry(target, folder=True))
    listing = Listing([*listing, *known])
    found = collect([folder], names, listing)
    musicxml = None
    if found.musicxml is not None:
        musicxml = work / found.musicxml.name
        await remote.download(PurePosixPath(found.musicxml), musicxml)
    titles, cover, problems = await asyncio.to_thread(load_tag_sources, names, found.outputs, musicxml)
    if found.piece:
        planned = plan_distribution(found.piece, found.outputs, found.parts, names, listing, titles, cover)
        compared = [o.source for o in planned.operations] + [o.target for o in planned.operations]
        listing = await remote.with_keys(listing, compared)
    result = survey(folder, archive, names, listing, titles, cover)
    result.problems[:0] = problems
    return result


async def carry_out(operations: list, remote: Remote, log: Log) -> None:
    for operation in operations:
        target = PurePosixPath(operation.target)
        if operation.action == DELETE:
            await remote.delete(target)
            await log.line(f"deleted: {operation.section}: {target.name}")
        elif operation.action == REMOVE:
            # Only an empty folder goes: a file that came into it after the preview stops the run.
            if await remote.nc.files.listdir(str(target)):
                raise RuntimeError(f"{target} is not empty any more, start a new preview")
            await remote.delete(target)
            await log.line(f"removed: {operation.section}: {target.name}")
        else:
            await remote.move(PurePosixPath(operation.source), target)
            await log.line(f"moved into the archive: {target}")


async def archive(job: dict, settings: Settings, remote: Remote, work: Path, log: Log) -> dict:
    result = plan(await survey_of(job, settings, remote, work))
    planned = result.to_dict()
    if job["mode"] == "preview":
        await log.line(f"Planned {len(result.operations)} steps" + (f", {len(result.problems)} problems" if result.problems else ""))
        return planned
    if result.problems or planned["operations"] != (job.get("preview") or {}).get("operations"):
        raise RuntimeError(CHANGED)
    await carry_out(result.operations, remote, log)
    return planned


async def check_all(job: dict, settings: Settings, remote: Remote, work: Path, log: Log) -> dict:
    """Checks every piece of the current folder as a distribution would, and copies nothing."""
    names = settings.distribute
    folder = PurePosixPath(job["workspace"])
    sections = [PurePosixPath(section.folder) for section in names.sections]
    result = check(folder, names, await remote.listing([folder, *sections]))
    failed = sum(1 for piece in result.pieces if piece.problems)
    await log.line(f"Checked {len(result.pieces)} pieces, {failed} with problems, {len(result.leftovers)} files of no piece")
    return result.to_dict()
