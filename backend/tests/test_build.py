# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
import asyncio

import pytest
from fakes import Nextcloud
from pult_backend import build as module
from pult_backend.build import build
from pult_backend.log import Log
from pult_backend.remote import Remote
from pult_backend.settings import settings_of
from xsatz.audio import AudioResult
from xsatz.parts import Part, PartsResult
from xsatz.render import RenderResult

JOB = {
    "id": 5,
    "action": "build",
    "mode": "run",
    "user": "manager",
    "workspace": "/Current",
    "piece": "/Current/Etude",
    "sections": {},
    "settings": {},
    "pictures": {"logo": None, "cover": None},
}


def run(tmp_path, monkeypatch, with_bars: set[str]) -> dict:
    """The result of a build in which only the sheets of ``with_bars`` tell where their bars stand."""

    def written(out, name):
        (out / name).write_bytes(b"content")
        return out / name

    def render(source, out, *args, **kwargs):
        return RenderResult(source, [written(out, "Etude.pdf")], "", positions="Etude.pdf" in with_bars)

    def sheet(out, name):
        return Part(name, written(out, f"Etude - {name}.pdf"), 1, 12.0, positions=f"Etude - {name}.pdf" in with_bars)

    def render_parts(source, out, **kwargs):
        return PartsResult(source, [sheet(out, "Trumpet 1"), sheet(out, "Tuba")], "", groups=[sheet(out, "Brass")])

    monkeypatch.setattr(module, "render", render)
    monkeypatch.setattr(module, "render_parts", render_parts)
    monkeypatch.setattr(module, "render_audio", lambda source, out, *a, **k: AudioResult(source, written(out, "Etude.mp3")))
    nc = Nextcloud({"Current": None, "Current/Etude": None, "Current/Etude/Etude.musicxml": b"<score-partwise/>"})
    return asyncio.run(build(JOB, settings_of(JOB, tmp_path), Remote(nc), tmp_path, Log()))


ALL = {"Etude.pdf", "Etude - Trumpet 1.pdf", "Etude - Tuba.pdf", "Etude - Brass.pdf"}


@pytest.mark.parametrize(
    ("with_bars", "missing"),
    [
        (ALL - {"Etude.pdf"}, "Etude.pdf"),
        (ALL - {"Etude - Tuba.pdf", "Etude - Brass.pdf"}, "Etude - Tuba.pdf, Etude - Brass.pdf"),
    ],
)
def test_one_warning_names_the_sheets_that_do_not_tell_where_their_bars_stand(tmp_path, monkeypatch, with_bars, missing):
    result = run(tmp_path, monkeypatch, with_bars)

    assert result["warnings"] == [f"These sheets do not tell where their bars stand: {missing}"]
    assert len(result["files"]) == 5


def test_sheets_that_tell_where_their_bars_stand_need_no_warning(tmp_path, monkeypatch):
    assert run(tmp_path, monkeypatch, ALL)["warnings"] == []
