# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
import asyncio
import base64
from pathlib import Path, PurePosixPath

import pytest
from fakes import Nextcloud
from pult_backend import worker
from pult_backend.build import BuildFailed, find_source, target_of
from pult_backend.log import Log
from pult_backend.remote import Remote
from pult_backend.settings import settings_of
from pult_backend.remote import BASE
from pult_backend.worker import FINISH_TRIES, finish, reported_alive, run
from xsatz.files import Entry

P = PurePosixPath


def job(**changes) -> dict:
    return {
        "id": 7,
        "action": "build",
        "user": "manager",
        "workspace": "/Current",
        "piece": "/Current/Etude",
        "sections": {"Trumpet 1": "/Sections/Trumpet 1", "Gone": "/Sections/Gone"},
        "settings": {
            "distribute": {
                "pdf_path": "Sheets",
                "audio_path": "Audio",
                "sections": {"Trumpet 1": {"parts": ["Trumpet 1"]}},
            }
        },
        "pictures": {"logo": None, "cover": None},
        **changes,
    }


def test_the_sections_lie_where_the_user_of_the_job_sees_them(tmp_path):
    settings = settings_of(job(), tmp_path)

    assert [(s.name, s.folder) for s in settings.distribute.sections] == [("Trumpet 1", Path("/Sections/Trumpet 1"))]


def test_the_pictures_come_as_files_in_the_work_folder(tmp_path):
    logo = {"name": "Logo.PNG", "data": base64.b64encode(b"logo").decode()}
    cover = {"name": "cover.jpg", "data": base64.b64encode(b"cover").decode()}

    settings = settings_of(job(pictures={"logo": logo, "cover": cover}), tmp_path)

    assert settings.logo == tmp_path / "logo.png"
    assert (tmp_path / "logo.png").read_bytes() == b"logo"
    assert settings.distribute.tags.cover == tmp_path / "cover.jpg"


def test_the_settings_of_pult_are_left_as_they_came(tmp_path):
    sent = job()

    settings_of(sent, tmp_path)

    assert "path" not in sent["settings"]["distribute"]["sections"]["Trumpet 1"]


def test_audio_goes_to_the_folder_for_audio_and_the_rest_to_the_one_for_pdfs(tmp_path):
    settings = settings_of(job(), tmp_path)
    piece = P("/Current/Etude")

    assert target_of(Path("Etude.mp3"), piece, settings) == P("/Current/Etude/Audio/Etude.mp3")
    assert target_of(Path("Etude - Trumpet 1.mid"), piece, settings) == P("/Current/Etude/Audio/Etude - Trumpet 1.mid")
    assert target_of(Path("Etude.pdf"), piece, settings) == P("/Current/Etude/Sheets/Etude.pdf")
    plain = settings_of(job(settings={}), tmp_path)
    assert target_of(Path("Etude.pdf"), piece, plain) == P("/Current/Etude/Etude.pdf")


def test_the_score_and_the_band_get_the_words_of_the_settings_after_the_piece(tmp_path):
    settings = settings_of(job(settings={"distribute": {"score_name": "Score", "band_name": "Full band"}}), tmp_path)
    piece = P("/Current/Etude")

    assert target_of(Path("Etude.pdf"), piece, settings) == P("/Current/Etude/Etude - Score.pdf")
    assert target_of(Path("Etude.mscz"), piece, settings) == P("/Current/Etude/Etude - Score.mscz")
    assert target_of(Path("Etude.mp3"), piece, settings) == P("/Current/Etude/Etude - Full band.mp3")
    assert target_of(Path("Etude.mid"), piece, settings) == P("/Current/Etude/Etude - Full band.mid")
    assert target_of(Path("Etude - Tuba.pdf"), piece, settings) == P("/Current/Etude/Etude - Tuba.pdf")


def test_the_source_is_the_musicxml_named_after_the_folder():
    remote = Remote(Nextcloud({"Current/Etude": None, "Current/Etude/Other.musicxml": b"", "Current/Etude/Etude.mxl": b""}))

    assert asyncio.run(find_source(remote, P("/Current/Etude"))) == P("/Current/Etude/Etude.mxl")
    data = Remote(Nextcloud({"Current/Etude/Data/Etude.musicxml": b"", "Current/Etude/Etude.musicxml": b""}))
    assert asyncio.run(find_source(data, P("/Current/Etude"), "Data")) == P("/Current/Etude/Data/Etude.musicxml")
    assert asyncio.run(find_source(remote, P("/Current/Etude"), "Data")) == P("/Current/Etude/Etude.mxl")
    with pytest.raises(BuildFailed, match="Empty has no MusicXML named Empty.musicxml"):
        asyncio.run(find_source(remote, P("/Current/Empty")))


def test_a_listing_holds_every_path_with_all_it_holds_and_leaves_out_missing_ones():
    remote = Remote(Nextcloud({"Sections": None, "Sections/A": None, "Sections/A/x.pdf": b"12345", "Other.pdf": b"1"}))

    listing = asyncio.run(remote.listing([P("/Sections"), P("/Gone")]))

    assert list(listing) == [
        Entry(P("/Sections"), folder=True),
        Entry(P("/Sections/A"), folder=True),
        Entry(P("/Sections/A/x.pdf"), size=5),
    ]


def test_a_job_the_container_cannot_do_fails_with_a_reason():
    log = Log()

    state, result = asyncio.run(run(job(action="unknown"), None, log))

    assert (state, result, log.text) == ("failed", None, "The container cannot do unknown yet")


def test_a_failing_action_fails_the_job_with_its_message():
    async def broken(*_):
        raise BuildFailed("Etude has no MusicXML named Etude.musicxml")

    log = Log()
    state, _ = asyncio.run(run(job(), None, log, {"build": broken}))

    assert (state, log.text) == ("failed", "Etude has no MusicXML named Etude.musicxml")


def test_wrong_settings_fail_the_job_before_the_action_runs():
    called = []

    async def action(*_):
        called.append(True)
        return {}

    log = Log()
    state, _ = asyncio.run(run(job(settings={"output": {"mscz": "yes"}}), None, log, {"build": action}))

    assert (state, called, log.text) == ("failed", [], "[output] mscz must be true or false")


def test_a_finished_action_gives_its_result_and_its_work_folder_is_removed():
    folders = []

    async def action(job, settings, remote, work, log):
        folders.append(work)
        await log.line("Wrote 1 files")
        return {"files": ["/Current/Etude/Sheets/Etude.pdf"]}

    lines = []

    async def progress(text):
        lines.append(text)

    state, result = asyncio.run(run(job(), None, Log(progress), {"build": action}))

    assert (state, result, lines) == ("done", {"files": ["/Current/Etude/Sheets/Etude.pdf"]}, ["Wrote 1 files"])
    assert not folders[0].exists()


def test_a_progress_that_does_not_reach_pult_leaves_the_line_in_the_log():
    async def unreachable(text):
        raise ConnectionError("Nextcloud restarts")

    log = Log(unreachable)
    asyncio.run(log.line("Set the score"))

    assert log.text == "Set the score"


class System:
    """Pult as the worker reaches it, failing the first ``failures`` calls."""

    def __init__(self, failures: int) -> None:
        self.failures = failures
        self.calls: list[tuple] = []

    async def ocs(self, method, path, json=None):
        self.calls.append((method, path, json))
        if len(self.calls) <= self.failures:
            raise ConnectionError("Nextcloud restarts")
        return []


def test_the_end_of_a_job_reaches_pult_even_when_it_fails_at_first():
    system = System(failures=2)

    asyncio.run(finish(system, job(), "done", Log(), {"files": []}, delay=0))

    assert len(system.calls) == 3
    assert system.calls[-1] == ("POST", f"{BASE}/jobs/7/finish", {"state": "done", "log": "", "result": {"files": []}})


def test_the_worker_gives_up_the_end_of_a_job_after_some_tries():
    system = System(failures=100)

    asyncio.run(finish(system, job(), "failed", Log(), None, delay=0))

    assert len(system.calls) == FINISH_TRIES


def test_the_worker_tells_pult_during_a_job_that_the_container_runs():
    system = System(failures=1)

    async def job_that_takes_a_while():
        async with reported_alive(system, every=0.01):
            while len(system.calls) < 3:
                await asyncio.sleep(0.005)
        after = len(system.calls)
        await asyncio.sleep(0.05)
        return after

    after = asyncio.run(asyncio.wait_for(job_that_takes_a_while(), 5))

    # Also after a call that failed, and no longer once the job has ended.
    assert set(system.calls) == {("POST", f"{BASE}/alive", None)}
    assert len(system.calls) == after


def test_a_job_that_fails_ends_the_reports():
    system = System(failures=0)

    async def failing():
        with pytest.raises(RuntimeError):
            async with reported_alive(system, every=0.01):
                while not system.calls:
                    await asyncio.sleep(0.005)
                raise RuntimeError("no user")
        return asyncio.all_tasks() - {asyncio.current_task()}

    assert asyncio.run(asyncio.wait_for(failing(), 5)) == set()


def test_the_worker_reports_while_it_works_on_a_job(monkeypatch):
    calls = []

    class Pult:
        async def ocs(self, method, path, json=None):
            calls.append(path.removeprefix(f"{BASE}/"))
            if calls.count("claim") == 2:
                raise asyncio.CancelledError
            return {"job": job()} if calls[-1] == "claim" else []

    async def handle(system, job):
        while "alive" not in calls:
            await asyncio.sleep(0.005)
        calls.append("handled")

    monkeypatch.setattr(worker, "AsyncNextcloudApp", Pult)
    monkeypatch.setattr(worker, "handle", handle)
    monkeypatch.setattr(worker, "reported_alive", lambda system: reported_alive(system, every=0.01))

    with pytest.raises(asyncio.CancelledError):
        asyncio.run(asyncio.wait_for(worker.work(), 5))

    assert calls[:3] == ["reset", "claim", "alive"]
    assert calls[-2:] == ["handled", "claim"]
