# Installation

Fotokoha is made for ordinary PHP webspace. You need FTP access, a browser
and about fifteen minutes. No console, no SSH.

## What the server must offer

| | Needed | Unlocks |
| --- | --- | --- |
| PHP 8.2 or newer (tested with 8.2 to 8.5) with PDO-MySQL, GD, fileinfo, mbstring, intl | yes | everything; previews for JPEG, PNG, WebP, GIF |
| Argon2id for passwords (PHP's sodium extension or a PHP built with Argon2; usual on current webspace) | yes | |
| MySQL 8 or a current MariaDB (developed and tested with MariaDB 11.4) | yes | |
| HTTPS | yes, for real use | cookies and uploads are only protected with it |
| Apache with `.htaccess` (mod_rewrite) | yes | other web servers need their own rewrite rule to `public/index.php` |
| Imagick | no | previews for HEIC photos, if the installed version can read them |
| Cron job that calls a URL | no | daily digest on time at 22:00, regular cleanup |

The installer checks all of this on its first page and tells you what is
missing. The same list is shown later under **System** in the admin area.

Plan the disk space: an event with videos easily takes several gigabytes.
Each event gets its own limit, and Fotokoha refuses uploads when the disk
itself runs full.

## Step by step

1. **Download** `fotokoha-<version>.zip` from the
   [releases](https://github.com/fotokoha/fotokoha/releases) and unpack it on
   your computer. The folder `fotokoha` contains everything, including all
   libraries.
2. **Create a database** in your hoster's control panel. Note the server
   name, database name, user and password.
3. **Upload** the folder `fotokoha` by FTP. Put it next to, not into, the
   folder of another site.
   (Quicker with SSH or a web file manager: see
   [unpack the ZIP on the server](#for-the-experienced-unpack-the-zip-on-the-server).)
4. **Point a domain or subdomain at `fotokoha/public/`.** This is the one
   step that matters for security: only `public/` may be reachable from the
   web. The program, its settings and the uploaded files lie above it.
5. **Switch on HTTPS** for that domain (Let's Encrypt is enough) and select
   PHP 8.2 or newer.
6. **Open the site and enter the installation code.** The page asks for
   a code that Fotokoha has just written to the file
   `var/install-code.txt` in the program folder. Open that file by FTP
   (or `cat fotokoha/var/install-code.txt` over SSH) and type the code
   in. This proves that you are the one who uploaded the files; without
   it, whoever finds the address first could set up Fotokoha for
   themselves. The file is deleted after the installation.
7. **Follow the installer** through three pages:
   1. the server check,
   2. database access, name, language and time zone of the club, storage
      folder, and how mail is sent,
   3. the first admin account. On this page the tables are created.
8. **Log in** and create your first event.

After the last step the installer no longer exists: its address answers
"not found".

If your hoster cannot point a domain at a subfolder, do not put the whole
program into the web folder. The `.htaccess` in the program folder denies
all access as a last line of defence, but that is a safety net, not a
supported setup.

### All-Inkl

Menu names as found in the KAS (technical administration); they may change.

- Database: **Datenbanken → Neue Datenbank anlegen**. Database name and
  user are the same (`d0…`); the server is `localhost`.
- Domain target: **Domain** or **Subdomain → bearbeiten → Ziel**, enter
  `/fotokoha/public/`. Select the PHP version on the same page.
- HTTPS: on the same page under **SSL-Schutz**, activate Let's Encrypt and
  force SSL.
- Cron job: **Tools → Cronjobs**, URL from the System page, once per hour.
- Mail: "mail function of the webspace" works; a mailbox of your domain
  over SMTP is more reliable.

### Hetzner Webhosting

Menu names as found in konsoleH; they may change.

- Database: **Datenbanken → MariaDB/MySQL → Hinzufügen**. The server is not
  `localhost`; konsoleH shows its name (such as `sql….your-server.de`).
- Domain target: **Einstellungen → Servereinstellungen**, set the document
  root to `public_html/fotokoha/public`, or create a subdomain with that
  folder.
- PHP version: **Einstellungen → PHP-Konfiguration**.
- HTTPS: **SSL Manager**, Let's Encrypt.
- Cron job: **Einstellungen → Cronjob-Manager**, if your plan includes it.
  Enter the URL from the System page, once per hour.

Both descriptions are checked against real accounts before each major
release (see `release-checklist.md` in the repository). If a menu has
moved, please open an issue.

## For the experienced: unpack the ZIP on the server

Uploading thousands of small files by FTP takes a while. It is quicker to
upload the one ZIP file and unpack it on the webspace. This replaces
steps 1 and 3 above; everything else stays the same. You need either SSH
access or a web file manager of your hoster that can unpack archives.

### Where the ZIP belongs

The ZIP contains exactly one folder, `fotokoha`, with the program in it.
Unpack it in the folder that is to *contain* that folder, which is the
base folder of your webspace or wherever the folders of your other sites
lie:

```
<base folder>/                 upload and unpack the ZIP here
  fotokoha-1.0.0.zip
  fotokoha/                    created by unpacking
    public/                    the domain points here, and only here
    src/  vendor/  var/  …
  my-other-site/
```

Two mistakes to avoid:

- **Do not unpack inside a folder a domain points at, if you can avoid
  it.** If `<base folder>` itself is the web root of a domain, the
  program, its settings and later the uploads lie below an address of
  the web. Create the folder next to the web root, not below it. Where
  the hoster only allows folders below one web root, the `.htaccess` in
  the folder `fotokoha` denies all access from that side; check it by
  opening `https://<that domain>/fotokoha/.env` in a browser, which must
  answer "403 Forbidden".
- **Do not unpack inside an existing `fotokoha` folder.** That gives
  `fotokoha/fotokoha/…`, and the domain then points at an empty place.
  The ZIP brings its own top folder.

The base folder is typically `/www/htdocs/w0123456/` at All-Inkl. At
Hetzner it is `/usr/www/users/<user>/`, and the web root of the main
domain is its subfolder `public_html`; if your plan only allows document
roots below `public_html`, that folder is your base folder and the check
above applies.

### With SSH

SSH is part of the larger plans only; the hoster's control panel shows
the host name, the port and whether it has to be switched on first.

```sh
# on your computer: copy the ZIP into the base folder
scp fotokoha-1.0.0.zip user@example.org:

# log in and unpack
ssh user@example.org
pwd                               # the base folder, see above
unzip -q fotokoha-1.0.0.zip
ls fotokoha/public/index.php      # must exist
rm fotokoha-1.0.0.zip
```

If `scp` is not available, upload the ZIP by FTP into the same folder
and continue with `ssh`.

Unpack as the user of the webspace, never as another user: the web
server must be able to write to `fotokoha/var/` and to create
`fotokoha/.env.local`. No further command is needed. Do not run
`composer`, `bin/console` or anything else there; the installer in the
browser does the rest, and it is the path that is tested.

### With the hoster's web file manager

Many control panels have a file manager in the browser (called WebFTP
at All-Inkl and Hetzner).

1. Open it and go to the base folder (see above).
2. Upload `fotokoha-<version>.zip`.
3. Choose "unpack" or "extract" for the file, with the current folder as
   target. Not every file manager offers this; if yours does not, use
   SSH or the FTP upload of the unpacked folder.
4. Check that `fotokoha/public/index.php` exists, then delete the ZIP.

Large archives can run into the time limit of a web file manager. If the
folder `fotokoha/vendor` looks incomplete afterwards or the site answers
with an error, delete the folder `fotokoha` and unpack again, or use one
of the other ways.

### Updating this way

Upload the new ZIP into the same base folder and unpack it over the
existing folder:

```sh
unzip -q -o fotokoha-1.1.0.zip    # -o: overwrite without asking
rm fotokoha-1.1.0.zip
```

In a web file manager, choose "overwrite existing files". The ZIP
contains neither `.env.local` nor anything inside `var/`, so settings and
uploads stay untouched. Do not delete the old folder first. Then open
the admin area as described under [Updating](#updating).

Never leave a ZIP inside `public/`: anyone could download it from there.

## Scheduled work

Two things happen once a day at 22:00 in the club's time zone: the digest
mail to the admins (only on days with new uploads) and the removal of
uploads that were started more than 24 hours ago and never finished.

- **With a cron job:** enter the address shown under **System** as an
  hourly job. It contains a secret; treat it like a password.
- **Without one:** the same work runs on the first page anyone opens after
  22:00. The mail may then be late, but nothing is lost: the next digest
  covers everything since the previous one.

## Settings

The installer writes the settings to `.env.local` in the program folder.
To change one later, edit that file by FTP. Values are in single quotes and
taken literally; a value must not contain a single quote.

| Setting | Meaning |
| --- | --- |
| `APP_INSTALLED` | `1` once installed. Do not change. |
| `APP_SECRET` | Random secret of this installation. Do not change. |
| `APP_CLUB_NAME` | Name of the club, shown in the page header and as sender of mails (`[Fotokoha] Name`). May be empty; must not contain `'`. |
| `APP_URL` | Address of the site without a path, such as `https://fotos.verein.example`. Links in mails start with it, and without it no password reset mail is sent. Change it when the domain changes. |
| `APP_LOCALE` | Language of the club, `de` or `en`: README files in the storage folder, digest mail, made-up guest names. Pages follow each visitor's browser. |
| `APP_TIMEZONE` | Time zone for all times shown and for the 22:00 digest. |
| `DATABASE_URL` | Database access. User and password are percent-encoded. |
| `STORAGE_DIR` | Where the files to collect are stored. Outside `public/`; must not contain `%`. |
| `CHUNK_DIR` | Where unfinished uploads wait. Must be on the same disk as `STORAGE_DIR`. |
| `THUMBNAIL_DIR` | Where previews are kept. |
| `CRON_TOKEN` | Secret of the cron address. Empty means there is no such address. |
| `UPDATE_CHECK` | `1` (the default when the line is missing): about once a day the server asks GitHub for the latest release, and the System page and the digest say when an update is waiting. Nothing is downloaded and nothing about the installation is sent. `0`: never ask. |
| `MAILER_DSN` | How mail is sent: `native://default` (mail function of the webspace), `smtp://user:password@host:587`, or `null://null` (none). User and password are percent-encoded. |
| `MAILER_FROM` | Sender address of the digest. |

The System page shows which mail settings are in effect and sends a test
mail.

## Updating

Fotokoha does not update itself. It tells you when there is something
to update to: the System page and the daily digest name a newer release
and link to it (see `UPDATE_CHECK` under [Settings](#settings)). Where
the hoster blocks outgoing connections, that notice never comes; look at
the [releases](https://github.com/fotokoha/fotokoha/releases) yourself
from time to time.

1. Download and unpack the new ZIP.
2. Upload it over the old files. `.env.local` and the folder `var/` are not
   part of the ZIP and stay as they are.
3. Open the admin area. If the new version changes the database, a page
   offers to apply the changes at the push of a button. Until then
   uploaders see a short "maintenance" page.

Read the [changelog](../CHANGELOG.md) before a major update, and collect
or back up what is in the storage folder first.

## Moving or removing

- **Moving to another server:** copy the program folder including
  `.env.local` and `var/`, export and import the database, adjust
  `DATABASE_URL` and `APP_URL`.
- **Removing:** collect the files, delete the program folder and the
  storage folder, drop the database.

## When something does not work

| Symptom | Likely cause |
| --- | --- |
| A page listing folders, or "403 Forbidden", instead of the installer | The domain points at the program folder instead of `public/`. |
| "500 Internal Server Error" on every address | PHP older than 8.2, or `.htaccess` rules not allowed. Check the PHP version of the domain first. |
| The page says it cannot create `var/install-code.txt` | PHP may not write to the folder `var` in the program folder. Allow writing by FTP and reload. |
| The installation code is refused | Typed off the wrong file, or an old one: the code is in `var/install-code.txt` of *this* program folder. After ten wrong attempts, wait a quarter of an hour. |
| The installer refuses the storage folder | It lies inside `public/`, or PHP may not write there. Create it by FTP and allow writing. |
| The installer refuses the database | Read the server's message on the page; most often the server name is not `localhost` or the user lacks rights on the database. |
| Uploads stop with "not enough space" | The event limit or the disk is full. Collect files or raise the limit of the event. |
| "Forgot password" says it is unavailable | No mail transport is configured, or `APP_URL` is empty. |
| No digest mail | See **System**: is a transport configured, does the test mail arrive, does an admin have the digest switched on? Were there uploads that day? |
| HEIC photos show a symbol instead of a preview | Imagick is missing or cannot read HEIC. The upload itself is fine. |
| Pages look unstyled after an update | Not all files were uploaded; upload the ZIP's content again. |

Warnings and errors are written to `var/log/fotokoha.log` in the program
folder; the System page shows the latest entries. The file is limited to
about half a megabyte plus one older file (`fotokoha.log.1`). If not even
the login works, PHP's own error log at your hoster is the place to look.
