# 0005. Supported Nextcloud versions

Date: 2026-12-20

## Status

Proposed

## Context

The band runs Nextcloud All-in-One, which follows the current stable major version and moves
to the next one on its own schedule. On 2026-12-20 the image tag `stable` of the official
`nextcloud` image is 35.0.4.

`appinfo/info.xml` declares the versions an app runs on with `min-version` and `max-version`
of `<nextcloud>`. The documentation calls `max-version` optional, while a report in the
documentation repository (nextcloud/documentation#13892) says a server rejected an
`info.xml` without it. When Nextcloud upgrades, it disables every app whose `max-version` is
below the new version, so a `max-version` has to be raised before every upgrade of the
instance.

Checked on the local instance with Nextcloud 35.0.4: with `<nextcloud min-version="35"/>`
and no `max-version`, `occ app:enable pult` enables the app and `occ app:list` lists it as
enabled. The server's `DependencyAnalyzer::analyzeServerVersion` compares against a maximum
only when one is declared.

The schema of the app store (`https://apps.nextcloud.com/schema/apps/info.xsd`) does demand
`max-version`: on 2026-12-21, `xmllint` rejected this `info.xml` against it. X-Pult is
installed from its release tarball and is not published in the app store.

## Decision

We will declare `min-version` as the current stable major version, 35, and declare no
`max-version`. Older versions are not supported.

The release tarball (`make appstore`) is not checked against the app store schema, because
the app is not published there.

`nextcloud/ocp` in `composer.json`, the interfaces the unit tests and Psalm check against, is
the branch of the same major version as `min-version`.

## Consequences

An upgrade of the band's instance does not disable the app, and nobody has to raise a version
before every upgrade. The price is that nothing stops the app on a new major version that
breaks it: the CI and a test on the local instance with the new version have to catch that
before the band's instance upgrades. Raising `min-version` is a decision of its own, taken
when the app needs an interface of a newer version.

If a future server insists on `max-version`, or the app is to be published in the app store,
this record is superseded.
