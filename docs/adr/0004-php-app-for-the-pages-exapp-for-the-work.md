# 0004. A PHP app for the pages, an ExApp for the work

Date: 2026-12-20

## Status

Proposed

## Context

X-Pult has two jobs. Members need a page in Nextcloud that lists the pieces of their
sections and shows sheets and recordings of a piece together, and that page can be set as
their start page. Admins need to build pieces with X-Satz, which runs MuseScore 4, and to
distribute and archive them. Building is heavy, needs Python, MuseScore and fonts, and runs
for minutes.

The band runs Nextcloud All-in-One (AIO) with Docker. Nextcloud offers two kinds of apps:
PHP apps that run inside the Nextcloud process, and External Apps (ExApps) that run as
containers managed by AppAPI. On AIO, ExApps run through the community container HaRP, for
which AppAPI registers a deploy daemon on its own.

Three approaches were weighed:

| | Shape | For | Against |
|---|---|---|---|
| A | A PHP app with a Vue frontend for pages, rights, settings and file access, plus an ExApp container with X-Satz and MuseScore only for building, distributing and archiving | The start page setting of Nextcloud works with a normal navigation entry. The member page does not depend on the container. Files are read as the logged-in user. Nextcloud builds Context Chat the same way (PHP app `context_chat` and ExApp `context_chat_backend`). | Two languages (PHP and Vue, Python) and two parts to install |
| B | One ExApp that also serves the pages | One language, one package, officially supported | The member page fails when the container is down. The start page setting is untested for ExApp entries. Settings forms of ExApps are too simple for a table of sections. |
| C | A PHP app and a Docker service of its own next to AIO, without AppAPI | No AppAPI | Network, authentication and updates by hand, which AIO already provides through HaRP |

## Decision

We will build X-Pult as approach A: the PHP app `pult` in the root of this repository, and
later the ExApp `pult_backend` under `backend/` in the same repository, versioned together.

The app id is what members see: Nextcloud serves the app under `/apps/<id>/`, and the menu
entry carries the same name. An id allows only lower case ASCII letters, digits and
underscores. `pult`, the music stand, is short, needs no umlaut and keeps to the band's names
with X-: the project, the repository and the PHP namespace are called X-Pult, `x-pult` and
`XPult`.

The PHP app owns everything a member or admin sees and every access to files. The ExApp only
receives jobs from the PHP app and runs X-Satz. The member page never calls the ExApp.

## Consequences

Members keep their page when the container is stopped, updated or broken, and the start page
can be set in Nextcloud's own settings.

Two parts have to be installed and updated together, and the repository holds PHP, JavaScript
and later Python with their own tools. The first step builds only the PHP app; the ExApp comes
with the step that builds pieces, and its interface is decided then.
