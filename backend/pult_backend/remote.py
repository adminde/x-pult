# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
"""The files of the user a job acts for, reached through WebDAV.

Paths are those of the user's files, with a leading slash, such as ``/Current/Etude``, kept as
``PurePosixPath`` so that they never touch the disk of the container. The listings are those of
X-Satz, so its plans work on them as on a local disk.
"""

from __future__ import annotations

import io
from urllib.parse import quote
from collections.abc import Iterable
from dataclasses import replace
from pathlib import Path, PurePosixPath

from nc_py_api import AsyncNextcloudApp, NextcloudException
from nc_py_api.files import FsNode
from xsatz.files import Entry, Listing
from xsatz.tags import ID3_HEADER, content_key, read_fingerprint, tag_size


# The routes of Pult for the container.
BASE = "/ocs/v2.php/apps/pult/api/v1/backend"


def path_of(node: FsNode) -> PurePosixPath:
    return PurePosixPath("/" + node.user_path.strip("/"))


def entry_of(path: PurePosixPath, node: FsNode) -> Entry:
    # As in xsatz.files.list_local, only files have a size.
    return Entry(path, folder=True) if node.is_dir else Entry(path, size=node.info.size)


def keyed(entry: Entry, data: bytes) -> Entry:
    """``entry`` with the key of ``data``, its content, and of an MP3 its fingerprint."""
    stamp = None
    if entry.path.suffix.lower() == ".mp3":
        size = tag_size(data[:ID3_HEADER])
        stamp = read_fingerprint(data[:size]) if size else None
    return replace(entry, key=content_key(data), fingerprint=stamp)


class Remote:
    def __init__(self, nc: AsyncNextcloudApp) -> None:
        self.nc = nc

    async def listing(self, paths: Iterable[PurePosixPath]) -> Listing:
        """Every path with all it holds, as ``xsatz.files.list_local`` lists a disk.

        A path that does not exist is left out, as on a disk.
        """
        entries: list[Entry] = []
        for path in paths:
            node = await self.node(path)
            if node is None:
                continue
            entries.append(entry_of(path, node))
            if node.is_dir:
                entries += [entry_of(path_of(inner), inner) for inner in await self.nc.files.listdir(str(path), depth=-1)]
        return Listing(entries)

    async def with_keys(self, listing: Listing, paths: Iterable[PurePosixPath]) -> Listing:
        """``listing`` with the keys of the files ``paths``, read from the server."""
        wanted = set(paths)
        entries = []
        for entry in listing:
            if entry.path in wanted and not entry.folder and entry.key is None:
                entry = keyed(entry, await self.read(entry.path))
            entries.append(entry)
        return Listing(entries)

    async def read(self, path: PurePosixPath) -> bytes:
        buffer = io.BytesIO()
        await self.nc.files.download2stream(str(path), buffer)
        return buffer.getvalue()

    async def node(self, path: PurePosixPath) -> FsNode | None:
        """The file or folder at ``path``, None when there is none."""
        # by_path of nc_py_api raises the 404 of WebDAV for a missing path instead of giving None.
        try:
            return await self.nc.files.by_path(str(path))
        except NextcloudException as error:
            if error.status_code == 404:
                return None
            raise

    async def exists(self, path: PurePosixPath) -> bool:
        return await self.node(path) is not None

    async def download(self, path: PurePosixPath, target: Path) -> None:
        with target.open("wb") as file:
            await self.nc.files.download2stream(str(path), file)

    async def upload(self, source: Path, path: PurePosixPath) -> None:
        with source.open("rb") as file:
            await self.nc.files.upload_stream(str(path), file)

    async def write(self, data: bytes, path: PurePosixPath) -> None:
        await self.nc.files.upload_stream(str(path), io.BytesIO(data))

    async def makedirs(self, path: PurePosixPath) -> None:
        await self.nc.files.makedirs(str(path), exist_ok=True)

    async def copy(self, source: PurePosixPath, target: PurePosixPath) -> None:
        await self.nc.files.copy(str(source), str(target), overwrite=True)

    async def move(self, source: PurePosixPath, target: PurePosixPath) -> None:
        await self.nc.files.move(str(source), str(target))

    async def delete(self, path: PurePosixPath) -> None:
        await self.nc.files.delete(str(path))

    async def soundfont(self, name: str, target: Path) -> None:
        # The SoundFont comes as the raw file, not as OCS, which nc_py_api downloads only
        # through its session.
        await self.nc._session.download2stream(f"{BASE}/soundfonts/{quote(name, safe='')}", target)
