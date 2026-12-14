# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project state

Work packages 0 to 9 are done: skeleton and CI, Domain, use cases and ports, Doctrine persistence, admin area, uploader entry, upload, manifest with own files, protection and operations, and installation. The whole flow works, from the release ZIP on: the web installer sets up database, storage, mail and the first admin; an admin creates an event and passes on the link; an uploader agrees to the rights declaration, uploads from the browser, sees previews of the own files and can delete them; the admin finds originals, `README.md` and XMP sidecars in `STORAGE_DIR/<event>/<uploader>/` and collects them by FTP, after which they count as collected. In the evening the admins get a digest by mail, and unfinished uploads are cleaned up.

Work package 10 is done and version 1.0.0 is released: the maintainer ran the tests on real webspace (`docs/release-checklist.md`). A release is made by moving the changelog's "Unreleased" entries under a version heading and pushing a tag `v<version>`; `.github/workflows/release.yml` then builds and publishes the ZIP. Only tag when the maintainer asks. Known gap: mail settings can only be changed in `.env.local` (the System page shows and tests them).

The repository is https://github.com/fotokoha/fotokoha.

The specification is `concepts/Fotokoha – Umsetzungsplan.md` (German). It exists only in the maintainer's working copy: it is git-ignored on purpose and must never be committed or quoted wholesale into the repository. It is the source of truth for scope, decisions and architecture; read the relevant section before implementing anything, and do not re-open the decisions in its "Entscheidungen" table without asking.

Ideas for later versions live beside it in `concepts/` (German, one file per topic; the whole folder is git-ignored and never to be committed). They are notes, not decisions: read the matching file before starting such a feature and confirm scope with the maintainer.

## Commands

The maintainer's machine has no local PHP or Composer. Run everything through Docker (Docker Desktop must be running); the image is PHP 8.2 with the required extensions:

```sh
docker compose build php                         # once, or after Dockerfile changes
docker compose run --rm php composer install
docker compose run --rm php composer check       # full chain, same as CI
```

Individual steps (prefix with `docker compose run --rm php`):

| Command | Purpose |
| --- | --- |
| `composer cs` / `composer cs:fix` | PHP-CS-Fixer check / fix |
| `composer stan` | Warm the dev cache, then PHPStan at level max |
| `composer deptrac` | Architecture rules |
| `composer test` | Migrate the test database, then all PHPUnit suites |
| `composer test:unit` | Unit suite only, needs no database |
| `composer db:test` | Create and migrate the test database (`fotokoha_test`) |
| `bin/console doctrine:migrations:diff` | Generate a migration after changing a mapping |
| `bin/build-release.sh <version> [folder]` | Build the release ZIP into `.tmp/release` (exports HEAD; `RELEASE_TREE` for another tree) |
| `bin/console fotokoha:admin:create <email>` | Create an admin account (asks for the password) |
| `vendor/bin/phpunit --testsuite unit` | One suite (`unit`, `integration`, `functional`) |
| `vendor/bin/phpunit tests/Functional/KernelBootTest.php` | One file |
| `vendor/bin/phpunit --filter testName` | One test |

Notes:

- `composer.json` pins `config.platform.php` to 8.2.0 so the lock file resolves for the lowest supported version. Do not raise it without changing the supported PHP range.
- PHPStan reads the compiled dev container (`var/cache/dev/Fotokoha_Infrastructure_KernelDevDebugContainer.xml`); run it via `composer stan`, which warms the cache first.
- On Windows, the working copy lives in the WSL2 file system, not on a Windows drive: on a Windows bind mount the full `composer check` took over 15 minutes, here it takes a little over one. Run git and Docker from inside WSL.
- The container runs as the developer's user (`user:` in `compose.yaml`, default 1000:1000, override with `HOST_UID`/`HOST_GID`), so files it writes are not owned by root.
- `docker compose run` starts the MariaDB 11.4 service automatically. Integration tests use the real database; every test starts with empty tables.
- Temporary files go into `.tmp/` in the project root (git-ignored).
- A test that boots the kernel with `debug => false` uses a compiled container that is never refreshed. After changing services, listeners or configuration, delete `var/cache/test` before running the tests locally, or such tests run against the old container.
- To try a release ZIP the way it runs on webspace: build it, then `docker compose --profile webspace up webspace` (Apache with mod_php and only the base-tier extensions, port 8090 or `WEBSPACE_PORT`, serving `.tmp/release/fotokoha`). Install with database server `database`, user `root`, password `fotokoha` and a database created for it. This is the only place where `.htaccess`, the prod environment and the installer run together; use it after touching any of them.
- To look at the app in a browser: `docker compose run --rm -p 8080:8080 php php -S 0.0.0.0:8080 -t public public/index.php`. Do not leave a compiled `public/assets/` around in development (`asset-map:compile`); with it present, asset changes are no longer picked up.

## What Fotokoha is

A one-off upload tool for clubs: members open a time-limited link, agree to a rights declaration and upload photos and videos of an event from their phone. Each uploader sees only their own files. The admin collects the files by FTP from an `event/uploader/` folder structure. Free software under AGPL-3.0-or-later (changed from MIT before the first release, on the maintainer's decision; the plan may still say MIT). The footer link to the source is also what section 13 of the licence asks for, so it must stay on every page.

## Constraints that shape every design choice

- **Target is plain PHP webspace without SSH** (All-Inkl, Hetzner). No CLI on the server, no Node, no daemons, no guaranteed cron. Anything that normally runs from the console (migrations, install, scheduled jobs) needs a web-triggered path. Releases ship as a ZIP that includes `vendor/` and built assets.
- **Tiered hosting**: the base feature set must work with PHP 8.2+, PDO-MySQL, GD, fileinfo, mbstring, intl. Imagick and cron are optional extras detected at runtime; never make them required.
- **Originals stay bit-identical.** Never rewrite an uploaded file (no embedded metadata, no re-encoding). Attribution goes into the per-uploader `README.md` and `.xmp` sidecar files. Only thumbnails are re-encoded.
- **Originals are never served or executed.** They are stored outside the webroot; the app delivers only re-encoded thumbnails, and only to the owning session.
- **"Collected" is inferred from the filesystem**: a file missing from storage means the admin fetched it by FTP. This check runs when listing files, so storage is not assumed to match the database.
- **Scheduled work has a fallback**: the daily digest (22:00, configured time zone, only on days with uploads) and cleanup run via a cron URL with secret token, or otherwise on the first request after 22:00.

## Architecture

Symfony 7.4 LTS, PHP 8.2+, Doctrine ORM + Migrations (MySQL/MariaDB), hexagonal architecture. Namespace `Fotokoha\`.

| Layer | Contains | May depend on |
| --- | --- | --- |
| `src/Domain` | Entities, value objects, business rules | nothing |
| `src/Application` | Use cases as Command + Handler (`UseCase/`), port interfaces (`Port/`) | Domain |
| `src/Infrastructure` | Adapters: HTTP controllers, Doctrine, storage, inspection, manifest, mail, thumbnails, installer | Application, Domain, libraries |

Deptrac enforces these rules in CI (`deptrac.yaml`). It also defines a `Vendor` layer (Symfony, Doctrine, League, Twig, Psr, …) that only Infrastructure may use; when adding a library with a new root namespace, add it to that collector or the rule will not cover it. The kernel is `Fotokoha\Infrastructure\Kernel`. Only Application and Infrastructure are registered as services (`config/services.yaml`); Domain classes are never container services. Consequences:

- Domain classes carry no framework or ORM attributes. Doctrine mappings are XML files in `Infrastructure/Persistence`.
- Everything technical sits behind a port: `FileStorage` (`Storage\LocalFileStorage`, plain `rename()`; Flysystem is not used), `ChunkStore`, `FileInspector`, `ThumbnailGenerator`, `ManifestWriter`, `DigestMailer`, the repositories, and `Clock` / `TokenGenerator` / `NameGenerator`. New capabilities (S3, Google Drive, ClamAV, ffmpeg, exiftool) are additional adapters behind existing ports, not changes to the core.
- Each business rule lives in exactly one place, in a value object or entity (`ValidityPeriod`, `ByteSize`, `StorageLimit`, `LinkToken`, `FileHash`, `MediaType`, `ConsentRecord`, `FolderName`, `StoredFileName`). Folder and file names are only ever produced through `FolderName` and `StoredFileName`; that is the path-traversal defence.

Domain conventions (follow them when extending the domain):

- The domain never reads the clock or generates randomness. Methods take the current time as a `\DateTimeImmutable` argument; ids, tokens and short ids are created outside and passed in as value objects.
- Value objects have private constructors and named factories that validate. Malformed input throws `Shared\InvalidValue`; a well-formed request the rules forbid throws a subclass of `Shared\RuleViolation` (`LimitExceeded` with a `LimitScope`, `UploadsNotAccepted`, `EventIsClosed`, `IllegalFileTransition`).
- Validation regexes end with `\z`, not `$`: `$` also matches before a trailing newline, which once let `"IMG_1.jpg\n"` through.
- An `UploaderSession` is only created at the moment of consent, so "no upload without consent" holds by construction. `ConsentRecord` stores the full `RightsDeclaration` (text and version), not just the version number, so later revisions cannot change what was agreed to.
- Sizes are binary: the 2 GB and 10 GB limits are 2 GiB and 10 GiB (`Upload\UploadLimits`).
- Names for storage are reduced to ASCII by `Shared\Transliteration`, a fixed replacement table. Do not switch to iconv or intl transliteration; their output differs between servers.

Application conventions:

- One use case is a `final readonly` command or query object plus an invokable `…Handler` in `src/Application/UseCase/<Area>/`. Commands carry scalars and `\DateTimeImmutable` only; handlers turn them into value objects, so controllers never build domain objects from request data.
- Ports live in `src/Application/Port`. Every port has a test double in `tests/Double`; add one whenever you add a port. `tests/Unit/Application/ApplicationTestCase` wires all doubles and offers `createEvent()`, `startSession()` and `upload()`.
- Uploaders are identified only by the raw session token from the cookie. Go through `Service\UploaderAccess`; use `authenticateWhileOpen()` unless the action must stay possible after the link has expired (only cancelling an upload does).
- Anything missing, foreign or malformed is reported as the same `Exception\NotFound`, so ids and tokens cannot be probed. Do not add distinguishable "forbidden" errors.
- Every read of an uploader's files goes through `Service\CollectionDetector::stillStored()`. That is where "missing from storage means collected" is applied; never list files straight from the repository for display.
- Limits are checked in `BeginUploadHandler` against stored bytes plus the announced sizes of unfinished uploads, so parallel uploads cannot overshoot together.
- `UploadCompleter` is the single path from received chunks to a stored file (size check, inspection, naming, thumbnail, move, record, manifest). A rejected file leaves no trace.
- `RunDueTasksHandler` is the single entry point for scheduled work, for both the cron URL and the page-request fallback. The digest covers everything since the previously covered boundary, not "today", so late or skipped runs lose nothing.
- Uploads arrive in parallel (Uppy sends several files at once). Announcing an upload, completing one and deleting a file each run inside `Mutex::synchronized('event-<id>', …)`, so limit checks, the choice of a free file name and the manifest always see what the previous request left behind. Anything new that reads and then writes the files of an event must take the same lock. The adapter is `System\FlockMutex`.
- `PendingUpload` (`src/Application/Upload`) is technical state for chunked uploads and deliberately not a domain aggregate.

Persistence conventions (`src/Infrastructure/Persistence`):

- Mappings are XML in `Mapping/<Domain|Application|Infrastructure>/`, named after the class path below the mapping prefix (`Event.Event.orm.xml` maps `Fotokoha\Domain\Event\Event`).
- Every single-value value object has its own DBAL type in `Type/` (extend `StringValueObjectType`), registered in `config/packages/doctrine.yaml`. Multi-value ones (`ValidityPeriod`, `RightsDeclaration`, `StorageLimit`, `ConsentRecord`) are embeddables.
- Mapped classes must not be `final`: on PHP 8.2 and 8.3 Doctrine cannot build proxies for final classes, and that only fails when the prod cache is warmed. `testProxiesCanBeGeneratedForEveryMappedClass` guards this. Everything else stays `final`.
- `Identifier` is `\Stringable` because Doctrine's identity map needs it; do not use the string conversion elsewhere.
- Moments use the `utc_datetime_immutable` type, never the stock `datetime_immutable`: DATETIME columns have no zone and hosts differ in their PHP default zone.
- Columns holding ids, tokens, hashes and storage names are `ascii_bin`. Link tokens are case-sensitive; a case-insensitive collation would make different tokens collide.
- Repositories flush on every `save()`/`remove()`. There is no unit of work spanning a use case.
- After changing a mapping, generate a migration and keep it; `testTheMigrationsProduceExactlyTheMappedSchema` fails when mappings and migrations diverge. Migrations must run on both MySQL 8 and MariaDB, and on the server they are executed from the admin area, not the console.

HTTP conventions (`src/Infrastructure/Http`, `templates/`, `translations/`):

- Controllers only translate between HTTP and commands. They catch `InvalidValue`, `RuleViolation` and `ApplicationError` and show the text chosen by `UserMessage::keyFor()`; exception messages are for developers and never reach the page.
- Symfony Security knows an admin only as `Security\AdminIdentity`, built from the domain's `AdminUser`. The provider reloads it on every request, so a removed account or a changed password ends the session at once.
- The `/admin` firewall has form login with CSRF, logout by POST with CSRF, and login throttling (5 attempts per 15 minutes). Every state-changing action is a POST with a CSRF token; there are no state-changing GET routes except the cron URL.
- Moments are shown and entered in the club's zone (`APP_TIMEZONE`, parameter `app.timezone`, bound as `string $timezone`). Calendar dates are formatted with `timezone=false` so they never shift by a day.
- All user-facing text is a translation key (`translations/messages.<de|en>.yaml`, constraint messages in `validators.<de|en>.yaml`). Both languages must have the same keys, placeholders and plural variants (`TranslationsTest`).
- There are two language questions. Pages follow the visitor's browser (`set_locale_from_accept_language`, German or English). What the club keeps follows `APP_LOCALE` (bound as `string $clubLocale`): README and sidecars, the digest mail, guest names. Never use the request locale for those.
- Links in mails start with `APP_URL` (bound as `string $siteUrl`, set by the installer), not with the host of the current request, which a visitor controls.
- Forms use `templates/form/theme.html.twig`: label, help, errors, then the control, tied together with `aria-describedby` and `aria-invalid`. A control in error also gets `autofocus`, and `assets/app.js` focuses the first problem, so a refused form never leaves the visitor at the top of the page.
- The header is sticky only when it carries a menu (`.site-header:has(.site-nav)`). Below 56rem the menu is a row of its own and a negative `top` lets the brand row scroll away; `scroll-padding-top` on `html` keeps focused fields out from under it. Keep those three in step when changing header heights.
- The footer of every page links to `/about` (`Controller\AboutController`: what the name means, in the words of the README) and to the project on GitHub (`AboutController::PROJECT_URL`). `/about` stays reachable before installation and during an update. These are the only external addresses in any page, and they are links, never loaded resources.
- `APP_CLUB_NAME` (Twig global `club_name`, bound as `string $clubName`) is shown beside the logo and names the sender of every mail through `Mail\MailSettings::sender()`: `[Fotokoha] Name`. Mails also carry `Content-Language`.
- The event form proposes a folder through `UseCase\Event\SuggestEventFolderHandler` (JSON at `admin_event_folder_suggestion`, used by `assets/app.js`; the same handler names the folder when the field is left empty). `CreateEventHandler` creates the folder through `FileStorage::prepareEventFolder()` and refuses the event when the target cannot be written.
- Pages follow the maintainer's web standards: one `h1`, skip link, 16 px base font, 44 px tap targets, colours only through the CSS variables in `assets/styles/app.css` (light and dark via `prefers-color-scheme`, no toggle), no external resources, JavaScript only as enhancement. Every response carries `X-Robots-Tag: noindex, nofollow`.
- Uploader pages live under `/u/{token}` and need no login. The session token travels in the `fotokoha_uploader` cookie (`Http\Uploader\SessionCookie`): HttpOnly, SameSite=Lax, Secure on HTTPS, scoped to the path of that one link and expiring with the link. The path scope is what gives a browser one session per event, so everything an uploader does, including the upload endpoint, must stay below `/u/{token}`.
- `OpenUploadLinkHandler` answers both "does this link exist and take uploads" and "does this browser have a session for it". Controllers use it instead of reading the cookie themselves. A closed or expired link answers 410 with a friendly page; an unknown one is a plain 404.
- Consent is a normal Symfony form with CSRF, so nobody can be made to agree from another site. "Start anew" (`?new=1`) creates a second session and leaves the first one untouched for the admin.
- The upload endpoint (`Controller\Uploader\TusController`, `/u/{token}/uploads`) is our own implementation of tus 1.0.0: core protocol plus the creation and termination extensions. `ankitpokhrel/tus-php` was evaluated and not used (last release February 2024, heavy dependencies, its own file handling would bypass our ports). The controller only maps headers to the four upload use cases. Refusals carry a code in the `X-Fotokoha-Error` header (`limit-file`, `limit-session`, `limit-event`, `storage-full`, `rejected`, `closed`, `no-session`, `not-found`, `invalid`, `conflict`, `rate-limited`); `assets/upload.js` turns the code into the message shown. Requests without `Tus-Resumable: 1.0.0` get 412, which is also the CSRF defence for this endpoint: another site cannot send that header without a CORS preflight, and none is granted.
- `Storage\FilesystemChunkStore` keeps each unfinished upload as `<id>.part` plus `<id>.state` in `CHUNK_DIR`. The state holds the byte count and the serialized SHA-256 context after exactly those bytes; every append first truncates the data file to that count, so a request that died mid-chunk cannot corrupt data or hash. `CHUNK_DIR` and `STORAGE_DIR` must be on the same disk so completion is a rename.
- `Inspection\ContentFileInspector` decides by content: images by signature plus `getimagesize()`, MP4/MOV/HEIC/HEIF by walking the top-level ISO boxes (`IsoMediaFile`), which must exactly fill the file and contain what a real file has. The accepted types are the parameter `app.accepted_media_types` in `config/services.yaml`.
- Uppy and its dependencies are vendored through AssetMapper's importmap (`importmap.php`, files in the git-ignored `assets/vendor/`, fetched by `composer install` via `importmap:install`). Nothing is loaded from a CDN at runtime. Only the session page loads them, through the `upload` entrypoint; all other pages load `app.js` alone. To update: `bin/console importmap:update`.
- `Manifest\FilesystemManifestWriter` writes `README.md` (who, consent, full declaration text, one table row per file with SHA-256) and, when attribution is wanted, `<file>.xmp` next to each original. It removes sidecars of files that are gone and never recreates a folder the admin has taken away. Its texts are translation keys under `manifest.`; uploader-supplied names are escaped for Markdown and XML.
- `Thumbnail\StoredThumbnailGenerator` keeps one JPEG (480 px) per picture in `THUMBNAIL_DIR`. It uses Imagick when loaded, GD otherwise; HEIC only with a capable Imagick; videos get none. Imagick is always given the format explicitly (`jpeg:path`), never asked to guess. EXIF orientation is read by `JpegOrientation` because the exif extension is not guaranteed. A failed preview never fails the upload; the thumbnail route then answers with a placeholder SVG.
- Previews are served by `OwnFilesController` only to the owning session. There is no route that serves an original, and none may be added.
- `EventListener\SecurityHeadersListener` sends the security headers with every response, including a Content Security Policy without `unsafe-inline`: scripts and styles only as files of our own origin. Keep it that way: no inline `<script>`, `<style>`, `style=""` or `on…=""` in templates (`SecurityHeadersTest` checks). The only inline scripts are the import map and its starter on the session page; they get a nonce through `importmap(…, {nonce: csp_nonce()})`. Style sheets are linked in the template, never imported from JavaScript: AssetMapper would load such an import through a `data:` script, which the policy forbids. A response that sets its own policy (the thumbnail) keeps it. With debug on, Symfony's exception page is exempt. `Referrer-Policy` is `same-origin`, not `no-referrer`, which would turn the `Origin` of our own form posts into `null`.
- `EventListener\UploaderRateLimitListener` limits the uploader side per IP address and link (`config/packages/rate_limiter.yaml`): links that turned out not to exist (per address; once used up, all `uploader_*` routes answer 429), new sessions, and announced uploads. Chunks of an announced upload are not counted. Only `uploader_entry` and `uploader_session` reveal whether a link exists, so only their 404s count as guesses; keep it that way when adding routes. The numbers are generous on purpose: members at a club evening share one address. Keys are HMACs of the address, never the address itself, and `System\DueTasksRunner` prunes expired limiter states. The tus endpoint answers 429 with `X-Fotokoha-Error: rate-limited`; Uppy then pauses and retries by itself.
- Scheduled work is triggered in two ways, both through `System\DueTasksRunner`: `Controller\CronController` (`/cron/{token}`, compared with `hash_equals` against `CRON_TOKEN`; no token configured means no such address; the one GET route that does work, because hosters can only call a URL) and `EventListener\DueTasksFallbackListener`, which asks `RunDueTasksHandler::isDue()` after GET page requests (`kernel.terminate`, not on tus or thumbnail requests) and never lets a failure reach the visitor. `RunDueTasksHandler` claims the digest period under `Mutex::synchronized('due-tasks', …)`, so parallel requests send one mail.
- Deleting (`UseCase\Event\DeleteEventHandler`, `RemoveUploaderHandler`, both through `Service\UploaderRecordEraser`) removes database records, previews and unfinished uploads, never anything in the storage target, and is refused with `Conflict::filesWaiting()` while a file concerned still lies there. An event must also have stopped taking uploads. This keeps the plan's decision that uncollected files stay until the admin takes them; do not add a delete that reaches into storage.
- "Forgot password" (`Controller\Admin\PasswordResetController`, `UseCase\Admin\RequestPasswordResetHandler`, `ResetPasswordHandler`, port `PasswordResetMailer`): 256-bit token by mail, only its SHA-256 on `AdminUser`, one hour, once. The answer never tells whether an account exists. The mail is only sent when `Mail\MailSettings::canSendSecretLinks()` (a transport and `APP_URL`); never build such a link from the request's host. Limits `admin_reset` (per sender, answers 429) and `admin_reset_address` (per mailbox, silent).
- `System\ErrorLog` is the PSR logger in prod (`when@prod` in `config/services.yaml`): warnings and worse go to `var/log/fotokoha.log`, one line per entry, set aside as `.1` at 512 KiB. The System page shows the latest entries. `framework.exceptions` logs every `HttpException` (404, 403, 429, 503) as notice, so they do not reach the file. Dev and test keep Symfony's stderr logger.
- `Mail\SymfonyDigestMailer` sends the digest as plain text (`templates/mail/digest.txt.twig`, keys under `mail.digest.`) through Symfony Mailer, synchronously. SMTP or the webspace's mail function is a matter of `MAILER_DSN` alone; the sender is `MAILER_FROM`. A transport failure is logged and swallowed. In translations with `|` plurals, do not start a variant with `word:`; Symfony takes that for a label and drops it.
- Installation and updates (`src/Infrastructure/Install`, `Controller\InstallController`, `Controller\Admin\UpdateController`, `Controller\Admin\SystemController`):
  - `APP_INSTALLED` decides. It is 0 in `.env` and 1 in `.env.dev` and `.env.test`; the installer sets it to 1 in `.env.local` as its last act. `EventListener\SetupGateListener` (after the router, before the firewall) sends every address to `/install` before that and answers 404 for the installer afterwards. Developers never see the installer; they use the console.
  - `Install\InstallCode`: before anything else the installer asks for a random code it has written to `var/install-code.txt` (parameter `app.install_code_file`), which only someone with FTP or SSH access can read. Until then no installer page reveals anything about the server. The unlocked state lives in the session; attempts are limited (`install_unlock`); the file is removed when the installation completes. Tests enter the code through `InstallerTest::unlock()`.
  - The installer has three steps: requirements (`Install\Requirements`, also shown on the System page), settings (database, storage folder, time zone, mail; written to `.env.local` by `Install\EnvFile`), and tables plus first admin. The third step is a separate request on purpose: only then does the container work with the database just configured.
  - `EnvFile` writes single-quoted values, which Dotenv reads literally, and refuses quotes and control characters. Secrets only appear percent-encoded inside `DATABASE_URL` and `MAILER_DSN`. That is why `doctrine.yaml` reads `DATABASE_URL` without `resolve:`; with it, the percent signs would be taken for parameters. The storage path is read with `resolve:` and must therefore not contain `%`.
  - `Install\SchemaMigrator` runs Doctrine migrations from a request. It closes the connection afterwards: MySQL commits on every schema statement, which leaves Doctrine's connection believing it is still inside a transaction, and anything saved later in the same request would be lost.
  - A release has a `VERSION` file, and `Kernel::getCacheDir()` appends the version to the cache folder. That replaces `cache:clear` after an update. `Install\StaleCaches` removes the folders of earlier versions as part of the scheduled work. `SchemaMigrator::isUpToDate()` keeps its answer in a marker file inside that cache folder, so pending migrations are looked for once per uploaded version. While some are pending, admin addresses lead to `/admin/update` (no login needed, because the login may depend on the migration; CSRF-protected) and everything else answers 503.
  - `Install\UpdateCheck` is the only outgoing request of the server: called from `System\DueTasksRunner` before the digest, it asks the GitHub API for the latest release at most every 20 hours (state in `update-check.json` in the cache folder), takes nothing but a `1.2.3` version from the answer and never throws or logs. The System page and the digest (`SymfonyDigestMailer`) show `availableVersion()`. It only works in a release (a working copy has no `VERSION`) and is switched off with `UPDATE_CHECK=0`. Nothing is downloaded; a self-update was deliberately left for after 1.0 and needs the maintainer's decision. Tests build one with `tests/Support/UpdateChecks` and put it into the container (`disableReboot()` first in functional tests).
  - `public/.htaccess` is the front controller for Apache and sets headers for static files; the `.htaccess` in the project root denies everything, in case a domain points at the wrong folder. Both are only exercised in the webspace container.
  - `bin/build-release.sh` builds the ZIP from `git archive` (so `export-ignore` in `.gitattributes` decides what ships), switches `.env` to `APP_ENV=prod`, installs without dev dependencies and compiles the assets. CI runs it on every push; `.github/workflows/release.yml` publishes it for tags `v*`. Never ship `.env.local.php` (`composer dump-env`): it would make Symfony ignore the `.env.local` the installer writes.
- Error pages (`templates/bundles/TwigBundle/Exception/`) use the site layout and are only rendered with debug off; `LoginTest` covers the 404 that way.
- A test client sends `Accept-Language: en-us` by default. Tests asserting German text create it with `server: ['HTTP_ACCEPT_LANGUAGE' => 'de']`.
- Functional tests use the `ResetsState` trait (admin tests through `AdminWebTestCase`). Time travel works with Symfony's `ClockSensitiveTrait::mockTime()`. Tests that touch files use `tests/Support/TemporaryFolder` (below `.tmp/test/`) and `tests/Support/SampleMedia` for small genuine media files. `tests/Functional/Uploader/UploaderScenario` offers the usual first steps (event, consent, upload). `tests/Support/OverridesEnv` changes an environment variable for one test (set it before creating the client); `tests/Functional/DropsSchema` empties the database for installer and update tests and restores it. Any GET page request in a test may run the scheduled work once; mails are asserted with Symfony's mailer assertions right after the request that sends them.

Aggregates: `Event`, `UploaderSession`, `UploadedFile`, `AdminUser`. Fixed limits: link validity at most 30 days, 2 GB per file, 10 GB per uploader session, per-event total set by the admin. No upload without recorded consent.

Upload path: Uppy in the browser, tus protocol, 5 MB chunks into `ChunkStore`. After the last chunk: inspect (signature and structure, not file extension), SHA-256, move to storage, rewrite the uploader's README and sidecars. The hash must be computed incrementally while chunks arrive; re-reading a 2 GB file at the end will hit webspace time limits. Limits are checked at upload creation (announced size) and again at completion (actual size).

Frontend: Twig, Symfony AssetMapper, Uppy. No Node build step.

## Testing strategy

- `tests/Unit`: Domain and Application, using in-memory adapters instead of database and filesystem. Target at least 90 % coverage of these two layers.
- `tests/Integration`: each adapter against the real technology (Doctrine against MariaDB, storage against a temp folder, inspectors against genuine and manipulated sample files).
- `tests/Functional`: full flows over HTTP with Symfony `WebTestCase`.

CI (GitHub Actions) runs on PHP 8.2, 8.3, 8.4 and 8.5 (the four jobs are required checks of the `main` ruleset on GitHub; a new version in the matrix must be added there too): PHPUnit, PHPStan at the highest level, Deptrac, PHP-CS-Fixer (Symfony standard), `composer audit`. On 8.2 it also runs `importmap:audit` for the JavaScript packages and builds the release ZIP. Dependabot (`.github/dependabot.yml`) proposes Composer and GitHub Actions updates weekly, without new major versions of Symfony and Doctrine; it cannot read `importmap.php`.

## Documentation

`README.md` (purpose, name, quick start), `docs/installation.md` and `docs/operation.md` (for club admins), `docs/privacy-notice.md` (stored data and a notice template, English and German), `SECURITY.md` (reporting, protection model, known limits), `docs/architecture.md` (layers and ADRs), `docs/adapters.md`, `CONTRIBUTING.md`, `CHANGELOG.md`, `docs/release-checklist.md` (manual tests on real webspace). All of it ships in the release ZIP except `docs/brand.md`. A change to what an admin sees or does updates the admin pages and the changelog in the same commit; statements in the docs must be checked against the code, not the plan (the plan still says Flysystem, for instance).

## Conventions

- Code, identifiers and repository docs are in English. The UI is German and English via Symfony Translation. The plan document and conversation with the maintainer are in German.
- `final` and `readonly` by default. Small single-purpose classes. Descriptive names instead of comments; PHPDoc only where types alone do not show intent.
- Work proceeds in the numbered work packages (0 to 10) from the plan. Each ends with green CI and a runnable state the maintainer reviews before the next one starts.
- Security measures listed in the plan's "Sicherheitskonzept" table (hashed session tokens, cookie flags, CSP, separate `/admin` firewall, rate limiting, `.htaccess` in the storage folder) are requirements, not suggestions.
