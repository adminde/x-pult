#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
"""The container end to end on the local instance, as the manager would use Pult.

Builds the seeded piece, distributes it after a preview, checks the current folder and
archives the piece after a preview, each job through the API of the management page and run
by the deployed container. Afterwards the archived piece and every copy in the section
folders are deleted and dev/seed.py puts the piece back, also when a step fails.

Exit 0 green, 1 red, 3 not checked: without the seeded current folder or without a running
container.
"""

from __future__ import annotations

import json
import re
import sys
import time
import urllib.parse
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "dev"))

import seed  # noqa: E402

GREEN, RED, NOT_CHECKED = 0, 1, 3
# MuseScore sets a score, the parts and the audio in about a minute on a laptop.
JOB_TIMEOUT = 600
POLL = 3


class Failed(Exception):
    pass


class Pult:
    def __init__(self, client: seed.Client) -> None:
        self.client = client

    def call(self, method: str, path: str, body: dict | None = None) -> dict:
        data = None if body is None else json.dumps(body).encode()
        status, response = self.client.request(
            method, f"/apps/pult/api/{path}", data=data, headers={"Content-Type": "application/json"}
        )
        if status != 200:
            raise Failed(f"{method} {path}: {status} {response[:300]!r}")
        return json.loads(response)

    def overview(self, workspace: int) -> dict:
        return self.call("GET", f"workspaces/{workspace}/jobs")

    def wait(self, workspace: int, job: dict) -> dict:
        """The job once it is done; a failed job or one that takes too long fails the check."""
        end = time.monotonic() + JOB_TIMEOUT
        while time.monotonic() < end:
            time.sleep(POLL)
            for found in self.overview(workspace)["recent"]:
                if found["id"] == job["id"] and found["state"] in ("done", "failed", "cancelled"):
                    print(f"{found['action']} {found['mode']}: {found['state']}\n{found['log'] or ''}".rstrip())
                    if found["state"] != "done":
                        raise Failed(f"job {found['id']} ended as {found['state']}")
                    return found
        raise Failed(f"job {job['id']} did not end within {JOB_TIMEOUT} s")

    def job(self, workspace: int, action: str, piece: int | None = None) -> dict:
        body = {"action": action} if piece is None else {"action": action, "piece": piece}
        return self.wait(workspace, self.call("POST", f"workspaces/{workspace}/jobs", body)["job"])

    def confirm(self, workspace: int, preview: dict) -> dict:
        return self.wait(workspace, self.call("POST", f"jobs/{preview['id']}/confirm")["job"])


def expect(condition: bool, text: str) -> None:
    if not condition:
        raise Failed(text)


def inside(admin: seed.Client, path: str) -> list[str]:
    """The paths directly inside a folder of the admin, folders ending in a slash."""
    status, body = admin.request("PROPFIND", admin.dav_url(path), headers={"Depth": "1"})
    if status != 207:
        return []
    prefix = admin.dav_url("")
    hrefs = re.findall(r"<d:href>([^<]*)</d:href>", body.decode())
    return [urllib.parse.unquote(h[len(prefix) :]) for h in hrefs[1:]]


def section_files(admin: seed.Client) -> list[str]:
    """Every file below the section folders of the seeded current folder."""
    files, folders = [], [f"{seed.DESKS}/{desk}" for desk in seed.CURRENT_SECTIONS]
    while folders:
        for path in inside(admin, folders.pop()):
            (folders if path.endswith("/") else files).append(path)
    return files


def run(pult: Pult, admin: seed.Client, workspace: int) -> None:
    pieces = {piece["name"]: piece for piece in pult.overview(workspace)["pieces"]}
    expect(seed.PIECE in pieces, f"{seed.PIECE} is no piece of {seed.CURRENT}")
    piece = pieces[seed.PIECE]["id"]

    # The score of a build from before the settings had words for it, which this one takes over.
    sheets = f"{seed.CURRENT}/{seed.PIECE}/Sheets"
    admin.mkdir(sheets)
    admin.upload(f"{sheets}/{seed.PIECE}.pdf", seed.pdf(seed.PIECE))
    built = pult.job(workspace, "build", piece)
    expect(len(built["result"]["files"]) > 0, "the build wrote no files")
    names = {path.rpartition("/")[2] for path in built["result"]["files"]}
    expect({f"{seed.PIECE} - Score.pdf", f"{seed.PIECE} - Full band.mp3"} <= names, f"wrong names: {sorted(names)}")
    left = {path.rpartition("/")[2] for path in inside(admin, sheets)}
    expect(f"{seed.PIECE}.pdf" not in left, "the build left the score under its old name")
    expect(built["result"]["warnings"] == [], f"warnings: {built['result']['warnings']}")
    states = {p["name"]: p["state"] for p in pult.overview(workspace)["pieces"]}
    expect(states[seed.PIECE] == "built", f"{seed.PIECE} is {states[seed.PIECE]} after the build")

    preview = pult.job(workspace, "distribute", piece)
    operations = preview["result"]["operations"]
    expect(preview["result"]["problems"] == [], f"problems: {preview['result']['problems']}")
    expect(operations and all(o["status"] == "new" for o in operations), f"not all new: {operations}")
    pult.confirm(workspace, preview)
    expect(len(section_files(admin)) == len(operations), "the sections do not hold the copies of the preview")
    again = pult.job(workspace, "distribute", piece)
    expect(all(o["status"] == "unchanged" for o in again["result"]["operations"]), "a second preview changes files")

    checked = pult.job(workspace, "check")
    problems = [p for piece in checked["result"]["pieces"] for p in piece["problems"]]
    expect(problems == [] and checked["result"]["leftovers"] == [], f"check: {checked['result']}")

    preview = pult.job(workspace, "archive", piece)
    expect(preview["result"]["problems"] == [], f"problems: {preview['result']['problems']}")
    pult.confirm(workspace, preview)
    expect(not admin.exists(f"{seed.CURRENT}/{seed.PIECE}"), f"{seed.PIECE} is still in {seed.CURRENT}")
    expect(admin.exists(f"{seed.ARCHIVE}/{seed.PIECE}"), f"{seed.PIECE} is not in {seed.ARCHIVE}")
    expect(section_files(admin) == [], "copies are left in the sections after the archive")


def restore(admin: seed.Client) -> None:
    """Deletes what the run left behind and lets the seed put the piece back."""
    paths = [f"{seed.ARCHIVE}/{seed.PIECE}"]
    for desk in seed.CURRENT_SECTIONS:
        paths += inside(admin, f"{seed.DESKS}/{desk}")
    for path in paths:
        admin.request("DELETE", admin.dav_url(path))
    seed.occ("trashbin:cleanup", "--all-users", check=False)
    seed.occ("versions:cleanup", check=False)
    if seed.main() != 0:
        raise Failed("dev/seed.py could not restore the files")


def main() -> int:
    env = seed.read_env()
    manager = seed.Client("manager", env["MEMBER_PASSWORD"])
    admin = seed.Client("admin", env["ADMIN_PASSWORD"])
    pult = Pult(manager)
    try:
        workspaces = {w["name"]: w["fileId"] for w in pult.call("GET", "workspaces")["workspaces"]}
    except Failed as error:
        print(f"Pult does not answer as the manager: {error}")
        return NOT_CHECKED
    if seed.CURRENT not in workspaces:
        print(f"The current folder {seed.CURRENT} is missing: run python dev/seed.py.")
        return NOT_CHECKED
    workspace = workspaces[seed.CURRENT]
    if not pult.overview(workspace)["backendRunning"]:
        print("The container does not run: python backend/dev.py build, then register.")
        return NOT_CHECKED
    code = RED
    try:
        run(pult, admin, workspace)
        code = GREEN
    except Failed as error:
        print(f"Failed: {error}")
    finally:
        # Also after an error the run did not expect, which then fails the stage on its own.
        try:
            restore(admin)
        except Failed as error:
            print(f"Failed: {error}")
            code = RED
    return code


if __name__ == "__main__":
    sys.exit(main())
