# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
"""The build of a piece: its score, parts and audio, set by X-Satz from the MusicXML."""

from __future__ import annotations

import asyncio
from pathlib import Path, PurePosixPath

from xsatz.audio import render_audio
from xsatz.config import Settings
from xsatz.distribute import BAND, SCORE, target_name
from xsatz.parts import MAX_PAGES, render_parts
from xsatz.render import default_style, render
from xsatz.theme import load_logo, parse_color, stamp_logo

from . import soundfonts
from .log import Log
from .remote import Remote

# In the order Pult looks for them: the MusicXML is named after the folder of the piece.
EXTENSIONS = (".musicxml", ".xml", ".mxl")
AUDIO = {".mp3", ".mid"}


class BuildFailed(Exception):
    pass


async def find_source(remote: Remote, piece: PurePosixPath, folder: str = "") -> PurePosixPath:
    """The MusicXML in ``folder`` inside the piece, else in the folder of the piece itself."""
    for inner in dict.fromkeys([piece / folder if folder else piece, piece]):
        for extension in EXTENSIONS:
            source = inner / f"{piece.name}{extension}"
            if await remote.exists(source):
                return source
    raise BuildFailed(f"{piece.name} has no MusicXML named {piece.name}.musicxml")


def target_of(file: Path, piece: PurePosixPath, settings: Settings) -> PurePosixPath:
    """Where a file of the build goes: MP3s and MIDIs into the folder for audio, the rest into
    the one for PDFs, both inside the folder of the piece as X-Satz collects them.

    X-Satz sets the score and the band under the name of the piece alone. They get the names
    they have in the sections, so that a build replaces files that carry these names already.
    Next to them it would leave a second score, and the distribution refuses a piece with two.
    """
    names = settings.distribute
    audio = file.suffix.lower() in AUDIO
    name = file.name
    if file.stem == piece.name:
        name = target_name(names, piece.name, BAND if audio else SCORE, "", file.suffix.lstrip("."))
    return piece / (names.audio_path if audio else names.pdf_path) / name


async def refuse_two_names(remote: Remote, piece: PurePosixPath, settings: Settings) -> None:
    """Fails when the score or the band lies in the piece under its plain name and under the one
    with the word of the settings.

    The distribution refuses such a piece, and nobody but the manager knows which of the two
    files may go. Said before the build, it does not cost minutes of setting first.
    """
    for suffix in (".pdf", ".mp3"):
        file = Path(piece.name + suffix)
        target = target_of(file, piece, settings)
        plain = target.with_name(file.name)
        if plain != target and await remote.exists(plain) and await remote.exists(target):
            raise BuildFailed(
                f"{plain.name} and {target.name} are the same file under two names. "
                "Delete the one you do not need and build the piece again."
            )


async def take_over(remote: Remote, plain: PurePosixPath, target: PurePosixPath) -> None:
    """Gives ``plain``, the score or the band of a build from before the settings had words for
    them, the name ``target`` of this build, which then writes a new version of it."""
    if plain != target and await remote.exists(plain) and not await remote.exists(target):
        await remote.move(plain, target)


async def build(job: dict, settings: Settings, remote: Remote, work: Path, log: Log) -> dict:
    """Sets the piece of ``job`` in ``work`` and uploads what came out. Returns the files."""
    piece = PurePosixPath(job["piece"])
    source = await find_source(remote, piece, job.get("musicxmlPath", ""))
    await refuse_two_names(remote, piece, settings)
    local = work / "source" / source.name
    local.parent.mkdir()
    await remote.download(source, local)
    await log.line(f"Read {source.name}")
    out = work / "out"
    out.mkdir()
    color = parse_color(settings.color) if settings.color else None
    files: list[Path] = []
    warnings: list[str] = []

    # Converting a large SVG takes many seconds, so all sheets share the logo read here.
    logo = None
    if settings.logo:
        try:
            logo = await asyncio.to_thread(load_logo, settings.logo)
        except ValueError as error:
            raise BuildFailed(
                "The logo cannot be read, the file seems to be damaged. "
                "Upload it again in the settings or choose another PNG, JPEG or SVG file."
            ) from error
        warnings += logo.warnings

    # MuseScore runs for minutes; in a thread of its own the container keeps answering the
    # heartbeat of AppAPI meanwhile.
    score = await asyncio.to_thread(render, local, out, "pdf", default_style(), mscz=settings.mscz)
    if not score.ok:
        raise BuildFailed(f"MuseScore could not set the score:\n{score.log}")
    titles = score.prepared.titles if score.prepared else None
    if logo:
        block = [titles.label, *titles.lines] if titles else []
        await asyncio.to_thread(stamp_logo, score.outputs[0], logo, color, title_block=block, rules=settings.rules)
    without_bars = [] if score.positions else [score.outputs[0]]
    files += score.outputs
    if score.mscz:
        files.append(score.mscz)
    await log.line("Set the score")

    parts = await asyncio.to_thread(render_parts, local, out, mscz=settings.mscz, groups=settings.groups)
    if not parts.ok:
        raise BuildFailed(f"MuseScore could not set the parts:\n{parts.log}")
    lines = parts.prepared.titles.lines if parts.prepared else []
    documents = [(part, parts.margin, True) for part in parts.parts]
    documents += [(group, parts.group_margin, False) for group in parts.groups]
    for part, margin, fits in documents:
        if logo:
            await asyncio.to_thread(
                stamp_logo,
                part.output,
                logo,
                color,
                margin=margin,
                title_block=[part.name, *lines],
                rules=settings.rules,
            )
        if fits and part.pages > MAX_PAGES:
            warnings.append(f"{part.name} needs more than {MAX_PAGES} pages")
        if not part.positions:
            without_bars.append(part.output)
        files += [path for path in (part.output, part.mscz) if path]
    if without_bars:
        names = ", ".join(target_of(file, piece, settings).name for file in without_bars)
        warnings.append(f"These sheets do not tell where their bars stand: {names}")
    await log.line(f"Set {len(parts.parts)} parts" + (f" and {len(parts.groups)} group scores" if parts.groups else ""))

    await soundfonts.fetch(job, remote, log, soundfonts.FOLDER)
    audio = await asyncio.to_thread(render_audio, local, out, settings.audio, midi=settings.midi, groups=settings.groups)
    if not audio.ok:
        raise BuildFailed(f"MuseScore could not play the piece:\n{audio.log}")
    files += [path for path in (audio.full, audio.full_midi) if path]
    for mix in audio.practice + audio.groups:
        files += [path for path in (mix.mp3, mix.midi) if path]
    await log.line(f"Recorded the band and {len(audio.practice)} practice files")

    targets: dict[PurePosixPath, Path] = {}
    # Some storages and the distribution tell no names apart that differ only in case.
    taken: set[str] = set()
    for file in dict.fromkeys(path for path in files if path.exists()):
        target = target_of(file, piece, settings)
        if str(target).casefold() in taken:
            raise BuildFailed(f"A part has the name of the score or the band, both would be {target.name}")
        taken.add(str(target).casefold())
        targets[target] = file
    uploaded = []
    for target, file in targets.items():
        await remote.makedirs(target.parent)
        await take_over(remote, target.with_name(file.name), target)
        await remote.upload(file, target)
        uploaded.append(str(target))
    for warning in warnings:
        await log.line(f"Warning: {warning}")
    await log.line(f"Wrote {len(uploaded)} files")
    return {"files": uploaded, "warnings": warnings, "problems": []}
