# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
"""The SoundFonts the admin uploaded to Pult, fetched into MuseScore's SoundFont folder.

The image ships none, since the SoundFonts the band plays are not free software. A SoundFont
stays in the folder between jobs and is fetched again only when Pult has another file of it.
"""

from __future__ import annotations

import os
from pathlib import Path

from .log import Log
from .remote import Remote

# The SoundFont folder MuseScore 4 reads for the user the container runs as. X-Satz writes
# its shaped copies of SoundFonts there as well, so that MuseScore finds them.
FOLDER = Path.home() / "Documents" / "MuseScore4" / "SoundFonts"
EXTENSIONS = (".sf2", ".sf3")
# MuseScore's own SoundFont, which needs no upload.
BUILT_IN = "MS Basic"


def played(settings: dict) -> set[str]:
    """The names of the SoundFonts the sound tables of the settings of X-Satz name."""
    names: set[str] = set()

    def walk(table: dict) -> None:
        for key, value in table.items():
            if key == "soundfont" and isinstance(value, str):
                names.add(value)
            elif isinstance(value, dict):
                walk(value)

    walk(settings.get("audio", {}).get("sounds", {}))
    return names


async def fetch(job: dict, remote: Remote, log: Log, folder: Path) -> None:
    """Fetches into ``folder`` every SoundFont of ``job`` its sound plays and the folder lacks.

    The file takes the time Pult changed it, so that a new upload is told apart from the copy
    and X-Satz shapes the new one again.
    """
    names = played(job["settings"])
    if names:
        # MuseScore makes its folder only when it first runs for this user.
        folder.mkdir(parents=True, exist_ok=True)
    uploaded = {font["name"] for font in job.get("soundfonts", [])}
    for name in sorted(names - uploaded - {BUILT_IN}):
        await log.line(f"Pult has no SoundFont {name}, MuseScore plays MS Basic instead")
    for font in job.get("soundfonts", []):
        if font["name"] not in names:
            continue
        target = folder / font["file"]
        for other in EXTENSIONS:
            stale = target.with_suffix(other)
            if stale != target and stale.exists():
                stale.unlink()
        if target.is_file() and (target.stat().st_size, int(target.stat().st_mtime)) == (font["size"], font["modified"]):
            continue
        partial = target.with_name(target.name + ".part")
        await remote.soundfont(font["name"], partial)
        partial.replace(target)
        os.utime(target, (font["modified"], font["modified"]))
        await log.line(f"Fetched the SoundFont {font['name']}")
