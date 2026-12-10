# Fotokoha

A one-off uploader for clubs. After an event, members open a time-limited
link, agree to a rights declaration and upload their photos and videos from
their phone. Each uploader sees only their own files. The admin collects
everything by FTP from an `event/uploader/` folder structure.

Fotokoha runs on plain PHP webspace without SSH and is released under the
MIT license.

> **Status:** early development. There is no usable release yet. The flow from creating an event to collecting the files works; rate limiting, security headers, the daily digest and the installer are still being built.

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

- PHP 8.2 or newer with PDO-MySQL, GD, fileinfo, mbstring and intl
- MySQL or MariaDB
- HTTPS

Imagick and a cron job are optional and unlock extra features.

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

`composer check` runs the same chain as CI: code style, static analysis,
architecture rules and tests. See [CONTRIBUTING.md](CONTRIBUTING.md) for
the individual commands and the architecture rules.

## License

[MIT](LICENSE)
