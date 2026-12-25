# 0003. The tools of Nextcloud apps, and one gate decides when a change is done

Date: 2026-12-24

## Status

Accepted

## Context

X-Pult consists of a PHP app with a Vue frontend inside Nextcloud and a Python container that
runs X-Satz. The skeleton of the app comes from the plugin `nextcloud-skills`: Composer,
php-cs-fixer, Psalm and PHPUnit for PHP, Vite for the frontend, Playwright for the browser.
The plugin ships no CI workflows. Nextcloud itself runs its browser tests in CI against a
server started for them, a way X-Pult does not use. Nextcloud's own workflow templates were
not evaluated.

The development machine has no PHP, so the PHP tools run in a container. Integration tests,
browser tests and a run of the container need a Nextcloud with AppAPI and HaRP, which the
local instance in Docker provides and a CI runner on GitHub does not.

The app declares no highest Nextcloud version, so nothing stops it on a new major version
that breaks it. The interfaces of the version in development are published as a branch of the
interface package before that version is released.

X-Satz uses one local gate with the exit codes 0 for green, 1 for red and 2 for an
environment error, in which a check that cannot run is "not checked" and never green. The
maintainer reads both repositories with one habit.

## Decision

We will build X-Pult with the standard tools of Nextcloud apps and of Python, all free
software: Composer, php-cs-fixer, Psalm and PHPUnit for the PHP app, the build tools of
Nextcloud's Vue frontend, Playwright for what a user sees, pytest for the container and
pre-commit for the hooks. The PHP tools run in a container, so that no PHP is installed on
the development machine.

We will have one gate, a single command whose stages check the files, the formatting, the
static analysis, the unit tests of the app, the tests of the container, the build of the
frontend, the integration with a real Nextcloud, the pages in a browser and an end-to-end run
of the deployed container. It exits with 0 for green, 1 for red and 2 for an environment
error. A stage that cannot run, because the local instance or the deployed container is
missing, is "not checked", which never counts as green. The push hook runs the gate.

The CI on GitHub runs the same gate, where the stages that need the local instance are "not
checked", so the local run is the only evidence for them. A second job checks the static
analysis and the unit tests against the interfaces of the Nextcloud version in development,
so that a break shows up before the instance of the band upgrades. A version tag builds the
image of the container in the CI and publishes it, so that every instance pulls the same
image.

We will bring changes into `main` only through pull requests from branches named after their
kind (feature, fix, chore), merged while the gate of their newest commit is green.

## Consequences

One command decides whether a change is done, the same way as in X-Satz, and where the local
instance is missing the gate says so instead of passing silently. Tools are those a Nextcloud
developer knows.

The full gate takes minutes, because it starts browsers and runs the container end to end,
and it needs the local instance with the container deployed. The CI cannot check the
integration, the pages or the container, so those depend on the local run. The job against
the next version can turn red without a change here and then needs a fix before the next
upgrade. The code of the container has tests but no linter.
