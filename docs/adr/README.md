# Architecture decision records

These records explain *why* X-Pult is built the way it is. Each one holds the decisions of
one topic with their context and their consequences, following Michael Nygard's format. See
[0001](0001-record-architecture-decisions.md) for why we keep them.

## When to write one

When a decision is hard to reverse or binds later work, for example:

- a new runtime dependency, container image or external program,
- a change to the parts of the app, the data flow or the rights model,
- a new rule for everyone (language, file locations, tools, CI),
- a rule that pre-commit, the gate or a test enforces from then on.

No record for single style values or bug fixes. Findings from experiments go into the context
of the record whose decision they support. A decision that refines one already recorded
amends that record instead of getting one of its own.

## How to write one

- Start from [0000-template.md](0000-template.md) and write full sentences, as a
  conversation with a future developer, on one or two pages.
- State the decision in general terms, so that it still holds when files, classes, routes or
  settings are renamed. The context may cite findings, measurements and the files they came
  from as evidence. Decision and consequences name no file names, paths, classes, routes,
  setting keys, versions or lists of tests. Those belong to the documentation and the code.
- Name records by their number only in the documentation and in the guide for agents, never
  in code, comments, tests, configuration or messages, and records of X-Satz never by their
  number. There the reason itself is written.

## Process

1. Copy the template to `docs/adr/NNNN-short-title.md`, using the next free four digit number
   and a lower case ASCII file name with hyphens. Numbers are never reused.
2. Set the status to **Proposed**, set the date, fill in context, decision and consequences.
3. Add it to the index below, under its topic and by its importance. The record goes into the
   same branch as the change it justifies, or into an earlier one.
4. The maintainer decides: **Accepted** or **Rejected**. An accepted record gets the date of
   its acceptance. Rejected records stay in place.
5. Once a record is part of `main`, its content changes only when the maintainer explicitly
   approves it, and only to refine or extend its decision. Update the text so that it states
   the decision in force, set `Amended:` below `Date:` to the day of the change and add an
   entry to the section "Amendments" at the end of the record: the date, what changed, why,
   and that the maintainer approved it. Fixing typos and broken links needs neither approval
   nor entry.
6. When a decision is reversed or replaced, a new record supersedes the old one, whose status
   becomes "Superseded by [NNNN](…)".

## Index

The records are grouped by topic. Topics and the records within each topic are ordered by
importance: how much of X-Pult a decision affects, whether other systems rely on it and how
expensive it would be to reverse.

### Foundations

| No. | Title | Status |
|---|---|---|
| [0001](0001-record-architecture-decisions.md) | Record architecture decisions | Accepted |
| [0002](0002-what-the-public-repository-holds.md) | What the public repository holds | Accepted |
| [0003](0003-standard-tools-and-one-gate.md) | The tools of Nextcloud apps, and one gate decides when a change is done | Accepted |

### Architecture

| No. | Title | Status |
|---|---|---|
| [0004](0004-a-php-app-for-the-pages-a-container-for-the-work.md) | A PHP app for the pages, a container for the work that acts as the manager | Accepted |
| [0005](0005-settings-in-two-levels-kept-in-nextcloud.md) | Settings in two levels, kept in Nextcloud | Accepted |
