# 0007. Jobs run in a container that acts as the manager

Date: 2026-12-22

## Status

Proposed

## Context

[ADR 0004](0004-php-app-for-the-pages-exapp-for-the-work.md) splits X-Pult into the PHP app
`pult` and the ExApp `pult_backend` and leaves the interface between them to the step that
builds pieces. It also says that the PHP app owns every access to files. Building a piece,
distributing it to the sections and archiving it need X-Satz with MuseScore 4, which only the
container has, and they read and write many files: the MusicXML, the score, the parts and the
MP3s of a piece, and the copies in the folders of the sections.

The forces:

- **Rights.** A manager sees only the current folders and section folders shared with them
  ([ADR 0006](0006-settings-in-two-levels-kept-in-nextcloud.md)). A job must not reach files
  the manager who started it cannot reach, and the files it writes must show that manager as
  their author in the activity of Nextcloud.
- **Size.** A score, a dozen parts and a dozen MP3s are tens of megabytes per piece, and a
  SoundFont reaches hundreds of megabytes. Passing them through PHP requests doubles the
  traffic and runs into the memory and time limits of PHP.
- **Running time.** MuseScore sets and plays a piece in about a minute, longer for big
  pieces. A request from PHP to the container that waits for the result would time out.
- **Availability.** The container may be stopped, updated or not yet installed. The
  management page has to say so and must not lose the jobs started meanwhile.
- **Confirmation.** Distributing and archiving copy, replace and delete files of the band. The
  manager sees a preview first, and nothing may happen that the preview did not show.
- **Licences.** The SoundFonts the band plays are not free software (X-Satz ADR 0010), so the
  public image cannot carry them.

Options weighed for the interface:

| | Jobs | Files | For | Against |
|---|---|---|---|---|
| A | Pult keeps the jobs in its own table; the container asks for the next one over OCS routes that only an ExApp may call (`#[ExAppRequired]`) | The container reads and writes them through WebDAV as the manager of the job (AppAPI's user header, `set_user` of nc_py_api) | No request waits for MuseScore. The jobs survive a stopped container. Nextcloud checks every file access against the manager's rights. Files take one way. | The container needs a loop that asks, so a job waits up to the poll interval |
| B | Pult sends each job to an endpoint of the container and waits | The same | No loop | A request open for minutes; a stopped container loses the job |
| C | Pult sends each job to the container | Pult sends the files with the job and takes the results back | All file access stays in PHP | Every file through PHP twice, PHP limits, no streaming of SoundFonts |

## Decision

We will build the interface as option A.

- **Jobs.** Pult keeps the jobs of the managers in its table `pult_jobs` with the states
  queued, running, done, failed and cancelled. The management page starts and cancels them
  and shows their log. The container claims the next job every 3 seconds through
  `POST /ocs/v2.php/apps/pult/api/v1/backend/claim`, reports progress and finishes it through
  the routes of `BackendController`, all marked `#[ExAppRequired]`. A container that has not
  claimed for 30 seconds counts as down: the page says so and locks its buttons, and a job
  queued meanwhile waits for the container. Jobs left running
  when the container restarts are failed by `reset` when it comes back.
- **Acting as the manager.** The claimed job carries the user who started it, the paths of
  its folders as that user sees them and the settings of X-Satz built from the settings in
  Nextcloud, with the logo and the cover. The container works on the files through WebDAV as
  that user. This narrows ADR 0004: the PHP app still owns every access by members and every
  page, and the container reaches files only with the rights of the manager of a job.
- **Preview and run.** Distributing and archiving are two jobs: a preview that only plans,
  and a run that the manager confirms from the preview. The run plans again and fails without
  touching a file when its plan differs from the preview in any operation, status or track.
- **SoundFonts.** The admin uploads SoundFonts on the admin page into the app data of Pult. A
  sound may only name an uploaded SoundFont or MS Basic. The container fetches the ones the
  sound plays through `GET /ocs/v2.php/apps/pult/api/v1/backend/soundfonts/{name}` into
  MuseScore's SoundFont folder, keeps them and fetches one again only when its size or time
  changed.
- **Image.** The image `ghcr.io/adminde/x-pult-backend` holds X-Satz pinned by commit,
  MuseScore 4.7.6 as the extracted AppImage pinned by checksum, frpc for HaRP and EB Garamond.
  The workflow `image.yml` builds and pushes it for a tag `vX.Y.Z` that names the version of
  both `info.xml` files. The local instance takes the image from the local Docker through the
  HaRP daemon `dev_harp`.

## Consequences

The management page works while the container is down and keeps the jobs queued
meanwhile. The files a job writes appear in Nextcloud as written by the manager, and a job
cannot reach a folder its manager cannot reach. A job waits up to 3 seconds before it starts.

The container needs the HaRP daemon of AppAPI, which AIO provides, and has to be installed
and updated together with the app, with the same version. A SoundFont has to be uploaded once
per instance before a sound can play it, and the PHP upload limit of the instance limits its
size.

PHPUnit covers the queue, the claim and the payload (`JobsTest`, unit and integration),
pytest in the test image covers the work of the container with a fake Nextcloud
(`backend/tests`), Playwright covers the management page (`jobs.spec.ts`), and the gate stage
`container` runs build, preview, distribution, check and archive end to end on the local
instance. Not built: several containers working at once, priorities of jobs, and a push from
Pult that would start a job without the poll interval.
