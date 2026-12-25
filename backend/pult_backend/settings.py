# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
"""The settings of X-Satz for a job, as Pult sends them."""

from __future__ import annotations

import base64
import copy
from pathlib import Path, PurePosixPath

from xsatz.config import Settings, settings_from_dict

from . import soundfonts


def settings_of(job: dict, work: Path) -> Settings:
    """The settings of ``job``, with the paths of the sections, the pictures and the SoundFonts.

    Pult sends the tables of x-satz.conf without paths: the folders of the sections as the user
    of the job sees them come apart, and the logo and the cover as files, which are written
    into ``work`` here. The SoundFonts lie in MuseScore's folder, where X-Satz shapes them.
    """
    data = copy.deepcopy(job["settings"])
    sections = data.get("distribute", {}).get("sections", {})
    for name, path in job["sections"].items():
        if name in sections:
            sections[name]["path"] = path
    pictures = job.get("pictures") or {}
    if pictures.get("logo"):
        data.setdefault("theme", {})["logo_path"] = str(_write(work, "logo", pictures["logo"]))
    if pictures.get("cover"):
        tags = data.setdefault("audio", {}).setdefault("tags", {})
        tags["cover_path"] = str(_write(work, "cover", pictures["cover"]))
    data.setdefault("audio", {})["soundfont_path"] = str(soundfonts.FOLDER)
    return settings_from_dict(data)


def _write(work: Path, kind: str, picture: dict) -> Path:
    path = work / f"{kind}{PurePosixPath(picture['name']).suffix.lower()}"
    path.write_bytes(base64.b64decode(picture["data"]))
    return path
