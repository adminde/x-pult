# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
import asyncio

from pult_backend.main import create_app, enabled


def test_the_app_serves_the_lifecycle_of_appapi_and_no_init():
    paths = {route.path for route in create_app().routes}

    assert {"/heartbeat", "/enabled"} <= paths
    # Without /init AppAPI enables the app right after the heartbeat.
    assert "/init" not in paths


def test_enabling_and_disabling_never_fail():
    assert asyncio.run(enabled(True, None)) == ""
    assert asyncio.run(enabled(False, None)) == ""
