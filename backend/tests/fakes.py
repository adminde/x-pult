# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
"""A user's files in memory, answering as nc_py_api's AsyncFilesAPI does."""

from __future__ import annotations

from dataclasses import dataclass, field
from pathlib import PurePosixPath
from urllib.parse import unquote

from nc_py_api import NextcloudException


@dataclass
class Info:
    size: int


@dataclass
class Node:
    user_path: str
    is_dir: bool
    info: Info


@dataclass
class Files:
    """Paths without a leading slash map to their content, folders to None."""

    tree: dict[str, bytes | None] = field(default_factory=dict)
    calls: list[tuple] = field(default_factory=list)

    def _node(self, path: str) -> Node:
        content = self.tree[path]
        return Node(path + ("/" if content is None else ""), content is None, Info(len(content or b"")))

    async def by_path(self, path: str) -> Node | None:
        # As nc_py_api does: a missing path raises instead of giving None.
        path = path.strip("/")
        if path not in self.tree:
            raise NextcloudException(404, reason="Not Found")
        return self._node(path)

    async def listdir(self, path: str, depth: int = 1) -> list[Node]:
        if path.strip("/") not in self.tree:
            raise NextcloudException(404, reason="Not Found")
        top = PurePosixPath(path.strip("/"))
        inside = [p for p in self.tree if PurePosixPath(p) != top and top in PurePosixPath(p).parents]
        if depth != -1:
            inside = [p for p in inside if len(PurePosixPath(p).parts) - len(top.parts) <= depth]
        return [self._node(p) for p in sorted(inside)]

    async def download2stream(self, path: str, fp) -> None:
        fp.write(self.tree[path.strip("/")])

    async def upload_stream(self, path: str, fp) -> None:
        self.calls.append(("upload", path))
        self.tree[path.strip("/")] = fp.read()

    async def makedirs(self, path: str, exist_ok: bool = False) -> None:
        self.calls.append(("makedirs", path))
        parts = PurePosixPath(path.strip("/")).parts
        for end in range(1, len(parts) + 1):
            self.tree.setdefault("/".join(parts[:end]), None)


    async def copy(self, source: str, target: str, overwrite: bool = False) -> None:
        self.calls.append(("copy", source, target))
        self.tree[target.strip("/")] = self.tree[source.strip("/")]

    async def move(self, source: str, target: str, overwrite: bool = False) -> None:
        self.calls.append(("move", source, target))
        source, target = source.strip("/"), target.strip("/")
        if target in self.tree and not overwrite:
            raise NextcloudException(412, reason="Precondition Failed")
        for path in [p for p in self.tree if p == source or p.startswith(source + "/")]:
            self.tree[target + path[len(source) :]] = self.tree.pop(path)

    async def delete(self, path: str, not_fail: bool = False) -> None:
        self.calls.append(("delete", path))
        path = path.strip("/")
        for inner in [p for p in self.tree if p == path or p.startswith(path + "/")]:
            del self.tree[inner]


class Session:
    """The SoundFonts of Pult, by name, behind the route the container fetches them from."""

    def __init__(self, soundfonts: dict[str, bytes]) -> None:
        self.soundfonts = soundfonts

    async def download2stream(self, url: str, fp) -> None:
        prefix = "/ocs/v2.php/apps/pult/api/v1/backend/soundfonts/"
        assert url.startswith(prefix)
        with open(fp, "wb") as file:
            file.write(self.soundfonts[unquote(url[len(prefix) :])])


class Nextcloud:
    def __init__(self, tree: dict[str, bytes | None], soundfonts: dict[str, bytes] | None = None) -> None:
        self.files = Files(tree)
        self.soundfonts = soundfonts or {}
        self._session = Session(self.soundfonts)
