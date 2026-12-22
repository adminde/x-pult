# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
"""The app AppAPI starts: the lifecycle endpoints of the ExApp contract.

Nobody but AppAPI reaches the container, so it serves no routes of its own.
"""

from __future__ import annotations

from fastapi import FastAPI
from nc_py_api import NextcloudApp
from nc_py_api.ex_app import run_app, set_handlers


def enabled(enabled: bool, nc: NextcloudApp) -> str:
    return ""


def create_app() -> FastAPI:
    app = FastAPI()
    set_handlers(app, enabled, default_init=False)
    return app


if __name__ == "__main__":
    run_app(create_app(), log_level="info")
