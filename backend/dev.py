#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
"""The container on the local instance of dev/.

    python backend/dev.py build       the image, under its name on GHCR
    python backend/dev.py test        the tests of the package, without MuseScore
    python backend/dev.py register    install the container in the local instance
    python backend/dev.py update      redeploy it after <version> and <image-tag> grew
    python backend/dev.py unregister  remove it
    python backend/dev.py logs        follow its log

The daemon dev_harp takes images of ghcr.io from the local Docker, so a built image runs
without any registry.
"""

from __future__ import annotations

import re
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
IMAGE = "ghcr.io/adminde/x-pult-backend"
NEXTCLOUD = "pult-dev-nextcloud-1"
MANIFEST = "/tmp/pult_backend.xml"


def manifest(tag: str) -> str:
    match = re.search(rf"<{tag}>(.*?)</{tag}>", (HERE / "appinfo" / "info.xml").read_text(encoding="utf-8"))
    if match is None:
        sys.exit(f"appinfo/info.xml has no <{tag}>")
    return match.group(1)


def run(*command: str, check: bool = True) -> int:
    return subprocess.run(command, cwd=HERE, check=check).returncode


def occ(*args: str, check: bool = True) -> int:
    return run("docker", "exec", "-u", "www-data", NEXTCLOUD, "php", "occ", *args, check=check)


def copy_manifest() -> None:
    run("docker", "cp", str(HERE / "appinfo" / "info.xml"), f"{NEXTCLOUD}:{MANIFEST}")


def main(argv: list[str]) -> int:
    command = argv[0] if argv else ""
    if command == "build":
        if manifest("version") != manifest("image-tag"):
            sys.exit("<version> and <image-tag> of appinfo/info.xml differ; AppAPI deploys <image-tag>")
        return run("docker", "build", "-t", f"{IMAGE}:{manifest('image-tag')}", ".")
    if command == "test":
        run("docker", "build", "--target", "test", "-t", "pult-backend-test", ".")
        return run("docker", "run", "--rm", "pult-backend-test", check=False)
    if command == "register":
        copy_manifest()
        occ("app_api:app:unregister", "pult_backend", "--force", "--silent", check=False)
        return occ("app_api:app:register", "pult_backend", "dev_harp", "--info-xml", MANIFEST, "--wait-finish")
    if command == "update":
        copy_manifest()
        return occ("app_api:app:update", "pult_backend", "--info-xml", MANIFEST, "--wait-finish")
    if command == "unregister":
        return occ("app_api:app:unregister", "pult_backend", "--force")
    if command == "logs":
        return run("docker", "logs", "-f", "nc_app_pult_backend", check=False)
    sys.exit(__doc__)


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
