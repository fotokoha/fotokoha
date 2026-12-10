# Contributing to Fotokoha

Thank you for helping. Code, identifiers and documentation are written in
English. The user interface is translated into German and English.

## License of contributions

Fotokoha is licensed under the GNU Affero General Public License,
version 3 or later (`AGPL-3.0-or-later`). By submitting a contribution
you agree that it is published under that license. New dependencies must
have a license compatible with it (MIT, BSD, Apache-2.0, LGPL and GPL-3
are; check with `composer licenses`).

## Setup

```sh
composer install
```

Without local PHP, prefix every command with `docker compose run --rm php`
(after `docker compose build php`). To check another PHP version, build
with `PHP_VERSION=8.5 docker compose build php` (the same variable
selects the PHP version of the `webspace` container). CI tests 8.2 to 8.5.

## Checks

A pull request can only be merged when the whole chain is green.

| Command | What it does |
| --- | --- |
| `composer check` | Everything below, in order |
| `composer cs` | Code style check (PHP-CS-Fixer, Symfony standard) |
| `composer cs:fix` | Fix code style |
| `composer stan` | Static analysis (PHPStan, level max) |
| `composer deptrac` | Architecture rules |
| `composer test` | All tests (migrates the test database first) |
| `composer test:unit` | Unit tests only, no database needed |

Run a subset of the tests:

```sh
vendor/bin/phpunit --testsuite unit
vendor/bin/phpunit tests/Functional/KernelBootTest.php
vendor/bin/phpunit --filter testKernelBootsInTestEnvironment
```

## Architecture rules

Fotokoha uses a hexagonal architecture. Deptrac enforces it.

| Layer | Contains | May depend on |
| --- | --- | --- |
| `src/Domain` | Entities, value objects, business rules | nothing |
| `src/Application` | Use cases (command + handler), port interfaces | Domain |
| `src/Infrastructure` | Adapters: HTTP, Doctrine, storage, mail, … | Application, Domain, libraries |

- Domain and Application never reference Symfony, Doctrine or any other
  library. If you need something technical, define a port in
  `src/Application/Port` and implement it in `src/Infrastructure`.
- A business rule lives in exactly one place: a value object or an entity.
- Doctrine mappings are XML files, so domain classes stay free of
  attributes.

## Code style

- `declare(strict_types=1)` in every file.
- Classes are `final` and properties `readonly` unless there is a reason.
  Classes mapped by Doctrine are the exception: they cannot be `final`,
  because Doctrine cannot build proxies for final classes before PHP 8.4.
- Small classes with one job. Prefer descriptive names over comments; add
  PHPDoc only where types alone do not show the intent.

## Tests

- `tests/Unit`: Domain and Application, with in-memory adapters. No
  database, no filesystem.
- `tests/Integration`: one adapter against the real technology. They need
  MySQL or MariaDB; with Docker the database starts automatically, without
  it set `DATABASE_URL` in `.env.local`.
- `tests/Functional`: full flows over HTTP.

Things that have cost time before:

- A test client sends `Accept-Language: en-us` unless told otherwise, and
  pages follow the browser. Tests that assert German text create the
  client with `server: ['HTTP_ACCEPT_LANGUAGE' => 'de']`.
- A test that boots the kernel with `debug => false` uses a compiled
  container that is never refreshed. Delete `var/cache/test` after
  changing services, listeners or configuration.
- After changing a Doctrine mapping, generate a migration
  (`bin/console doctrine:migrations:diff`) and commit it. It must run on
  MySQL 8 and MariaDB.

## Dependencies

Dependabot proposes updates of the Composer packages and the GitHub
Actions every Monday (`.github/dependabot.yml`); new major versions of
Symfony and Doctrine are left out on purpose. The JavaScript packages in
`importmap.php` are not covered: CI checks them for known
vulnerabilities with `bin/console importmap:audit`, and
`bin/console importmap:outdated` and `importmap:update` bring them up to
date. A security fix in a dependency only reaches clubs with a new
release, because the ZIP contains the dependencies.

## Translations

All text shown to people is a translation key in
`translations/messages.<locale>.yaml` (form errors in
`validators.<locale>.yaml`). German and English must have the same keys,
placeholders and number of plural variants; `TranslationsTest` checks
this. In a text with `|` plurals, do not start a variant with `word:`,
which Symfony reads as a label.

## Documentation

`docs/` is written for two kinds of readers: club admins
(`installation.md`, `operation.md`, `privacy-notice.md`) and developers
(`architecture.md`, `adapters.md`). When a change alters what an admin
sees or has to do, update the admin pages and `CHANGELOG.md` in the same
pull request. A decision that later contributors might want to reverse
belongs into `architecture.md` as an ADR.

## Security

Read [SECURITY.md](SECURITY.md) before touching uploads, storage,
sessions or headers. Report vulnerabilities privately, as described
there. Two rules have no exceptions: no route serves an original file,
and no template contains inline script or style.

## Constraints to keep in mind

Fotokoha targets shared webspace without SSH. Nothing may require a
console command, Node, a daemon or a guaranteed cron job on the server.
Uploaded originals are never modified, never served and never executed.
