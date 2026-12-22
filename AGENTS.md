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

The gate runs pre-commit, php-cs-fixer, Psalm, PHPUnit (unit), the frontend build, PHPUnit
inside the local instance (integration) and Playwright (browser). Without the local instance
the last two are "not checked", which never counts as green. The commit hook runs the file
checks, the push hook the whole gate, and the CI (`.github/workflows/ci.yml`) the same gate
on Linux, where integration and browser are "not checked".

### Always

- Write everything in English: code, comments, tests, docs, commits, branches
  ([ADR 0002](docs/adr/0002-english-as-the-only-repository-language.md)). German exists only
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
- Anything that contradicts an ADR. A changed decision gets a new record.

### Never

- Put band data into the repository: scores, recordings, the logo, names of pieces, sections,
  parts or people, credentials, or files derived from them
  ([ADR 0003](docs/adr/0003-public-repository-without-band-data.md)). Seed and test data use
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

## Architecture

X-Pult is a Nextcloud PHP app with a Vue frontend
([ADR 0004](docs/adr/0004-php-app-for-the-pages-exapp-for-the-work.md)). It reads files through
Nextcloud's file API as the logged-in user, so a member sees exactly the section folders that
are shared with them, under whatever name they gave the share. It needs no database table:
the settings live in the app config, logo and cover in the app data. Admins set who reads,
who manages and the sound; managers add current folders from their own files and set up
each of them in Pult ([ADR 0006](docs/adr/0006-settings-in-two-levels-kept-in-nextcloud.md)).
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
tests/unit/          # PHPUnit with mocks, runs anywhere
tests/integration/   # PHPUnit inside the dev instance, real files
playwright/          # browser tests against the dev instance
dev/                 # local Nextcloud with invented seed data
```

A later step adds a container (Nextcloud ExApp) under `backend/` that runs X-Satz and
MuseScore to build, distribute and archive pieces. The member page never depends on it.

## Current phase: step 2 – the settings

Step 1, the member page, is done: a member opens "Pult", picks a section in the sidebar, sees
its pieces as a flat list and opens one piece on one page with its PDFs and its recordings.

Goal of step 2: everything X-Satz needs is set in Nextcloud. Admins choose readers, managers
and the sound; managers add their current folders and set up their sections, groups, names,
design and tags in Pult. Without readers configured, only Nextcloud admins and managers can
read. The next step builds the container that runs X-Satz with these settings.
