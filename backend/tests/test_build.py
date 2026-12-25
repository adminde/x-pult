# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
import asyncio
import base64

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
from xsatz.theme import Logo, StampResult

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


def run(
    tmp_path,
    monkeypatch,
    with_bars: set[str],
    settings: dict | None = None,
    present: dict | None = None,
    logo: dict | None = None,
) -> dict:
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
    nc = Nextcloud({"Current": None, "Current/Etude": None, "Current/Etude/Etude.musicxml": b"<score-partwise/>"} | (present or {}))
    job = {**JOB, "settings": settings or {}, "pictures": {"logo": logo, "cover": None}}
    result = asyncio.run(build(job, settings_of(job, tmp_path), Remote(nc), tmp_path, Log()))
    return result | {"tree": nc.files.tree}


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


def test_the_files_and_the_warnings_carry_the_names_of_the_score_and_the_band(tmp_path, monkeypatch):
    settings = {"distribute": {"score_name": "Score", "band_name": "Full band"}}
    result = run(tmp_path, monkeypatch, ALL - {"Etude.pdf"}, settings)

    assert result["warnings"] == ["These sheets do not tell where their bars stand: Etude - Score.pdf"]
    assert {path.rpartition("/")[2] for path in result["files"]} == {
        "Etude - Score.pdf",
        "Etude - Trumpet 1.pdf",
        "Etude - Tuba.pdf",
        "Etude - Brass.pdf",
        "Etude - Full band.mp3",
    }


NAMES = {"distribute": {"score_name": "Score", "band_name": "Full band"}}


def test_the_files_of_a_build_without_the_words_get_the_names_with_them(tmp_path, monkeypatch):
    present = {"Current/Etude/Etude.pdf": b"old", "Current/Etude/Etude.mp3": b"old"}

    result = run(tmp_path, monkeypatch, ALL, NAMES, present)

    assert result["warnings"] == []
    assert "Current/Etude/Etude.pdf" not in result["tree"]
    assert "Current/Etude/Etude.mp3" not in result["tree"]
    assert result["tree"]["Current/Etude/Etude - Score.pdf"] == b"content"
    assert result["tree"]["Current/Etude/Etude - Full band.mp3"] == b"content"


@pytest.mark.parametrize(("plain", "named"), [("Etude.pdf", "Etude - Score.pdf"), ("Etude.mp3", "Etude - Full band.mp3")])
def test_a_score_or_a_band_under_two_names_fails_before_anything_is_set(tmp_path, monkeypatch, plain, named):
    present = {f"Current/Etude/{plain}": b"old", f"Current/Etude/{named}": b"newer"}
    with pytest.raises(module.BuildFailed, match=f"{plain} and {named} are the same file"):
        run(tmp_path, monkeypatch, ALL, NAMES, present)

    assert not (tmp_path / "out").exists()


@pytest.mark.parametrize("word", ["Tuba", "tuba"])
def test_a_part_with_the_word_of_the_score_fails_before_anything_is_written(tmp_path, monkeypatch, word):
    settings = {"distribute": {"score_name": word}}
    with pytest.raises(module.BuildFailed, match="Etude - Tuba.pdf"):
        run(tmp_path, monkeypatch, ALL, settings)


@pytest.mark.parametrize(("theme", "rules"), [({}, False), ({"rules": True}, True)])
def test_every_sheet_gets_the_logo_that_was_read_once_and_the_rules_the_folder_wants(tmp_path, monkeypatch, theme, rules):
    read, stamped = [], []

    def load_logo(path):
        read.append(Logo(path, 1.0, (0, 0, 0), warnings=["the logo has text"]))
        return read[-1]

    def stamp_logo(pdf, logo, color=None, **options):
        stamped.append((pdf.name, logo is read[0], options["rules"]))
        return StampResult(pdf, logo.path, 1, 0, (0, 0, 0))

    monkeypatch.setattr(module, "load_logo", load_logo)
    monkeypatch.setattr(module, "stamp_logo", stamp_logo)
    result = run(tmp_path, monkeypatch, ALL, {"theme": {"logo_path": "logo.png", **theme}})

    assert len(read) == 1
    assert sorted(stamped) == sorted((name, True, rules) for name in ALL)
    assert result["warnings"] == ["the logo has text"]


def test_a_logo_that_cannot_be_read_fails_before_anything_is_set(tmp_path, monkeypatch):
    broken = {"name": "logo.png", "data": base64.b64encode(b"no picture").decode()}

    with pytest.raises(module.BuildFailed, match="The logo cannot be read"):
        run(tmp_path, monkeypatch, ALL, logo=broken)

    assert list((tmp_path / "out").iterdir()) == []
