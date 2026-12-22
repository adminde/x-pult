# 0002. English as the only repository language

Date: 2026-12-20

## Status

Proposed

## Context

Nextcloud, its app framework, Vue and their documentation are English, and so is X-Satz
(its ADR 0002). The band speaks German, and the members see the app in German. A repository
that mixes languages forces readers to switch within a single file and makes searching for a
concept depend on guessing the language.

Nextcloud translates apps through `l10n/` files: the code carries English strings in
`t()` calls, and a translation file per language maps them.

## Decision

We will use English as the only language in the repository. This covers code, identifiers,
comments, tests, error messages, interface strings, documentation, READMEs, ADRs, commit
messages, branch names, pull request titles and descriptions.

The German interface is a translation in `l10n/de.js` and `l10n/de.json`. These are the only
files with German text. The hint "No pieces in this section yet" in the code reads "Noch keine
Stücke in diesem Register" in German.

## Consequences

Everything in the repository is readable with one vocabulary, and another band can use the
app in English or add its own language.

Every interface string has to go through `t()` and needs a German entry, or German users see
English. A browser test with a German user checks the main texts. Domain terms use the names
of X-Satz: piece, part, section, full score, practice file.
