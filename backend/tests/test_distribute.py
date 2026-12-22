# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
import asyncio

import pytest
from fakes import Nextcloud
from pult_backend.distribute import CHANGED, distribute
from pult_backend.log import Log
from pult_backend.remote import Remote
from pult_backend.settings import settings_of


def tree() -> dict:
    return {
        "Current": None,
        "Current/Etude": None,
        "Current/Etude/Etude.musicxml": b"<score-partwise/>",
        "Current/Etude/Sheets": None,
        "Current/Etude/Sheets/Etude.pdf": b"score",
        "Current/Etude/Sheets/Etude - Trumpet 1.pdf": b"part",
        "Sections": None,
        "Sections/Trumpet 1": None,
        "Sections/Conductor": None,
        "Sections/Conductor/Sheets": None,
        "Sections/Conductor/Sheets/Etude.pdf": b"old score",
    }


def job(mode: str, preview: dict | None = None) -> dict:
    return {
        "id": 3,
        "action": "distribute",
        "mode": mode,
        "user": "manager",
        "workspace": "/Current",
        "piece": "/Current/Etude",
        "sections": {"Trumpet 1": "/Sections/Trumpet 1", "Conductor": "/Sections/Conductor"},
        "settings": {
            "distribute": {
                "pdf_path": "Sheets",
                "audio_path": "Audio",
                "sections": {"Trumpet 1": {"parts": ["Trumpet 1"]}, "Conductor": {"files": ["score", "band"]}},
            }
        },
        "pictures": {"logo": None, "cover": None},
        "preview": preview,
    }


def run(nc: Nextcloud, job: dict, tmp_path) -> dict:
    return asyncio.run(distribute(job, settings_of(job, tmp_path), Remote(nc), tmp_path, Log()))


def test_a_preview_plans_the_copies_and_changes_nothing(tmp_path):
    nc = Nextcloud(tree())

    planned = run(nc, job("preview"), tmp_path)

    assert planned["problems"] == []
    assert sorted((o["target"], o["status"]) for o in planned["operations"]) == [
        ("/Sections/Conductor/Sheets/Etude.pdf", "replaced"),
        ("/Sections/Trumpet 1/Sheets/Etude - Trumpet 1.pdf", "new"),
    ]
    assert nc.files.tree == tree()


def test_a_confirmed_run_copies_what_the_preview_showed(tmp_path):
    nc = Nextcloud(tree())
    preview = run(nc, job("preview"), tmp_path)

    run(nc, job("run", preview), tmp_path)

    assert nc.files.tree["Sections/Trumpet 1/Sheets/Etude - Trumpet 1.pdf"] == b"part"
    assert nc.files.tree["Sections/Conductor/Sheets/Etude.pdf"] == b"score"
    assert run(nc, job("preview"), tmp_path)["operations"][0]["status"] == "unchanged"


def test_a_run_stops_when_the_folders_changed_since_the_preview(tmp_path):
    nc = Nextcloud(tree())
    preview = run(nc, job("preview"), tmp_path)
    nc.files.tree["Sections/Conductor/Sheets/Etude.pdf"] = b"score"

    with pytest.raises(RuntimeError, match=CHANGED):
        run(nc, job("run", preview), tmp_path)
    assert not [call for call in nc.files.calls if call[0] in ("copy", "upload")]


def test_a_run_stops_when_a_new_build_changed_a_file_the_preview_copies(tmp_path):
    nc = Nextcloud(tree())
    preview = run(nc, job("preview"), tmp_path)
    # The copy stays "new", but its content is not the one the manager saw in the preview.
    nc.files.tree["Current/Etude/Sheets/Etude - Trumpet 1.pdf"] = b"new build of the part"

    with pytest.raises(RuntimeError, match=CHANGED):
        run(nc, job("run", preview), tmp_path)
    assert not [call for call in nc.files.calls if call[0] in ("copy", "upload")]


def test_a_preview_reports_a_part_without_a_section(tmp_path):
    nc = Nextcloud({**tree(), "Current/Etude/Sheets/Etude - Tuba.pdf": b"tuba"})

    planned = run(nc, job("preview"), tmp_path)

    assert "no section gets the part 'Tuba'" in planned["problems"]
