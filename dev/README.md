# Local Nextcloud for development

A Nextcloud with PostgreSQL in Docker that runs the working tree as the app `pult`, with
invented users, section folders and files. It listens on <http://localhost:8080> only. Never
point the app, the tests or the seed at the band's Nextcloud
([ADR 0003](../docs/adr/0003-public-repository-without-band-data.md)).

Commands run from the repository root, in Git Bash on Windows or a shell on Linux and macOS.

## Set up

```
cp dev/.env.example dev/.env          # then set the passwords
docker compose -f dev/compose.yaml up -d
curl -s http://localhost:8080/status.php   # wait for "installed":true
docker compose -f dev/compose.yaml exec -u www-data nextcloud php occ app:enable pult
python dev/seed.py                    # users, groups, section folders, files; safe to repeat
```

Besides Nextcloud, the compose file starts HaRP, the deploy daemon of AppAPI that runs the
container of `backend/`, as Nextcloud All-in-One does with its HaRP community container. The
Apache of Nextcloud passes `/exapps/` on to HaRP (`dev/apache-exapps.conf`). The seed registers
HaRP as the default daemon `dev_harp` with `HARP_KEY` from `dev/.env` and lets it take images of
`ghcr.io` from the local Docker, so a locally built image of the container is used as it is.

The repository is mounted read-only at `custom_apps/pult`, so every change of the working
tree is live at once. Frontend changes need `npm run build` first. Nextcloud caches the
routes of an app, so after adding or changing a route restart the web server with
`docker compose -f dev/compose.yaml restart nextcloud`.

## Seed data

| User | Groups | Sees |
|---|---|---|
| `admin` | `admin` | owns `Sections/Trumpet 1`, `Sections/Percussion`, `Sections/Conductor` and the empty `Sections/Flutes`, shared with nobody |
| `member1` | `members`, `trumpet-1` | `Trumpet 1` |
| `member2` | `members`, `percussion` | `Percussion`, renamed by them to `My drums` |
| `member3` | `trumpet-1` | `Trumpet 1`, but is no member |
| `conductor` | `members`, `conductors` | `Conductor` |

Members use `MEMBER_PASSWORD` from `dev/.env`, the admin `ADMIN_PASSWORD`. The seed also
sets the app settings: the group `members` reads, and the four folders are the sections. Every section has
`Sheets/`, `Audio/` and `Video/`. The PDFs show their own file name, the MP3s are three seconds
of silence, and the video is the sample video Nextcloud gives every new account, unless
`SEED_VIDEO_PATH` names another MP4.

For the management page the seed adds `manager`, who manages the current folder `Current`
with the piece `Etude` (its MusicXML in `Etude/Data/`), the archive `Archive` and the section
folders `Desks/Front desk` and `Desks/Score desk`, all owned by the admin and shared with the
manager. The MusicXML is generated: four bars of a trumpet, nothing of the band.

## Tests without PHP on the machine

```
# once, and after every change of composer.json
docker run --rm -v "$PWD:/app" -w /app composer:2 composer install
# unit tests, mocks only
docker run --rm -v "$PWD:/app" -w /app composer:2 vendor/bin/phpunit -c tests/phpunit.xml --testsuite unit

# integration tests, inside the instance against the seeded files
docker compose -f dev/compose.yaml exec -u www-data nextcloud php custom_apps/pult/vendor/bin/phpunit -c custom_apps/pult/tests/phpunit.xml --testsuite integration
```

In Git Bash on Windows, prefix the `docker run` commands with `MSYS_NO_PATHCONV=1` so the
paths reach Docker unchanged.

## Container

```
python backend/dev.py build       # the image, as ghcr.io/adminde/x-pult-backend:<image-tag>
python backend/dev.py register    # install it through dev_harp, again after every build
python backend/dev.py logs        # follow its log
python tools/gates/check.py --only container   # build, distribute, check, archive Etude
```

The stage `container` runs the jobs as `manager` through the API of the management page,
deletes what they distributed and archived and lets the seed put `Etude` back.

## Occ

```
docker compose -f dev/compose.yaml exec -u www-data nextcloud php occ <command>
```

## Start over

```
docker compose -f dev/compose.yaml down -v
```

## Release tarball

`make appstore` builds the frontend and packs `build/artifacts/pult-<version>.tar.gz`
with everything `.nextcloudignore` does not exclude. It needs make and rsync,
which Windows lacks, so run it in a Linux container. The anonymous volume keeps the Linux
`node_modules` apart from the one on the host:

```
docker run --rm -v "$PWD:/app" -v /app/node_modules -w /app node:22 bash -c "apt-get update -qq && apt-get install -y -qq rsync && make appstore"
```
