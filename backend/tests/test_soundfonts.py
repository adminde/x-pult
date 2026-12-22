# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
import asyncio
import os

from fakes import Nextcloud
from pult_backend.log import Log
from pult_backend.remote import Remote
from pult_backend.settings import settings_of
from pult_backend.soundfonts import fetch, played

BRASS = b"RIFF\x04\x00\x00\x00sfbk"


def job(fonts: list[dict], sounds: dict) -> dict:
    return {"settings": {"audio": {"sounds": sounds}}, "soundfonts": fonts}


def font(name: str, data: bytes, modified: int = 1766400000, extension: str = "sf2") -> dict:
    return {"name": name, "file": f"{name}.{extension}", "size": len(data), "modified": modified}


def fetched(tmp_path, nextcloud: Nextcloud, the_job: dict) -> list[str]:
    lines: list[str] = []

    async def progress(text: str) -> None:
        lines.append(text)

    asyncio.run(fetch(the_job, Remote(nextcloud), Log(progress), tmp_path))
    return lines


def test_the_sounds_play_the_soundfonts_of_every_instrument_and_part():
    sounds = {
        "brass": {"soundfont": "Brass", "swell": 0.5, "tuba": {"program": 34}},
        "drum": {"snare": {"soundfont": "Drums"}},
        "parts": {"Trumpet 3": {"soundfont": "Solo"}, "Tuba": {"program": 2}},
    }

    assert played({"audio": {"sounds": sounds}}) == {"Brass", "Drums", "Solo"}
    assert played({}) == set()


def test_only_the_soundfonts_the_sound_plays_are_fetched(tmp_path):
    nextcloud = Nextcloud({}, soundfonts={"Brass": BRASS, "Unused": BRASS})
    the_job = job([font("Brass", BRASS), font("Unused", BRASS)], {"brass": {"soundfont": "Brass"}})

    lines = fetched(tmp_path, nextcloud, the_job)

    assert sorted(p.name for p in tmp_path.iterdir()) == ["Brass.sf2"]
    assert (tmp_path / "Brass.sf2").read_bytes() == BRASS
    assert int((tmp_path / "Brass.sf2").stat().st_mtime) == 1766400000
    assert lines == ["Fetched the SoundFont Brass"]


def test_a_soundfont_is_fetched_again_only_when_it_changed(tmp_path):
    nextcloud = Nextcloud({}, soundfonts={"Brass": BRASS})
    sounds = {"brass": {"soundfont": "Brass"}}
    fetched(tmp_path, nextcloud, job([font("Brass", BRASS)], sounds))

    assert fetched(tmp_path, nextcloud, job([font("Brass", BRASS)], sounds)) == []

    nextcloud.soundfonts["Brass"] = BRASS + b"new"
    assert fetched(tmp_path, nextcloud, job([font("Brass", BRASS + b"new", 1766500000)], sounds)) == [
        "Fetched the SoundFont Brass"
    ]
    assert (tmp_path / "Brass.sf2").read_bytes() == BRASS + b"new"


def test_a_soundfont_uploaded_with_the_other_extension_replaces_the_old_file(tmp_path):
    (tmp_path / "Brass.sf2").write_bytes(BRASS)
    os.utime(tmp_path / "Brass.sf2", (1, 1))
    nextcloud = Nextcloud({}, soundfonts={"Brass": BRASS})

    fetched(tmp_path, nextcloud, job([font("Brass", BRASS, extension="sf3")], {"brass": {"soundfont": "Brass"}}))

    assert sorted(p.name for p in tmp_path.iterdir()) == ["Brass.sf3"]


def test_x_satz_shapes_the_soundfonts_in_the_folder_musescore_reads(tmp_path, monkeypatch):
    monkeypatch.setattr("pult_backend.soundfonts.FOLDER", tmp_path / "SoundFonts")

    settings = settings_of({"settings": {}, "sections": {}}, tmp_path)

    assert settings.audio.soundfont_path == tmp_path / "SoundFonts"


def test_the_folder_of_musescore_is_made_when_it_is_missing(tmp_path):
    nextcloud = Nextcloud({}, soundfonts={"Brass": BRASS})
    folder = tmp_path / "Documents" / "MuseScore4" / "SoundFonts"

    fetched(folder, nextcloud, job([font("Brass", BRASS)], {"brass": {"soundfont": "Brass"}}))

    assert (folder / "Brass.sf2").read_bytes() == BRASS


def test_a_soundfont_the_sound_plays_but_pult_lacks_is_named_in_the_log(tmp_path):
    sounds = {"brass": {"soundfont": "Gone"}, "drum": {"soundfont": "MS Basic"}}

    assert fetched(tmp_path, Nextcloud({}), job([], sounds)) == ["Pult has no SoundFont Gone, MuseScore plays MS Basic instead"]
