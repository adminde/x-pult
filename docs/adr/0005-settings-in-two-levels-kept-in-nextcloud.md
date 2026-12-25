# 0005. Settings in two levels, kept in Nextcloud

Date: 2026-12-24

## Status

Accepted

## Context

X-Satz reads its settings from a file: theme, output, sound, the sections of the band and the
groups of parts. As a library it takes the same settings as data, so a caller needs no file.

In Nextcloud the band works differently from the command line:

- Several folders of current pieces can exist side by side, for example one per band or
  project, each with sections, groups and names of its own.
- Several people manage them independently. Each of them may only see and change the folders
  that are shared with them.
- The section folders are often team folders, which a Nextcloud admin does not see in their
  own files. Only a person who can open the folders can pick them.
- The sound of the practice files depends on what is installed with MuseScore in the
  container and is the same for every folder.

A settings file in the folder of the pieces would have to be edited by hand, could be read by
every member of the folder and would be out of reach of the rights of X-Pult. The first
version of X-Pult kept one list of section folders, which the admin filled from their own
files.

## Decision

We will keep every setting in the database of Nextcloud and none in a file. There is no
settings file of X-Satz in Nextcloud, neither to import nor to export.

We will split the settings in two levels:

- **Instance**, entered by Nextcloud admins in the administration settings: who may read, who
  may manage, as groups and people, and the sound. The pickers search every group and person
  of the instance, not only those the admin may share with.
- **Current folder**, entered by managers on the management page: its sections with their
  folders, parts, kinds of files and groups, substitutes for missing parts, groups of parts,
  file names, the archive folder, output, accent colour, logo, tags and cover. Logo and cover
  are kept by the app.

We will let managers add current folders themselves, from their own files, and end them. A
manager sees and changes a current folder only while it is in their files.

When X-Pult builds a piece, it hands X-Satz the sound of the instance together with the
settings of the current folder of the piece, as the data X-Satz takes as a library, and the
container adds the paths it works on.

The section folders of the first version stay visible until a manager adds the first current
folder, and then move into it.

## Consequences

Several managers can work side by side without seeing each other's folders, and a folder that
is shared with two managers is set up by both together. The admin needs no access to the team
folders. A manager who loses access to a current folder can no longer change it, and its
settings stay until a manager with access ends it. Nothing about the band lies in a file that
members could read, and the rights of Nextcloud decide who sees which folder.

A setting that X-Satz learns has to be added to the forms, the validation and the hand-over
here, after X-Satz. The management page shows how many of the readers can open each section
folder, so that a folder nobody of its section can open is noticed. It warns and does not
refuse, because sharing is done in Files.

Not built: settings per piece, a history of settings, and moving a current folder to another
one with its settings.
