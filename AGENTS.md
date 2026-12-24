# X-Pult

Nextcloud app of the Guggenmusik X-Treme (everything of ours is called X-…, that is tradition).
The members of the band take their sheets and practice recordings from section folders in
Nextcloud. X-Pult gives them one entry point: the page "Pieces" lists every piece of the
sections a member can see, without folders, and shows each piece on one page with its PDFs and
its recordings. Later it also builds, distributes and archives pieces with
[X-Satz](https://github.com/adminde/x-satz), the score engraving tool of the band.

This file is the shared guide for all coding agents. `CLAUDE.md` only imports it, so changes
belong here. The repository is public. Default branch: `main`.

| Read                            | When                                             |
| ------------------------------- | ------------------------------------------------ |
| [README.md](README.md)          | Installing and using the app as an admin         |
| [docs/adr/](docs/adr/README.md) | Why things are the way they are                  |
| [dev/README.md](dev/README.md)  | The local Nextcloud for development and tests    |

## Commands

The local instance is described in [dev/README.md](dev/README.md). There is no PHP on the
development machine: Composer, PHPUnit, Psalm and php-cs-fixer run in the `composer:2`
container.

```
python -m venv .venv && .venv\Scripts\activate   # once per clone, for pre-commit only
python -m pip install pre-commit
pre-commit install                               # hooks for commit and push
python tools/gates/check.py                      # the gate. 0 green, 1 red, 2 environment error
python tools/gates/check.py --only unit          # one stage alone
```

The gate runs pre-commit, php-cs-fixer, Psalm, PHPUnit (unit), pytest of the container in its
test image (backend), the frontend build, PHPUnit inside the local instance (integration),
Playwright (browser) and a run of build, distribution, check and archive in the deployed
container (container). Without the local instance the last three are "not checked", and so
is container without the deployed container, which never counts as green. The commit hook
runs the file checks, the push hook the whole gate, and the CI (`.github/workflows/ci.yml`)
the same gate on Linux, where integration, browser and container are "not checked". A tag
`vX.Y.Z` builds the image of the container and pushes it to GHCR (`.github/workflows/image.yml`).

### Always

- Write everything in English: code, comments, tests, docs, commits, branches
  ([ADR 0002](docs/adr/0002-what-the-public-repository-holds.md)). German exists only
  as the translation in `l10n/`.
- Present a short plan first and wait for the OK. Ask when a source contradicts the task
  instead of deviating silently.
- Work on `feature/<name>`, `fix/<name>` or `chore/<name>` and bring it into `main` only
  through a pull request.
- Read `git status` before every `git add` and stage your own files one by one, never with
  `git add -A` or `git add .`.
- Write commit messages as one English sentence in the imperative, subject at most 72
  characters, for example `List the sections a member can see`. One commit per coherent change.
- Give new code tests: PHPUnit for PHP, Playwright for what a user sees. Look at the pages
  before and after every change of the interface.
- Invent nothing: no measurements, figures or data that were not collected. Claim nothing you
  have not seen: green tests are no acceptance.
- Propose an ADR when a decision matches the triggers in [docs/adr/README.md](docs/adr/README.md).
- Build only what the current task needs. Delete dead code.

### Ask first

- Committing, pushing, opening a pull request and merging it.
- Adding, removing or raising a dependency, a container image or a pinned version.
- Anything that contradicts an ADR. A reversed or replaced decision gets a new record, a
  refined or extended one an amendment that the maintainer approves
  ([ADR 0001](docs/adr/0001-record-architecture-decisions.md)).

### Never

- Put band data into the repository: scores, recordings, the logo, names of pieces, sections,
  parts or people, credentials, or files derived from them
  ([ADR 0002](docs/adr/0002-what-the-public-repository-holds.md)). Seed and test data use
  invented names only.
- Develop or test against the band's Nextcloud or its section folders. Development runs only
  against the local instance in `dev/`.
- Commit working documents: drafts, plans, step lists, status notes, session notes. Only
  documentation of how X-Pult is built and used and ADRs belong here.
- Skip hooks with `--no-verify` or `-n`.
- Add dependencies that are not free software.
- Build ahead of a future need: no speculative abstractions, unused parameters or settings
  nobody sets.

### Comments

A comment explains why the code looks the way it does: the decision, the constraint or the
non obvious context. It must make sense without the session, chat or review that produced
it. No work in progress notes, no addressing the user or a reviewer, no change history, no
TODO or FIXME. Comments and docs are full sentences. If a comment has no real value, delete it.

Name an ADR by its number only in the documentation and in this file, never in code,
comments, docstrings, tests, configuration or messages, and an ADR of X-Satz never by its
number ([ADR 0001](docs/adr/0001-record-architecture-decisions.md)). A number means nothing
to their reader and points to the wrong decision once records are merged. Nor point to a
decision in words, such as "as decided". State the reason itself instead.

## Architecture

X-Pult is a Nextcloud PHP app with a Vue frontend
([ADR 0004](docs/adr/0004-a-php-app-for-the-pages-a-container-for-the-work.md)). It reads files through
Nextcloud's file API as the logged-in user, so a member sees exactly the section folders that
are shared with them, under whatever name they gave the share. The settings live in the app
config, logo, cover and SoundFonts in the app data, and the jobs of the managers in the table
`pult_jobs`. Admins set who reads,
who manages and the sound; managers add current folders from their own files and set up
each of them in Pult ([ADR 0005](docs/adr/0005-settings-in-two-levels-kept-in-nextcloud.md)).
There is no `x-satz.conf`: `XSatzSettings` hands X-Satz the settings in the shape of its
`settings_from_dict`.

```
appinfo/info.xml     # manifest: id pult, namespace XPult, Nextcloud versions
lib/AppInfo/         # bootstrap, the navigation entry for readers only
lib/Controller/      # page, JSON API for the page, admin settings, current folders
lib/Service/         # piece names, settings and their checks, access, catalog, hand-over
lib/Settings/        # admin section "X-Pult"
src/                 # Vue frontend, built with Vite into js/; manage/ and settings/ forms
templates/           # server-rendered page frames
l10n/                # German translation
backend/             # the container pult_backend: Python with X-Satz and MuseScore, its tests
tests/unit/          # PHPUnit with mocks, runs anywhere
tests/integration/   # PHPUnit inside the dev instance, real files
playwright/          # browser tests against the dev instance
dev/                 # local Nextcloud with invented seed data
tools/gates/         # the gate, check.py, and its end-to-end run of the container
```

The container `pult_backend` (a Nextcloud ExApp under `backend/`) runs X-Satz and MuseScore
to build, distribute and archive pieces. It takes the jobs managers start on the management
page from Pult and works on the files through WebDAV as the manager who started them
([ADR 0004](docs/adr/0004-a-php-app-for-the-pages-a-container-for-the-work.md)). The member
page never depends on it.

## Current phase: step 3 – the container

Step 1, the member page, and step 2, the settings, are done: members read their pieces in
"Pult", admins set readers, managers and the sound, and managers set up their current folders
in Pult.

Goal of step 3: a manager builds, distributes and archives the pieces of a current folder from
the management page. The container `pult_backend` does the work with X-Satz and MuseScore as
the manager who started the job; distributing and archiving show a preview that the manager
confirms. A manager uploads the MusicXML of a new piece or of a new version there, and the
admin uploads the SoundFonts the sound plays.
