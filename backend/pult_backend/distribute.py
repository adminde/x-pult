# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
"""The distribution of a piece into the folders of the sections, planned by X-Satz.

A preview plans the copies and reports them with the content of every file it copies. Its run
plans them again and carries them out only when the plan and that content are the ones the
manager confirmed: anything that changed in between, such as a new build or a file moved in a
section, stops the run instead of copying what nobody saw.
"""

from __future__ import annotations

import asyncio
from pathlib import Path, PurePosixPath

from xsatz.config import Settings
from xsatz.distribute import UNCHANGED, Plan, collect, load_tag_sources, plan
from xsatz.tags import tagged

from .log import Log
from .remote import Remote

CHANGED = "The folders changed since the preview, start a new preview"


async def plan_of(job: dict, settings: Settings, remote: Remote, work: Path) -> tuple[Plan, dict[str, str | None]]:
    """The plan of the piece of ``job`` as it lies now, compared with the sections, and the
    content key of every file it copies."""
    names = settings.distribute
    piece = PurePosixPath(job["piece"])
    sections = [PurePosixPath(section.folder) for section in names.sections]
    listing = await remote.listing([piece, *sections])
    collected = collect([piece], names, listing, piece.name)
    if collected.problems:
        return Plan(collected.piece, problems=list(collected.problems)), {}
    musicxml = None
    if collected.musicxml is not None:
        musicxml = work / collected.musicxml.name
        await remote.download(PurePosixPath(collected.musicxml), musicxml)
    titles, cover, problems = await asyncio.to_thread(load_tag_sources, names, collected.outputs, musicxml)
    result = plan(collected.piece, collected.outputs, collected.parts, names, listing, titles, cover)
    if not result.problems and not problems:
        # Reading every file of the sections would take long; only those the copies compare count.
        compared = [o.source for o in result.operations] + [o.target for o in result.operations]
        listing = await remote.with_keys(listing, compared)
        result = plan(collected.piece, collected.outputs, collected.parts, names, listing, titles, cover)
    result.problems[:0] = problems
    sources = {}
    for operation in result.operations:
        entry = listing.get(PurePosixPath(operation.source))
        sources[str(operation.source)] = entry.key if entry else None
    return result, sources


async def carry_out(result: Plan, remote: Remote, log: Log) -> None:
    """Copies the files of ``result`` on the server. MP3s get their tags on the way."""
    for copy in result.operations:
        if copy.status == UNCHANGED:
            continue
        source, target = PurePosixPath(copy.source), PurePosixPath(copy.target)
        await remote.makedirs(target.parent)
        if copy.track is not None and result.tags is not None:
            data = await asyncio.to_thread(tagged, await remote.read(source), copy.track, result.tags, result.cover)
            # Nextcloud stores an upload under a temporary name and renames it at the end, so
            # a sync client never reads half a file.
            await remote.write(data, target)
        else:
            await remote.copy(source, target)
        await log.line(f"{copy.status or 'copied'}: {copy.section}: {target.name}")


async def distribute(job: dict, settings: Settings, remote: Remote, work: Path, log: Log) -> dict:
    result, sources = await plan_of(job, settings, remote, work)
    planned = {**result.to_dict(), "sources": sources}
    if job["mode"] == "preview":
        await log.line(f"Planned {len(result.operations)} copies" + (f", {len(result.problems)} problems" if result.problems else ""))
        return planned
    preview = job.get("preview") or {}
    if result.problems or (planned["operations"], sources) != (preview.get("operations"), preview.get("sources")):
        raise RuntimeError(CHANGED)
    await carry_out(result, remote, log)
    changed = sum(1 for copy in result.operations if copy.status != UNCHANGED)
    await log.line(f"Distributed {changed} files, {len(result.operations) - changed} were up to date")
    return planned
