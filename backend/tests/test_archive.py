# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
import asyncio
from pathlib import PurePosixPath

import pytest
from fakes import Nextcloud
from pult_backend.archive import archive, carry_out, check_all
from pult_backend.distribute import CHANGED
from pult_backend.log import Log
from pult_backend.remote import Remote
from pult_backend.settings import settings_of
from xsatz.files import Operation


def tree() -> dict:
    """Etude, distributed: its part and score lie in the sections as they lie in its folder."""
    return {
        "Current": None,
        "Current/Etude": None,
        "Current/Etude/Sheets": None,
        "Current/Etude/Sheets/Etude.pdf": b"score",
        "Current/Etude/Sheets/Etude - Trumpet 1.pdf": b"part",
        "Desks": None,
        "Desks/Trumpet 1": None,
        "Desks/Trumpet 1/Sheets": None,
        "Desks/Trumpet 1/Sheets/Etude - Trumpet 1.pdf": b"part",
        "Desks/Conductor": None,
        "Desks/Conductor/Sheets": None,
        "Desks/Conductor/Sheets/Etude.pdf": b"score",
        "Archive": None,
    }


def job(action: str, mode: str = "run", preview: dict | None = None) -> dict:
    return {
        "id": 4,
        "action": action,
        "mode": mode,
        "user": "manager",
        "workspace": "/Current",
        "piece": "/Current/Etude" if action == "archive" else None,
        "archive": "/Archive",
        "sections": {"Trumpet 1": "/Desks/Trumpet 1", "Conductor": "/Desks/Conductor"},
        "settings": {
            "distribute": {
                "pdf_path": "Sheets",
                "sections": {
                    "Trumpet 1": {"parts": ["Trumpet 1"], "flat": True},
                    "Conductor": {"files": ["score", "band"], "flat": True},
                },
            }
        },
        "pictures": {"logo": None, "cover": None},
        "preview": preview,
    }


def run(nc: Nextcloud, job: dict, tmp_path) -> dict:
    return asyncio.run({"archive": archive, "check": check_all}[job["action"]](job, settings_of(job, tmp_path), Remote(nc), tmp_path, Log()))


def test_an_archive_preview_plans_to_delete_the_copies_and_move_the_folder(tmp_path):
    nc = Nextcloud(tree())

    planned = run(nc, job("archive", "preview"), tmp_path)

    assert planned["problems"] == []
    assert [(o["action"], o["target"]) for o in planned["operations"]] == [
        ("delete", "/Desks/Trumpet 1/Sheets/Etude - Trumpet 1.pdf"),
        ("delete", "/Desks/Conductor/Sheets/Etude.pdf"),
        ("move", "/Archive/Etude"),
    ]
    assert nc.files.tree == tree()


def test_a_confirmed_archive_empties_the_sections_and_moves_the_piece(tmp_path):
    nc = Nextcloud(tree())
    preview = run(nc, job("archive", "preview"), tmp_path)

    run(nc, job("archive", "run", preview), tmp_path)

    assert sorted(nc.files.tree) == [
        "Archive",
        "Archive/Etude",
        "Archive/Etude/Sheets",
        "Archive/Etude/Sheets/Etude - Trumpet 1.pdf",
        "Archive/Etude/Sheets/Etude.pdf",
        "Current",
        "Desks",
        "Desks/Conductor",
        "Desks/Conductor/Sheets",
        "Desks/Trumpet 1",
        "Desks/Trumpet 1/Sheets",
    ]


def test_an_archive_stops_when_a_copy_changed_since_the_preview(tmp_path):
    nc = Nextcloud(tree())
    preview = run(nc, job("archive", "preview"), tmp_path)
    nc.files.tree["Desks/Conductor/Sheets/Etude.pdf"] = b"edited by hand"

    with pytest.raises(RuntimeError, match=CHANGED):
        run(nc, job("archive", "run", preview), tmp_path)
    assert not [call for call in nc.files.calls if call[0] in ("delete", "move")]


def test_a_copy_that_differs_keeps_the_piece_out_of_the_archive(tmp_path):
    nc = Nextcloud({**tree(), "Desks/Conductor/Sheets/Etude.pdf": b"edited by hand"})

    planned = run(nc, job("archive", "preview"), tmp_path)

    assert planned["operations"] == []
    assert any("differs from the file of the piece" in problem for problem in planned["problems"])


def test_a_folder_that_filled_since_the_preview_is_not_removed(tmp_path):
    nc = Nextcloud({"Desks": None, "Desks/Trumpet 1": None, "Desks/Trumpet 1/Etude": None, "Desks/Trumpet 1/Etude/new.pdf": b""})
    remove = Operation("remove", None, PurePosixPath("/Desks/Trumpet 1/Etude"), "Trumpet 1")

    with pytest.raises(RuntimeError, match="is not empty any more"):
        asyncio.run(carry_out([remove], Remote(nc), Log()))
    assert "Desks/Trumpet 1/Etude/new.pdf" in nc.files.tree


def test_a_check_reports_every_piece_and_the_files_of_no_piece(tmp_path):
    nc = Nextcloud({
        **tree(),
        "Current/Polka": None,
        "Current/Polka/Sheets": None,
        "Current/Polka/Sheets/Polka - Tuba.pdf": b"tuba",
        "Desks/Trumpet 1/Sheets/Walzer - Trumpet 1.pdf": b"old",
    })

    checked = run(nc, job("check"), tmp_path)

    assert {p["folder"]: p["problems"] for p in checked["pieces"]} == {
        "/Current/Etude": [],
        "/Current/Polka": ["no section gets the part 'Tuba'"],
    }
    assert [(left["section"], left["name"]) for left in checked["leftovers"]] == [("Trumpet 1", "Walzer")]
    assert nc.files.calls == []
