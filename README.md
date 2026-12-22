# X-Pult

A Nextcloud app that gives the members of a band one entry point to their music. The page
"Pult" lists every piece of the section folders a member can see, without folders, and
shows each piece on one page: its PDFs to read and its recordings to play.

X-Pult comes from the Guggenmusik X-Treme and works with the file names that
[X-Satz](https://github.com/adminde/x-satz) gives the parts and practice files of a piece.

## Install on Nextcloud All-in-One

X-Pult runs on Nextcloud 35 and later and is not in the app store. Build the release
tarball (`make appstore`, see [dev/README.md](dev/README.md)) and unpack it into the
`custom_apps` folder of the Nextcloud container of AIO:

```
docker cp build/artifacts/pult-1.1.0.tar.gz nextcloud-aio-nextcloud:/tmp/
docker exec nextcloud-aio-nextcloud tar -xzf /tmp/pult-1.1.0.tar.gz -C /var/www/html/custom_apps
docker exec nextcloud-aio-nextcloud chown -R www-data:www-data /var/www/html/custom_apps/pult
docker exec -u www-data nextcloud-aio-nextcloud php occ app:enable pult
```

Then, as an admin:

1. Open Administration settings → X-Pult and choose the groups and people who may read and
   who may manage. Set the sound of the practice files there too, and save.
2. To start members on the pieces page, open Administration settings → Theming and set the
   default app to "Pult".

Then, as a manager, in Pult under "Management":

1. Add a current folder: a folder of your own files that holds the pieces, for example
   "Aktuell". Other managers see it as soon as it is shared with them.
2. Add its sections. Each section is a folder you can open, shared with the members of the
   section; the page says how many of the readers can open it. Give each section its parts,
   the kinds of files it gets and its groups.
3. Set the substitutes, groups, file names, archive folder, design and tags, and save at
   the end of the page. Logo and cover are stored as soon as they are chosen.

Every setting lives in the database of Nextcloud; there is no `x-satz.conf`
([ADR 0006](docs/adr/0006-settings-in-two-levels-kept-in-nextcloud.md)).

To update, delete the folder `custom_apps/pult`, unpack the new tarball the same way and
run `occ upgrade`. The settings stay, they live in the database.

## Licence

AGPL-3.0-or-later, see [LICENSE](LICENSE).
