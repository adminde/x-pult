#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
"""Gate of the repository, the one check before every push and merge.

Exit 0 green, 1 red, 2 environment error.

Stages:
  pre-commit   pre-commit on all files. Afterwards no untracked file may be left over.
  format       php-cs-fixer with Nextcloud's rules, as a dry run.
  static       Psalm on lib/.
  unit         PHPUnit, the unit suite with mocks.
  backend      pytest of the container in backend/, in its test image without MuseScore.
  build        npm ci and the production build of the frontend.
  integration  PHPUnit inside the local instance of dev/, against the seeded files.
  browser      Playwright against the local instance of dev/.
  container    tools/gates/container.py: build, distribute, check and archive the seeded
               piece in the deployed container, as the manager, and restore the files.

The PHP tools run in the composer:2 container, so the machine needs Docker but no PHP.
Without the local instance, integration, browser and container are "not checked", and so is
container without the deployed container, which never counts as green: the last line names
them.
"""

from __future__ import annotations

import argparse
import json
import os
import shutil
import subprocess
import sys
import time
import urllib.request
from collections.abc import Callable
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
COMPOSE = ["docker", "compose", "-f", str(ROOT / "dev" / "compose.yaml")]
STATUS_URL = "http://localhost:8080/status.php"

GREEN, RED, ENV, NOT_CHECKED = 0, 1, 2, 3
VERDICTS = {GREEN: "green", RED: "red", ENV: "environment error", NOT_CHECKED: "not checked"}


def run(command: list[str]) -> int:
    return subprocess.run(command, cwd=ROOT).returncode


def docker_ready() -> bool:
    if shutil.which("docker") is None:
        print("Docker is not installed.")
        return False
    if subprocess.run(["docker", "info"], capture_output=True).returncode != 0:
        print("Docker does not answer: start Docker first.")
        return False
    return True


def php(*args: str) -> list[str]:
    """A command in the composer:2 container with the repository as /app."""
    # On Linux the container writes vendor/ as the calling user, not as root.
    user = ["--user", f"{os.getuid()}:{os.getgid()}"] if hasattr(os, "getuid") else []
    return ["docker", "run", "--rm", *user, "-v", f"{ROOT.as_posix()}:/app", "-w", "/app", "composer:2", *args]


def php_stage(*args: str) -> int:
    if not docker_ready():
        return ENV
    if not (ROOT / "vendor" / "autoload.php").is_file():
        if run(php("composer", "install", "--no-interaction", "--no-progress")) != 0:
            return ENV
    return GREEN if run(php(*args)) == 0 else RED


def instance_ready() -> bool:
    try:
        with urllib.request.urlopen(STATUS_URL, timeout=3) as response:
            installed = json.load(response).get("installed") is True
    except (OSError, ValueError):
        installed = False
    if not installed:
        print(f"The local instance does not answer at {STATUS_URL}: see dev/README.md.")
        return False
    if not (ROOT / "dev" / ".env").is_file():
        print("dev/.env is missing: see dev/README.md.")
        return False
    return True


def stage_pre_commit() -> int:
    proc = subprocess.run([sys.executable, "-c", "import pre_commit"], capture_output=True)
    if proc.returncode != 0:
        print("pre-commit is not installed: python -m pip install pre-commit")
        return ENV
    if run([sys.executable, "-m", "pre_commit", "run", "--all-files"]) != 0:
        return RED
    untracked = subprocess.run(
        ["git", "ls-files", "--others", "--exclude-standard"],
        cwd=ROOT,
        capture_output=True,
        text=True,
    ).stdout.split()
    if untracked:
        print("Untracked files, add them to git or to .gitignore:")
        print("\n".join(untracked))
        return RED
    return GREEN


def stage_format() -> int:
    return php_stage("vendor/bin/php-cs-fixer", "fix", "--dry-run", "--diff")


def stage_static() -> int:
    return php_stage("vendor/bin/psalm", "--no-cache", "--no-progress")


def stage_unit() -> int:
    return php_stage("vendor/bin/phpunit", "-c", "tests/phpunit.xml", "--testsuite", "unit")


def stage_backend() -> int:
    if not docker_ready():
        return ENV
    backend = ROOT / "backend"
    if run(["docker", "build", "--target", "test", "-t", "pult-backend-test", str(backend)]) != 0:
        return RED
    return GREEN if run(["docker", "run", "--rm", "pult-backend-test"]) == 0 else RED


def stage_build() -> int:
    npm = shutil.which("npm")
    if npm is None:
        print("npm is not installed.")
        return ENV
    if run([npm, "ci", "--no-audit", "--no-fund"]) != 0:
        return RED
    return GREEN if run([npm, "run", "build"]) == 0 else RED


def stage_integration() -> int:
    if not docker_ready() or not instance_ready():
        return NOT_CHECKED
    command = [
        *COMPOSE, "exec", "-T", "-u", "www-data", "nextcloud", "php",
        "custom_apps/pult/vendor/bin/phpunit", "-c", "custom_apps/pult/tests/phpunit.xml",
        "--testsuite", "integration",
    ]  # fmt: skip
    return GREEN if run(command) == 0 else RED


def stage_browser() -> int:
    if not instance_ready():
        return NOT_CHECKED
    npx = shutil.which("npx")
    if npx is None:
        print("npx is not installed.")
        return ENV
    # The browser has to match the Playwright version npm ci installed; when it is there
    # already, this does nothing.
    if run([npx, "playwright", "install", "chromium"]) != 0:
        return ENV
    return GREEN if run([npx, "playwright", "test", "--reporter=line"]) == 0 else RED


def stage_container() -> int:
    if not docker_ready() or not instance_ready():
        return NOT_CHECKED
    return run([sys.executable, str(ROOT / "tools" / "gates" / "container.py")])


STAGES: dict[str, Callable[[], int]] = {
    "pre-commit": stage_pre_commit,
    "format": stage_format,
    "static": stage_static,
    "unit": stage_unit,
    "backend": stage_backend,
    "build": stage_build,
    "integration": stage_integration,
    "browser": stage_browser,
    "container": stage_container,
}


def overall(verdicts: list[str]) -> int:
    """Combine the verdicts of the stages into the exit code of the gate."""
    if "red" in verdicts:
        return RED
    if "environment error" in verdicts:
        return ENV
    return GREEN


def summary(results: list[tuple[str, str]], code: int) -> str:
    """Last line of the gate, naming every stage that was not checked."""
    line = {GREEN: "GREEN", RED: "RED", ENV: "ENVIRONMENT ERROR"}[code]
    open_stages = [name for name, verdict in results if verdict == "not checked"]
    if open_stages:
        noun = "stage" if len(open_stages) == 1 else "stages"
        line += f" ({len(open_stages)} {noun} not checked: {', '.join(open_stages)})"
    return line


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description="Gate of X-Pult.")
    parser.add_argument("--only", choices=list(STAGES), help="run this stage alone")
    only = parser.parse_args(argv).only
    results: list[tuple[str, str]] = []
    for name, stage in STAGES.items():
        if only is not None and name != only:
            continue
        print(f"== {name}", flush=True)
        start = time.monotonic()
        verdict = VERDICTS.get(stage(), "red")
        print(f"== {name}: {verdict} ({round(time.monotonic() - start, 1)} s)", flush=True)
        results.append((name, verdict))
    code = overall([verdict for _, verdict in results])
    print(summary(results, code))
    return code


if __name__ == "__main__":
    sys.exit(main())
