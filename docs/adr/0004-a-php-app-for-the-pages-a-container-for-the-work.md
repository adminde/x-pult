# 0004. A PHP app for the pages, a container for the work that acts as the manager

Date: 2026-12-24

## Status

Accepted

## Context

X-Pult has two jobs. Members need a page in Nextcloud that lists the pieces of their sections
and shows sheets and recordings of a piece together, and that page can be set as their start
page. Managers need to build pieces with X-Satz, which runs MuseScore 4, and to distribute
and archive them. Building needs Python, MuseScore and fonts, and runs for minutes.

The band runs Nextcloud All-in-One with Docker, which follows the current stable major
version and moves to the next one on its own schedule. Nextcloud offers PHP apps that run
inside the Nextcloud process and External Apps (ExApps) that run as containers managed by
AppAPI. On All-in-One, ExApps run through the community container HaRP.

Three shapes were weighed:

| | Shape | For | Against |
|---|---|---|---|
| A | A PHP app with a Vue frontend for pages, rights, settings and files, plus an ExApp with X-Satz and MuseScore only for building, distributing and archiving | The start page setting works with a normal navigation entry. The member page does not depend on the container. Nextcloud builds Context Chat the same way. | Two languages and two parts to install |
| B | One ExApp that also serves the pages | One language, one package | The member page fails when the container is down. The start page is untested for ExApp entries. Settings forms of ExApps are too simple for a table of sections. |
| C | A PHP app and a service of its own beside All-in-One, without AppAPI | No AppAPI | Network, authentication and updates by hand, which HaRP already provides |

A job of the container has more forces on it:

- **Rights.** A manager sees only the folders shared with them. A job must not reach files
  its manager cannot reach, and the files it writes must show that manager as their author.
- **Size and time.** A piece makes tens of megabytes of files, and a SoundFont reaches
  hundreds. Passing them through PHP doubles the traffic and runs into the limits of PHP. A
  request that waits for MuseScore would time out.
- **Availability.** The container may be stopped, updated or not yet installed. The
  management page has to say so and must not lose the jobs started meanwhile.
- **Confirmation.** Distributing and archiving copy, replace and delete files of the band, so
  nothing may happen that the manager did not see in a preview.
- **Licences.** The SoundFonts the band plays are not free software, so a public image cannot
  carry them.

Options weighed for the interface: the app keeps the jobs and the container asks for the next
one, and works on the files through WebDAV as the manager of the job; the app sends each job
and waits; or the app sends the files with the job and takes the results back. The first
costs a loop in the container and a short wait before a job starts. The second holds a
request open for minutes and loses a job when the container stops. The third passes every
file through PHP twice.

An app declares the lowest and the highest Nextcloud version it runs on. When Nextcloud
upgrades, it disables every app whose highest version is below the new one. Checked on the
local instance with Nextcloud 35.0.4: an app without a highest version is enabled and listed,
and the server compares against a maximum only when one is declared. The schema of the app
store demands one, but X-Pult is installed from its release and not published there. On
2026-12-20 the current stable major version was 35.

An app id allows only lower case ASCII letters, digits and underscores, and members see it in
the address and the menu of the app. The band calls everything of its own X-…, and the
project, repository and namespace are named X-Pult.

## Decision

We will build X-Pult as shape A, in one repository and versioned together: a PHP app with the
id `pult`, the music stand, which is short and needs no umlaut, and an ExApp beside it. The
PHP app owns every page and every access by members. The member page never calls the
container.

We will let the app keep the jobs of the managers, which they start and cancel on the
management page and whose log they see there, and the container ask for the next one every
few seconds through routes only an ExApp may call, report its progress and finish it. A
container that has not asked for a while counts as down: the management page says so and
locks its buttons, jobs queued meanwhile wait, and jobs left running when it restarts fail. A
job carries its manager, the paths of its folders as that manager sees them and the settings
of X-Satz built from the settings in Nextcloud. The container works on the files through
WebDAV as that manager, so Nextcloud checks every access against the manager's rights.

Distributing and archiving are two jobs: a preview that only plans, and a run that the
manager confirms from the preview. The run plans again and stops without touching a file when
its plan differs from the preview in any way.

The admin uploads SoundFonts into the app, and a sound may only name an uploaded SoundFont or
the one built into MuseScore. The container fetches the SoundFonts a sound plays and keeps
them until they change. The image of the container is public and holds X-Satz and MuseScore
at pinned versions and the fonts of the design.

We will declare as the lowest Nextcloud version the stable major version that was current
when the app was first released, declare no highest version and check the code against the
interfaces of the lowest. Older versions are not supported. The release is not checked
against the schema of the app store, because the app is not published there. Raising the
lowest version is a decision of its own, taken when the app needs an interface of a newer
one.

## Consequences

Members keep their page when the container is stopped, updated or broken, and the start page
can be set in Nextcloud's own settings. The management page keeps the jobs queued while the
container is down. The files a job writes appear as written by its manager, and a job cannot
reach a folder its manager cannot reach. A job waits a few seconds before it starts.

Two parts have to be installed and updated together, with the same version, and the container
needs the HaRP daemon of AppAPI. The repository holds PHP, JavaScript and Python with their
own tools. A SoundFont has to be uploaded once per instance, and the upload limit of PHP
limits its size.

An upgrade of the band's instance does not disable the app, but nothing stops the app on a
new major version that breaks it, so the CI and a test on the local instance have to catch
that first. If a future server insists on a highest version, or the app is to be published in
the app store, the rule of versions is superseded by a new record. Not built: several
containers working at once, priorities of jobs, and a push that starts a job without waiting.
