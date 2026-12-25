# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
"""Fill the local instance with invented users, section folders and files.

Every name here is invented, because the repository is public and holds no band data. The
script only adds what is missing, so running it again changes nothing. It needs the instance
of dev/compose.yaml up and installed and reads its passwords from dev/.env.
"""

from __future__ import annotations

import base64
import json
import re
import subprocess
import sys
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

DEV = Path(__file__).resolve().parent
BASE_URL = "http://localhost:8080"

# The deploy daemon of HaRP in dev/compose.yaml, which runs the container of backend/.
DAEMON = "dev_harp"

USERS = ["member1", "member2", "member3", "conductor", "manager"]
GROUPS = {
    "members": ["member1", "member2", "conductor"],
    "trumpet-1": ["member1", "member3"],
    "percussion": ["member2"],
    "conductors": ["conductor"],
}
# Section folder, group it is shared with (None: nobody), files by subfolder.
SECTIONS = {
    "Trumpet 1": (
        "trumpet-1",
        {
            "Sheets": [
                "March - Trumpet 1.pdf",
                "March - Trumpet 1 (Bb).pdf",
                "Ännchen & Co #2 - Trumpet 1.pdf",
                "Warm-up.pdf",
            ],
            "Audio": [
                "March - Trumpet 1.mp3",
                "March - Full band.mp3",
                "March - Trumpet 1 (slow).mp3",
                "March - Trumpet 1.mid",
            ],
            "Video": [],
            "": ["notes.txt", ".hidden.pdf"],
        },
    ),
    "Percussion": (
        "percussion",
        {
            "Sheets": ["March - Toms.pdf", "Polka_Hi-Hat.pdf"],
            "Audio": ["March - Full band.mp3"],
            "Video": ["March - Toms.mp4"],
        },
    ),
    "Conductor": (
        "conductors",
        {
            "Sheets": ["March - Score.pdf", "Overture - Score.pdf"],
            "Audio": ["March - Full band.mp3", "Overture - Full band.mp3"],
            "Video": [],
        },
    ),
    # A section without pieces, which only the admin sees.
    "Flutes": (None, {"Sheets": [], "Audio": [], "Video": []}),
}
# The app settings the browser tests expect: members read, the manager manages, the folder
# Sections is a current folder with every section above, and Current a second one.
READ_GROUPS = ["members"]
MANAGE_USERS = ["manager"]
# The manager can write to the whole folder Sections, as to a team folder, and has a folder
# of their own that the browser tests make a current folder and end again.
MANAGER_FOLDER = "Rehearsals"
# The second current folder, which holds a piece for the container to build, distribute and
# archive, and the archive it goes to. The manager can write to both, as to team folders.
CURRENT = "Current"
ARCHIVE = "Archive"
PIECE = "Etude"
# The folder inside the piece that holds its MusicXML.
DATA = "Data"
# The sections of the current folder, in folders of their own so that the jobs never touch the
# sections the browser tests read: the part of the piece and the score with the band.
DESKS = "Desks"
CURRENT_SECTIONS = {"Front desk": (["Trumpet 1"], []), "Score desk": ([], ["score", "band"])}
# PDFs with more than one page, for the views that show two pages side by side.
PDF_PAGES = {"Overture - Score.pdf": 3}
# A full score in landscape, for the tiles that take two fields.
LANDSCAPE_PDFS = {"March - Score.pdf"}
# PDFs that are a scanned image instead of text, like sheets a band scans from paper.
SCANNED_PDFS = {"Polka_Hi-Hat.pdf"}
# Nextcloud puts this video into every new account, so the seed needs no video of its own.
SAMPLE_VIDEO = "Nextcloud intro.mp4"
# A member may rename a share they received; the app has to follow the member's own path.
RENAMED_SHARES = {"member2": ("Percussion", "My drums")}


def read_env() -> dict[str, str]:
    path = DEV / ".env"
    if not path.is_file():
        sys.exit("dev/.env is missing: copy dev/.env.example and fill it in")
    env = {}
    for line in path.read_text(encoding="utf-8").splitlines():
        line = line.strip()
        if line and not line.startswith("#") and "=" in line:
            key, value = line.split("=", 1)
            env[key.strip()] = value.strip()
    return env


def occ(*args: str, env: dict[str, str] | None = None, check: bool = True) -> subprocess.CompletedProcess:
    command = ["docker", "compose", "-f", str(DEV / "compose.yaml"), "exec", "-T", "-u", "www-data"]
    for key, value in (env or {}).items():
        command += ["-e", f"{key}={value}"]
    command += ["nextcloud", "php", "occ", *args]
    return subprocess.run(command, capture_output=True, text=True, encoding="utf-8", check=check)


class Client:
    def __init__(self, user: str, password: str) -> None:
        self.user = user
        token = base64.b64encode(f"{user}:{password}".encode()).decode()
        self.headers = {"Authorization": f"Basic {token}", "OCS-APIRequest": "true"}

    def request(self, method: str, url: str, data: bytes | None = None, headers: dict | None = None) -> tuple[int, bytes]:
        req = urllib.request.Request(BASE_URL + url, data=data, method=method, headers={**self.headers, **(headers or {})})
        try:
            with urllib.request.urlopen(req) as response:
                return response.status, response.read()
        except urllib.error.HTTPError as error:
            return error.code, error.read()

    def dav_url(self, path: str) -> str:
        quoted = "/".join(urllib.parse.quote(part) for part in path.strip("/").split("/"))
        return f"/remote.php/dav/files/{urllib.parse.quote(self.user)}/{quoted}"

    def exists(self, path: str) -> bool:
        status, _ = self.request("PROPFIND", self.dav_url(path), headers={"Depth": "0"})
        return status == 207

    def file_id(self, path: str) -> int:
        body = b'<d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>'
        status, response = self.request("PROPFIND", self.dav_url(path), data=body, headers={"Depth": "0"})
        match = re.search(rb"<oc:fileid>(\d+)</oc:fileid>", response)
        if status != 207 or match is None:
            sys.exit(f"no file id for {path}: {status}")
        return int(match.group(1))

    def mkdir(self, path: str) -> bool:
        if self.exists(path):
            return False
        status, body = self.request("MKCOL", self.dav_url(path))
        if status != 201:
            sys.exit(f"MKCOL {path} failed with {status}: {body[:200]!r}")
        return True

    def upload(self, path: str, content: bytes) -> bool:
        if self.exists(path):
            return False
        status, body = self.request("PUT", self.dav_url(path), data=content)
        if status not in (201, 204):
            sys.exit(f"PUT {path} failed with {status}: {body[:200]!r}")
        return True

    def copy(self, source: str, target: str) -> bool:
        if self.exists(target) or not self.exists(source):
            return False
        status, body = self.request("COPY", self.dav_url(source), headers={"Destination": BASE_URL + self.dav_url(target)})
        if status not in (201, 204):
            sys.exit(f"COPY {source} failed with {status}: {body[:200]!r}")
        return True

    def move(self, source: str, target: str) -> bool:
        if self.exists(target) or not self.exists(source):
            return False
        status, body = self.request("MOVE", self.dav_url(source), headers={"Destination": BASE_URL + self.dav_url(target)})
        if status not in (201, 204):
            sys.exit(f"MOVE {source} failed with {status}: {body[:200]!r}")
        return True

    def share(self, path: str, share_type: int, share_with: str, permissions: int) -> bool:
        query = urllib.parse.urlencode({"path": path, "format": "json"})
        status, body = self.request("GET", f"/ocs/v2.php/apps/files_sharing/api/v1/shares?{query}")
        if status == 200 and any(s["share_with"] == share_with for s in json.loads(body)["ocs"]["data"]):
            return False
        data = urllib.parse.urlencode(
            {"path": path, "shareType": share_type, "shareWith": share_with, "permissions": permissions}
        ).encode()
        status, body = self.request(
            "POST",
            "/ocs/v2.php/apps/files_sharing/api/v1/shares?format=json",
            data=data,
            headers={"Content-Type": "application/x-www-form-urlencoded"},
        )
        if status != 200:
            sys.exit(f"sharing {path} with {share_with} failed with {status}: {body[:300]!r}")
        return True


SHARE_USER = 0
SHARE_GROUP = 1
ALL_PERMISSIONS = 31


def set_app_config(key: str, value: list | dict) -> bool:
    current = occ("config:app:get", "pult", key, "--output=json", check=False)
    if current.returncode == 0:
        stored = json.loads(current.stdout or "null")
        # occ prints an array value as a JSON string that holds the JSON of the array.
        if (json.loads(stored) if isinstance(stored, str) else stored) == value:
            return False
    occ("config:app:set", "pult", key, "--type=array", f"--value={json.dumps(value)}")
    return True


def register_daemon(env: dict[str, str]) -> bool:
    """Register HaRP as the default deploy daemon, as AIO does with its HaRP container.

    The image of the container is built locally under its name on GHCR, so the daemon takes
    images of ghcr.io from the local Docker instead of pulling them.
    """
    changed = False
    # NEXTCLOUD_TRUSTED_DOMAINS of the compose file counts only when Nextcloud installs itself.
    trusted = json.loads(occ("config:system:get", "trusted_domains", "--output=json").stdout or "[]")
    if "nextcloud" not in trusted:
        occ("config:system:set", "trusted_domains", str(len(trusted)), "--value=nextcloud")
        changed = True
    # Without any daemon the command answers in plain text even when asked for JSON.
    if not re.search(rf"\b{DAEMON}\b", occ("app_api:daemon:list").stdout):
        occ(
            "app_api:daemon:register", DAEMON, "HaRP (dev)", "docker-install", "http",
            "appapi-harp:8780", "http://nextcloud", "--net", "pult-dev_default", "--harp",
            "--harp_frp_address", "appapi-harp:8782", "--harp_shared_key", env["HARP_KEY"],
            "--set-default",
        )
        changed = True
    if "ghcr.io" not in occ("app_api:daemon:registry:list", DAEMON).stdout:
        occ("app_api:daemon:registry:add", DAEMON, "--registry-from", "ghcr.io", "--registry-to", "local")
        changed = True
    return changed


def musicxml(title: str, part: str) -> bytes:
    """An invented piece of four bars for one part, in C, to build in the container."""
    bars = ["CDEF", "GFED", "CEGE", "C"]
    measures = []
    for number, steps in enumerate(bars):
        # Four quarters, or one whole note in the last bar.
        kind, duration = ("quarter", 1) if len(steps) == 4 else ("whole", 4)
        notes = "".join(
            f"<note><pitch><step>{step}</step><octave>5</octave></pitch><duration>{duration}</duration>"
            f"<type>{kind}</type></note>"
            for step in steps
        )
        attributes = (
            "<attributes><divisions>1</divisions><key><fifths>0</fifths></key><time><beats>4</beats>"
            "<beat-type>4</beat-type></time><clef><sign>G</sign><line>2</line></clef></attributes>"
            if number == 0
            else ""
        )
        measures.append(f'<measure number="{number + 1}">{attributes}{notes}</measure>')
    return (
        '<?xml version="1.0" encoding="UTF-8"?>\n<score-partwise version="4.0">'
        f"<work><work-title>{title}</work-title></work>"
        f'<part-list><score-part id="P1"><part-name>{part}</part-name></score-part></part-list>'
        f'<part id="P1">{"".join(measures)}</part></score-partwise>\n'
    ).encode()


def pdf(text: str, pages: int = 1, landscape: bool = False) -> bytes:
    """An A4 PDF whose pages show the file name and their number, so a test can see which
    file and which page opened."""
    escaped = text.replace("\\", "\\\\").replace("(", "\\(").replace(")", "\\)")
    width, height = (842, 595) if landscape else (595, 842)
    # Objects 1 and 2 are the catalog and the page tree, 3 the font, then a page and its
    # content stream for every page.
    page_ids = [4 + 2 * index for index in range(pages)]
    objects = [
        b"<< /Type /Catalog /Pages 2 0 R >>",
        b"<< /Type /Pages /Kids [%s] /Count %d >>" % (b" ".join(b"%d 0 R" % i for i in page_ids), pages),
        b"<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>",
    ]
    for number, page_id in enumerate(page_ids, start=1):
        stream = f"BT /F1 24 Tf 72 {height - 82} Td ({escaped} - page {number}) Tj ET".encode("cp1252")
        objects.append(
            b"<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %d %d] /Contents %d 0 R /Resources << /Font << /F1 3 0 R >> >> >>"
            % (width, height, page_id + 1)
        )
        objects.append(b"<< /Length %d >>\nstream\n" % len(stream) + stream + b"\nendstream")
    return pdf_from_objects(objects)


def pdf_from_objects(objects: list[bytes]) -> bytes:
    """A PDF file of the given objects, numbered from 1, the first being the catalog."""
    out = bytearray(b"%PDF-1.4\n")
    offsets = []
    for number, body in enumerate(objects, start=1):
        offsets.append(len(out))
        out += b"%d 0 obj\n" % number + body + b"\nendobj\n"
    xref = len(out)
    out += b"xref\n0 %d\n0000000000 65535 f \n" % (len(objects) + 1)
    for offset in offsets:
        out += b"%010d 00000 n \n" % offset
    out += b"trailer\n<< /Size %d /Root 1 0 R >>\nstartxref\n%d\n%%%%EOF\n" % (len(objects) + 1, xref)
    return bytes(out)


def scanned_pdf() -> bytes:
    """An A4 PDF whose only content is a black and white image, compressed as CCITT Group 4
    like the output of a scanner, and showing a broad black stripe down the middle."""
    # 8 x 8 pixels, every row white 2, black 4, white 2. The first row is coded against an
    # all white line in horizontal mode (001, white run 2: 0111, black run 4: 011), then the
    # end of the line in vertical mode (1). Every further row equals the one above, which is
    # three vertical codes (111). The end of block is two end of line codes.
    bits = "001" + "0111" + "011" + "1" + "111" * 7 + "000000000001" * 2
    bits += "0" * (-len(bits) % 8)
    data = bytes(int(bits[i : i + 8], 2) for i in range(0, len(bits), 8))
    image = (
        b"<< /Type /XObject /Subtype /Image /Width 8 /Height 8 /ColorSpace /DeviceGray"
        b" /BitsPerComponent 1 /Filter /CCITTFaxDecode /DecodeParms << /K -1 /Columns 8 /Rows 8 >>"
        b" /Length %d >>\nstream\n" % len(data) + data + b"\nendstream"
    )
    stream = b"q 595 0 0 842 0 0 cm /Im1 Do Q"
    return pdf_from_objects([
        b"<< /Type /Catalog /Pages 2 0 R >>",
        b"<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
        b"<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R"
        b" /Resources << /XObject << /Im1 5 0 R >> >> >>",
        b"<< /Length %d >>\nstream\n" % len(stream) + stream + b"\nendstream",
        image,
    ])


def mp3(seconds: int = 3) -> bytes:
    """Silent MPEG-1 Layer III, 128 kbit/s, 44.1 kHz: a header and zeroed side information
    decode to silence, and each frame lasts 1152 samples."""
    frame = b"\xff\xfb\x90\x00" + bytes(417 - 4)
    return frame * (seconds * 44100 // 1152 + 1)


def content(name: str, env: dict[str, str]) -> bytes | None:
    suffix = name.rsplit(".", 1)[-1].lower()
    if suffix == "pdf":
        return scanned_pdf() if name in SCANNED_PDFS else pdf(name, PDF_PAGES.get(name, 1), name in LANDSCAPE_PDFS)
    if suffix == "mp3":
        return mp3()
    if suffix == "mp4":
        # None means: copy the sample video of the instance instead.
        video = env.get("SEED_VIDEO_PATH", "")
        return Path(video).read_bytes() if video else None
    return f"{name}\n".encode()


def main() -> int:
    # The Windows console may not encode the umlauts of the seeded names.
    sys.stdout.reconfigure(errors="replace")
    env = read_env()
    changes = []

    if register_daemon(env):
        changes.append(f"deploy daemon {DAEMON}")

    existing_users = json.loads(occ("user:list", "--output=json").stdout)
    for user in USERS:
        if user not in existing_users:
            occ("user:add", "--password-from-env", user, env={"OC_PASS": env["MEMBER_PASSWORD"]})
            changes.append(f"user {user}")

    existing_groups = json.loads(occ("group:list", "--output=json").stdout)
    for group, members in GROUPS.items():
        if group not in existing_groups:
            occ("group:add", group)
            changes.append(f"group {group}")
        for user in members:
            if user not in existing_groups.get(group, []):
                occ("group:adduser", group, user)
                changes.append(f"{user} in {group}")

    admin = Client("admin", env["ADMIN_PASSWORD"])
    if admin.mkdir("Sections"):
        changes.append("Sections")
    for section, (group, folders) in SECTIONS.items():
        root = f"Sections/{section}"
        if admin.mkdir(root):
            changes.append(root)
        for folder, files in folders.items():
            folder_path = f"{root}/{folder}" if folder else root
            if folder and admin.mkdir(folder_path):
                changes.append(folder_path)
            for name in files:
                path = f"{folder_path}/{name}"
                data = content(name, env)
                added = admin.copy(SAMPLE_VIDEO, path) if data is None else admin.upload(path, data)
                if added:
                    changes.append(path)
        # Read only, as members get their section folders.
        if group and admin.share(f"/{root}", SHARE_GROUP, group, 1):
            changes.append(f"share {root} with {group}")

    for user, (source, target) in RENAMED_SHARES.items():
        if Client(user, env["MEMBER_PASSWORD"]).move(source, target):
            changes.append(f"{user} renamed {source} to {target}")

    if admin.share("/Sections", SHARE_USER, "manager", ALL_PERMISSIONS):
        changes.append("share Sections with manager")
    if Client("manager", env["MEMBER_PASSWORD"]).mkdir(MANAGER_FOLDER):
        changes.append(f"manager's {MANAGER_FOLDER}")

    desks = [f"{DESKS}/{name}" for name in CURRENT_SECTIONS]
    for folder in (CURRENT, f"{CURRENT}/{PIECE}", f"{CURRENT}/{PIECE}/{DATA}", ARCHIVE, DESKS, *desks):
        if admin.mkdir(folder):
            changes.append(folder)
    if admin.upload(f"{CURRENT}/{PIECE}/{DATA}/{PIECE}.musicxml", musicxml(PIECE, "Trumpet 1")):
        changes.append(f"{CURRENT}/{PIECE}/{DATA}/{PIECE}.musicxml")
    for folder in (CURRENT, ARCHIVE, DESKS):
        if admin.share(f"/{folder}", SHARE_USER, "manager", ALL_PERMISSIONS):
            changes.append(f"share {folder} with manager")

    current = admin.file_id("Sections")
    # In the shape the app saves, so that a test that restores the settings leaves nothing
    # for the next run of the seed to do.
    workspace = {
        "archiveFolder": None,
        "sections": [
            {
                "fileId": admin.file_id(f"Sections/{name}"),
                "name": name,
                "parts": [],
                "files": [],
                "groups": [],
                "flat": True,
            }
            for name in SECTIONS
        ],
        "groups": [],
        "missing": [],
        "names": {
            "musicxmlPath": "",
            "pdfPath": "",
            "audioPath": "",
            "videoPath": "",
            "scoreName": "",
            "bandName": "",
        },
        "output": {"mscz": False, "midi": False},
        "theme": {"color": "", "rules": False},
        "tags": {"album": "", "artist": "", "albumArtist": "", "genre": ""},
    }
    second = admin.file_id(CURRENT)
    pieces = {
        **workspace,
        "archiveFolder": admin.file_id(ARCHIVE),
        "sections": [
            {
                "fileId": admin.file_id(f"{DESKS}/{name}"),
                "name": name,
                "parts": parts,
                "files": files,
                "groups": [],
                "flat": True,
            }
            for name, (parts, files) in CURRENT_SECTIONS.items()
        ],
        "names": {
            "musicxmlPath": DATA,
            "pdfPath": "Sheets",
            "audioPath": "Audio",
            "videoPath": "Video",
            "scoreName": "Score",
            "bandName": "Full band",
        },
        # Invented tags, so that the distribution writes tags into the MP3s it copies.
        "tags": {"album": "Rehearsal", "artist": "Dev band", "albumArtist": "Dev band", "genre": "Brass band"},
    }
    settings = [
        set_app_config("read_groups", READ_GROUPS),
        set_app_config("read_users", []),
        set_app_config("manage_groups", []),
        set_app_config("manage_users", MANAGE_USERS),
        set_app_config("current_folders", [current, second]),
        set_app_config(f"workspace_{current}", workspace),
        set_app_config(f"workspace_{second}", pieces),
    ]
    # The list of sections of the first version, which the current folder replaces.
    if occ("config:app:delete", "pult", "sections", "--error-if-not-exists", check=False).returncode == 0:
        settings.append(True)
    if any(settings):
        changes.append("app settings")

    print("\n".join(f"added {change}" for change in changes) if changes else "nothing to do")
    return 0


if __name__ == "__main__":
    sys.exit(main())
