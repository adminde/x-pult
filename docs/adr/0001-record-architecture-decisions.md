# 0001. Record architecture decisions

Date: 2026-12-20

## Status

Proposed

## Context

X-Pult is built in steps (member page, settings, building and distributing, archiving),
largely with coding agents. Agents start every session without memory and only know what the
repository tells them. People in the band change, and whoever works on a later step may not
have been around for the first one. X-Satz, the engraving tool the app works with, records its
decisions the same way, so the maintainer reads both repositories with one habit.

A rule without a reason is either followed blindly or broken at the first inconvenience.
Rules in `AGENTS.md` are short by design and leave no room for their reasons or for the
options that were rejected.

## Decision

We will record every architecture decision as a file of its own in `docs/adr/`, following the
template `0000-template.md` (context, decision, consequences after Michael Nygard), numbered
with four digits. `docs/adr/README.md` describes the process and keeps the index.

We will not rewrite accepted records but supersede them with new ones. Agents only add records
with the status "Proposed". Only the maintainer accepts them.

`AGENTS.md` stays the short, action oriented guide and links to the records.

## Consequences

The reason behind every fundamental rule can be read up, and agents can see before a deviation
that they touch a decision.

Every fundamental decision costs a file and a line in the index. The index is maintained by
hand, and nothing checks that every record is listed.
