# Fotokoha

A one-off uploader for clubs. After an event, members open a time-limited
link, agree to a rights declaration and upload their photos and videos from
their phone. Each uploader sees only their own files. The admin collects
everything by FTP from an `event/uploader/` folder structure.

Fotokoha runs on plain PHP webspace without SSH and is free software under
the GNU Affero General Public License, version 3 or later.

> **Status:** release candidate for version 1.0. The software is complete; the tests on real webspace with real phones ([checklist](docs/release-checklist.md)) are still to be done, and no release has been published yet.

## Documentation

| | |
| --- | --- |
| [Installation](docs/installation.md) | Requirements, step by step on All-Inkl and Hetzner, unpacking the ZIP on the server with SSH or a web file manager, settings, updating, troubleshooting |
| [Running Fotokoha](docs/operation.md) | Events, collecting by FTP, README and XMP files, digest, accounts |
| [Privacy](docs/privacy-notice.md) | What is stored, and a notice for clubs to adapt (English and German) |
| [Security](SECURITY.md) | Reporting a vulnerability, protection model, known limits |
| [Architecture](docs/architecture.md) | Layers, ports, the way of a file, decisions |
| [Writing an adapter](docs/adapters.md) | Storage, inspection, previews and the other ports |
| [Contributing](CONTRIBUTING.md) | Setup, checks, code rules |
| [Changelog](CHANGELOG.md) | What changed in which version |

## About the name

**Fotokoha** combines *Foto* (German for photo) with *koha*, a word from
te reo Māori, the language of the Māori people of Aotearoa New Zealand.

A koha is a gift or contribution that guests bring to a gathering and
leave with their hosts. It is given freely, and it expresses respect and
belonging to the community.

That is what this software is for: after an event, members bring their
photos and videos and give them to their club.

We use the word with respect for its origin. Koha is a living cultural
practice, not just a word for "gift". If you are a speaker of te reo
Māori and see something we should describe better, please open an issue.

## Zum Namen

**Fotokoha** verbindet *Foto* mit *koha*, einem Wort aus te reo Māori,
der Sprache der Māori in Aotearoa Neuseeland.

Ein Koha ist eine Gabe, die Gäste zu einer Zusammenkunft mitbringen und
den Gastgebern überlassen. Sie wird freiwillig gegeben und drückt Respekt
und Zugehörigkeit zur Gemeinschaft aus.

Genau dafür ist diese Software da: Nach einer Veranstaltung bringen
Mitglieder ihre Fotos und Videos mit und überlassen sie ihrem Verein.

Wir verwenden das Wort mit Respekt vor seiner Herkunft. Koha ist eine
gelebte kulturelle Praxis und mehr als ein Wort für „Geschenk“. Wer
te reo Māori spricht und etwas besser beschrieben sehen möchte, ist
eingeladen, ein Issue zu eröffnen.

## Requirements

- PHP 8.2 or newer with PDO-MySQL, GD, fileinfo, mbstring and intl, and
  with Argon2id (sodium) for passwords
- MySQL 8 or MariaDB
- Apache with `.htaccess`, and HTTPS

Imagick and a cron job are optional and unlock extra features. The
installer checks all of this.

## Installation

No console is needed, only FTP and a browser.

1. Download `fotokoha-<version>.zip` from the
   [releases](https://github.com/fotokoha/fotokoha/releases) and unpack it. It
   contains all dependencies.
2. Create a MySQL or MariaDB database in your hoster's control panel.
3. Upload the folder `fotokoha` by FTP and point your domain or subdomain
   at its subfolder `public/`. Nothing outside `public/` is meant to be
   reachable from the web.
4. Open the site and enter the installation code it asks for; the code
   is in the file `var/install-code.txt` in the program folder, which
   only you can read by FTP. The installer then checks the server, asks for the database
   access, the storage folder, the club's language and time zone, how
   mail is sent and the first admin account, creates the tables and then removes itself.
5. Optional: enter the cron address shown under "System" in the admin area
   as an hourly cron job at your hoster. Without it, the daily digest and
   the cleanup run on the first page request after 22:00.

The settings are kept in the file `.env.local` in the program folder and
can be changed there. [docs/installation.md](docs/installation.md) has the
details for All-Inkl and Hetzner, every setting and a troubleshooting
table.

### Updating

Unpack the new ZIP and upload it over the old files. `.env.local` and the
folder `var/` (with the uploads, unless you chose another storage folder)
are not part of the ZIP and stay as they are. Then open the admin area: if
the new version needs changes to the database, a page offers to apply them
at the push of a button.

## Development

You need either PHP 8.2+ with Composer and a MySQL or MariaDB server, or
Docker.

```sh
# with local PHP (set DATABASE_URL in .env.local first)
composer install
composer check

# with Docker
docker compose build php
docker compose run --rm php composer install
docker compose run --rm php composer check
```

To try a release the way it runs on webspace, build the ZIP and start the
Apache container that stands in for a hoster (see the comments in
`compose.yaml`):

```sh
docker compose run --rm php bin/build-release.sh dev
docker compose --profile webspace up webspace
```

Pushing a tag like `v1.0.0` lets GitHub Actions build the ZIP and publish
it as a release.

`composer check` runs the same chain as CI: code style, static analysis,
architecture rules and tests. See [CONTRIBUTING.md](CONTRIBUTING.md) for
the individual commands and the architecture rules.

## License

Copyright (C) 2026 Fotokoha contributors

Fotokoha is free software: you can redistribute it and/or modify it under
the terms of the [GNU Affero General Public License](LICENSE) as published
by the Free Software Foundation, either version 3 of the License, or (at
your option) any later version. It is distributed in the hope that it
will be useful, but without any warranty; see the license for details.

What that means in practice:

- A club may install and use Fotokoha as it is, free of charge and
  without further obligations.
- Whoever runs a **modified** version for others must offer those users
  the source code of that version (section 13 of the license). The link
  to the source in the footer of every page is there for that; if you
  change the program, point it to your own source.
- Whoever passes Fotokoha on, changed or not, does so under the same
  license.
