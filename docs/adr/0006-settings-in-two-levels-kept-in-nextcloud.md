# 0006. Settings in two levels, kept in Nextcloud

Date: 2026-12-22

## Status

Proposed

## Context

X-Satz reads its settings from a file `x-satz.conf`: theme, output, sound, the sections of
the band and the groups of parts (X-Satz `src/xsatz/config.py`). As a library it also takes
the same tables as a dict, `settings_from_dict`, so a caller needs no file.

In Nextcloud the band works differently from the command line:

- Several folders of current pieces ("Aktuell") can exist side by side, for example one per
  band or project, each with sections, groups and names of its own.
- Several people manage them independently. Each of them may only see and change the
  folders that are shared with them.
- The section folders are often team folders (Group Folders), which a Nextcloud admin does
  not see in their own files. Only a person who can open the folders can pick them.
- The sound of the practice files (SoundFonts, transpositions, count-in) depends on what is
  installed with MuseScore in the container and is the same for every folder.

A file in the folder of the pieces would have to be edited by hand, could be read by every
member of the folder and would be out of reach of the rights of X-Pult.

The first version of X-Pult kept one list of section folders in the app config, which the
admin filled from their own files.

## Decision

We will keep every setting in the database of Nextcloud and none in a file. There is no
`x-satz.conf` in Nextcloud, neither to import nor to export.

We will split the settings in two levels:

- **Instance**, entered by Nextcloud admins on Administration settings → X-Pult: who may
  read, who may manage (groups and people) and the sound. The pickers search every group
  and person of the instance through an admin-only route, not through the sharees of the
  share dialog, which only list whom the admin may share with.
- **Current folder**, entered by managers in Pult under "Management": its sections with
  their folders, parts, file kinds and groups, substitutes, groups of parts, file names,
  the archive folder, output, accent colour, logo, tags and cover. Logo and cover are kept
  in the app data of X-Pult.

We will let managers add current folders themselves, from their own files, and end them.
A manager sees a current folder only while it is in their files, and changes it only then.
The list of current folders lies in the app config; the settings of each folder under a key
of its own.

When X-Pult builds a piece it hands X-Satz the instance sound together with the settings of
the piece's current folder, in the shape `settings_from_dict` reads (`XSatzSettings`). The
container adds the paths of the section folders, the logo and the cover.

The sections of the first version stay visible until a manager adds the first current
folder, and then move into it.

## Consequences

- Several managers can work side by side without seeing each other's folders. A folder that
  is shared with two managers is set up by both together.
- The admin needs no access to the team folders. A manager who loses access to a current
  folder can no longer change it; its settings stay until a manager with access ends it.
- Nothing about the band lies in a file that members could read, and the rights of
  Nextcloud decide who sees which folder.
- A setting that X-Satz learns has to be added to the forms, the validation
  (`SoundValidator`, `WorkspaceValidator`) and the hand-over (`XSatzSettings`) here. A change
  to `settings_from_dict` is made in X-Satz first.
- The management page shows how many of the readers can open each section folder, so that a
  folder nobody of its section can open is noticed. It warns and does not refuse, because
  sharing is done in Files.
- Protected by PHPUnit (`SettingsTest`, `WorkspacesTest`, `AccessTest`, `XSatzSettingsTest`,
  the controller tests) and Playwright (`settings.spec.ts`, `manage.spec.ts`).
- Not built: settings per piece, a history of settings, and a way to move a current folder
  to another one with its settings.
