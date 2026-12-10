# Architecture

Fotokoha is a Symfony 7.4 application (PHP 8.2+, Doctrine ORM, MySQL or
MariaDB) built as a hexagon: the rules of the application know nothing
about HTTP, the database or the file system.

## Layers

| Layer | Contains | May depend on |
| --- | --- | --- |
| `src/Domain` | Entities, value objects, business rules | nothing |
| `src/Application` | Use cases (command + handler), ports | Domain |
| `src/Infrastructure` | Adapters: HTTP, Doctrine, storage, inspection, manifest, thumbnails, mail, installer | Application, Domain, libraries |

Deptrac checks these rules on every push (`deptrac.yaml`).

- **Domain.** Aggregates `Event`, `UploaderSession`, `UploadedFile`,
  `AdminUser`. Every rule lives in exactly one value object or entity
  (`ValidityPeriod`, `StorageLimit`, `LinkToken`, `FolderName`,
  `StoredFileName`, `ConsentRecord`, …). The domain never reads the clock
  and never creates randomness; both are passed in.
- **Application.** One use case is a `final readonly` command plus an
  invokable handler in `src/Application/UseCase/<Area>/`. Everything
  technical is a port in `src/Application/Port`.
- **Infrastructure.** One folder per concern. Controllers only translate
  between HTTP and commands.

## Ports and adapters

| Port | Job | Adapter |
| --- | --- | --- |
| `EventRepository`, `UploaderSessionRepository`, `UploadedFileRepository`, `AdminRepository`, `PendingUploadRepository`, `AppStateStore` | Persistence | Doctrine ORM (`Persistence/`) |
| `FileStorage` | Put a finished file into the target, check existence, delete, free space | `Storage\LocalFileStorage` |
| `ChunkStore` | Keep unfinished uploads and their running hash | `Storage\FilesystemChunkStore` |
| `FileInspector` | Decide by content whether a file is a genuine picture or video | `Inspection\ContentFileInspector` |
| `ThumbnailGenerator` | Re-encoded previews | `Thumbnail\StoredThumbnailGenerator` (Imagick, else GD) |
| `ManifestWriter` | `README.md` and XMP sidecars | `Manifest\FilesystemManifestWriter` |
| `DigestMailer` | Daily digest | `Mail\SymfonyDigestMailer` |
| `Mutex` | One request at a time per event | `System\FlockMutex` |
| `Clock`, `IdGenerator`, `TokenGenerator`, `NameGenerator`, `PasswordHasher` | Time, ids, randomness, guest names, password hashes | `System/`, `Http/Security/` |

Every port has a test double in `tests/Double`. How to add an adapter is
described in [adapters.md](adapters.md).

## The way of a file

1. The browser (Uppy) announces an upload over tus:
   `POST /u/{token}/uploads` with the size. `BeginUploadHandler` checks,
   under the event's lock, the link, the session and all limits against
   stored bytes plus announced sizes of unfinished uploads.
2. Chunks of 5 MB arrive as `PATCH`. `FilesystemChunkStore` appends them
   and carries the SHA-256 state along, so nothing is read twice.
3. After the last byte `UploadCompleter` runs, again under the lock: size
   check, inspection by content, choice of a free file name, preview, move
   into the storage target, database record, README and sidecars. A file
   that fails any step leaves no trace.
4. Whenever files are listed, `CollectionDetector` checks which of them
   are still in the storage target. A missing file becomes "collected".

## Decisions

Each entry: the context, what was decided, and what follows from it.

### ADR 1: Plain webspace is the target

Clubs have shared hosting, not servers. Fotokoha therefore needs no
console, no Node, no daemon and no guaranteed cron job on the server.
Releases are ZIP files including `vendor/` and compiled assets; the
installer, database migrations and scheduled work all have a path that
starts with a web request. Optional abilities of a server (Imagick, cron)
are detected at run time and never required.

### ADR 2: Hexagonal architecture, enforced

The storage target, the file inspection and the preview are the parts
most likely to change (S3, ClamAV, ffmpeg). They sit behind ports, and
Deptrac fails the build when Domain or Application reach for a library.
Cost: more classes and XML mappings instead of attributes. Benefit: the
rules are tested without database or file system, in milliseconds.

### ADR 3: Originals stay bit-identical; attribution goes next to them

Writing a name into a picture changes the file, risks damaging it and
makes its hash differ from the one on the member's phone. Fotokoha never
rewrites an upload. Attribution and consent go into `README.md` and XMP
sidecars; the SHA-256 in the README ties each file to the declaration it
was handed over under.

### ADR 4: Originals are never served

There is no route that delivers an original, and none may be added.
Originals lie outside the web root; the application serves only
re-encoded JPEG previews, and only to the session that uploaded the file.
This is what makes it acceptable that shared hosting cannot run a virus
scanner: a malicious file that slipped through inspection is never
executed or handed to another visitor.

### ADR 5: "Collected" is read from the file system

Admins fetch files by FTP, outside the application. Instead of asking
them to tick something off, a file missing from the storage target counts
as collected. The check runs wherever files are listed, so the database
is never assumed to match the disk. Consequence: files must not be
renamed or put back on the server.

### ADR 6: Our own tus endpoint

Uploads of up to 2 GB over mobile connections need chunks and resuming;
tus with Uppy provides both. `ankitpokhrel/tus-php` was evaluated and
not used: no release since February 2024, heavy dependencies, and its own
file handling would bypass our ports. `TusController` implements tus
1.0.0 core plus the creation and termination extensions and only maps
headers to four use cases.

### ADR 7: The hash is computed while chunks arrive

Reading a 2 GB file again at the end would exceed the time limit of
shared hosting. The chunk store keeps the serialized SHA-256 context next
to the data and truncates the data to the recorded length before every
append, so a request that died mid-chunk corrupts neither. Completion is
a `rename()`, which is why chunk folder and storage folder must be on the
same disk.

### ADR 8: A lock per event instead of database transactions

Uppy sends several files at once. Limit checks, the choice of a free file
name and the README must each see what the previous request left behind,
and they involve the file system, which no database transaction covers.
Announcing, completing and deleting therefore run inside
`Mutex::synchronized('event-<id>')`, implemented with `flock`.

### ADR 9: Sessions without accounts

Uploaders have no login. A random 256-bit token in a cookie identifies
the session; the database holds only its hash. The cookie is scoped to
the path of that one link, which gives a browser one session per event,
and a session only comes into being at the moment of consent, so there
is no upload without a recorded agreement. `ConsentRecord` stores the
full text agreed to, not a version number.

### ADR 10: Unknown, foreign and malformed look the same

Anything missing, belonging to someone else or malformed is answered as
"not found". Ids and tokens cannot be probed, and there are no
distinguishable "forbidden" answers.

### ADR 11: Scheduled work with a fallback

The digest and the cleanup run through a cron URL with a secret token
or, where no cron job exists, after the first page request past 22:00.
Both lead to `RunDueTasksHandler`, which claims the period under a lock.
The digest covers everything since the previously covered moment rather
than "today", so a late or skipped run loses nothing.

### ADR 12: Configuration in `.env.local`, cache per version

Without a console there is no `cache:clear`. A release carries a
`VERSION` file and the kernel appends it to the cache folder, so a new
version starts with a fresh cache; folders of earlier versions are
removed by the scheduled work. Settings are written by the installer to
`.env.local` in single quotes, which Dotenv reads literally.
`.env.local.php` is never shipped, because it would override that file.

### ADR 13: Strict Content Security Policy

Scripts and styles come only from files of our own origin; there is no
inline script, style or event handler in any template. The import map on
the upload page is the one exception and carries a nonce. Nothing is
loaded from another host, at run time or otherwise.

### ADR 14: Two languages, two questions

Pages follow the visitor's browser (German or English). What the club
keeps – README files, the digest mail, made-up guest names – follows the
club's language `APP_LOCALE`, so a folder does not change language with
the phone of whoever uploaded.

### ADR 15: Names are reduced to ASCII with a fixed table

Folder and file names are only produced by `FolderName` and
`StoredFileName`; that is the defence against path manipulation.
Transliteration uses a table in the code instead of iconv or intl, whose
output differs between servers.

### ADR 16: An update is announced, not installed

About once a day, as part of the scheduled work, `Install\UpdateCheck`
asks the GitHub API for the latest release and remembers the answer in
the cache folder. The System page and the digest then name the newer
version. The application does not download or unpack anything: code that
can replace itself is the most valuable target on a server, and the
admin's FTP upload already is a deliberate, verifiable act. The check
sends nothing about the installation, takes only a version number from
the answer, fails silently and can be switched off (`UPDATE_CHECK=0`).
