# 0002. What the public repository holds

Date: 2026-12-24

## Status

Accepted

## Context

The repository is public on GitHub. Anything committed is published and can hardly be removed
from the history of git again.

Nextcloud, its app framework, Vue and their documentation are English, and so is X-Satz. The
band speaks German, and its members see the app in German. A repository that mixes languages
forces readers to switch within a file and makes searching for a concept depend on guessing
the language. Nextcloud translates apps from English strings in the code through a
translation file per language.

The app works on the files of a band. Arrangements and the parts, PDFs and recordings made
from them are protected by copyright. The section folders of the band, the names of its
sections, parts and members, its logo and the credentials of its Nextcloud are personal or
organisational data. Written into code, tests or documentation, such data is published and
ties the app to one band. X-Satz keeps the same rule for its own repository.

## Decision

We will use English as the only language of the repository: code, identifiers, comments,
tests, messages, interface strings, documentation, records, commits, branches and pull
requests. The German interface is a translation, and the translation files are the only ones
with German text.

We will keep band data out of the repository and let it reach the app only at run time.
Everything specific to a band comes from the settings in Nextcloud, and nothing specific to a
band is a default in the code. Tests and the local instance use invented names only, and
development and tests run only against the local instance, never against the Nextcloud of the
band or its folders. Local configuration and secrets are git-ignored, and an example
documents them with neutral placeholders. Documentation and records name no pieces, sections
or people of the band and only say which band the project comes from.

Pre-commit hooks reject the file types of scores, sheets and recordings and local
configuration files, and the CI runs the same hooks.

## Consequences

The repository can be public without infringing rights, and another band can install the app,
use it in English or add its own language, and configure its own folders without changing
code.

Every interface string needs a German translation, or German users see English. A browser
test with a German user checks the main texts. Domain terms use the names of X-Satz: piece,
part, section, full score, practice file.

Problems that only appear with the real files of the band have to be described in words and
reproduced with invented files. Nothing detects a real name typed into the code, so reviews
have to look for it.
