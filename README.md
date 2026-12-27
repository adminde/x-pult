# X-Pult

A Nextcloud app that gives the members of a band one entry point to their music. The page
"Pult" lists every piece of the section folders a member can see, without folders, and shows
each piece on one page: its PDFs to read and its recordings to play. A recording made by
X-Satz shows its rehearsal marks and the current bar, plays from any bar typed in and takes
its speed in beats per minute. Any recording can be repeated as a whole. In sheets made by
X-Satz a click on a bar plays it, dragging over bars chooses them to be repeated, on a phone
after holding the first one for a moment, and the bar being played is marked while the pages
turn along. Its managers build the score, the parts and the practice files of a piece from the
MusicXML, distribute them to the sections and archive the piece, with the container
`pult_backend`.

X-Pult comes from the Guggenmusik X-Treme and works with the file names that
[X-Satz](https://github.com/adminde/x-satz) gives the parts and practice files of a piece.

## Install on Nextcloud All-in-One

X-Pult runs on Nextcloud 35 and later and is not in the app store. Build the release
tarball (`make appstore`, see [dev/README.md](dev/README.md)) and unpack it into the
`custom_apps` folder of the Nextcloud container of AIO:

```
docker cp build/artifacts/pult-1.2.0.tar.gz nextcloud-aio-nextcloud:/tmp/
docker exec nextcloud-aio-nextcloud tar -xzf /tmp/pult-1.2.0.tar.gz -C /var/www/html/custom_apps
docker exec nextcloud-aio-nextcloud chown -R www-data:www-data /var/www/html/custom_apps/pult
docker exec -u www-data nextcloud-aio-nextcloud php occ app:enable pult
```

Then, as an admin:

1. Open Administration settings → X-Pult and choose the groups and people who may read and
   who may manage. Upload the SoundFonts the practice files play, set the sound and save.
   A SoundFont is stored as soon as it is chosen; the upload limit of the instance limits
   its size.
2. To start members on the pieces page, open Administration settings → Theming and set the
   default app to "Pult".

Then, as a manager, open "Management" at the end of the navigation in Pult. The navigation
then lists every folder you manage with its pieces, a dot for the state of each piece, and
the entries "New piece" and "Settings" of the folder.

1. "Add folder": a folder of your own files that holds the pieces, for example "Aktuell".
   Other managers see it as soon as it is shared with them.
2. Under "Settings", add its sections. Each section is a folder you can open, shared with
   the members of the section; the page says how many of the readers can open it. Give
   each section its parts, the kinds of files it gets and its groups.
3. On the other tabs of the settings, set the substitutes, groups, file names, the folder
   for the MusicXML, the archive folder, design and tags, and save. Logo and cover are
   stored as soon as they are chosen. "Check all pieces" checks every piece of the folder
   and copies nothing.
4. "New piece" uploads the MusicXML of a new piece. The page of a piece builds it, shows
   the sheets it made as tiles to look at before anything reaches the sections, and
   distributes or archives it. Distributing and archiving show what will happen first and
   happen only when you confirm.

Every setting lives in the database of Nextcloud; there is no `x-satz.conf`
([ADR 0005](docs/adr/0005-settings-in-two-levels-kept-in-nextcloud.md)).

To update, delete the folder `custom_apps/pult`, unpack the new tarball the same way and
run `occ upgrade`. The settings stay, they live in the database.

## Install the container

The container `pult_backend` builds, distributes and archives the pieces; without it the
page of a piece says so and its buttons stay locked. It runs as an External App through HaRP,
the deploy daemon of AppAPI that AIO offers
([ADR 0004](docs/adr/0004-a-php-app-for-the-pages-a-container-for-the-work.md)).

1. In the AIO interface, enable the community container HaRP and let AIO restart.
2. Find the name of its daemon, then install the container in the version of the app:

   ```
   docker exec -u www-data nextcloud-aio-nextcloud php occ app_api:daemon:list
   docker exec -u www-data nextcloud-aio-nextcloud php occ app_api:app:register pult_backend harp_aio --info-xml https://raw.githubusercontent.com/adminde/x-pult/v1.2.0/backend/appinfo/info.xml --wait-finish
   ```

   Use the daemon name the list shows in place of `harp_aio`. AppAPI pulls the image
   `ghcr.io/adminde/x-pult-backend:1.2.0` and starts it.

To update, after the app: `occ app_api:app:update pult_backend --info-xml` with the URL of the
new tag. App and container always have the same version.

The image holds X-Satz and MuseScore 4.7.6, but no SoundFont: the ones the band plays are not
free software. Without an uploaded SoundFont, MuseScore plays with its own MS Basic.

## Licence

AGPL-3.0-or-later, see [LICENSE](LICENSE).
