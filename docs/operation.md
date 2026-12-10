# Running Fotokoha

For the admins of a club: from creating an event to having the files on
your own computer.

## An event from start to finish

1. **Create the event** under *Events → Create event*: title, date, target
   folder (Fotokoha suggests a free name built from date and title and
   creates the folder at once), how long the link
   is valid (at most 30 days), how much space the event may take, and the
   rights declaration every uploader has to agree to. Adapt that text to
   your club; the default is a starting point, not legal advice.
2. **Pass on the link.** The event page offers a ready-made text with the
   link and its end date to copy into the club's group chat. Whoever has
   the link can upload, so share it only with the people meant.
3. **Members upload.** They open the link, optionally give their name,
   agree to the declaration, choose whether they want to be credited, and
   pick photos and videos from their gallery. Uploads continue after a lost
   connection. Each person sees only their own files and can delete them
   or add more while the link is valid.
4. **Collect the files by FTP** (see below).
5. **Close the event** when you have everything, or let the link expire.
   A closed event cannot be reopened; an expired link can be extended as
   long as the 30 days since it was created are not used up.

### Limits

- 2 GB per file, 10 GB per person and event. These are fixed.
- The total per event is what you set. Once it is reached, further uploads
  are refused with a clear message.
- Accepted are JPEG, PNG, HEIC/HEIF, WebP, GIF, MP4 and MOV. Fotokoha looks
  at the content, not the file name; anything else is rejected and leaves
  no trace.

### What uploaders should know

- The session lives in a cookie of that one browser. On another device, or
  after the browser's data was cleared, a person starts anew and no longer
  sees the earlier files. Nothing is lost for you: both folders stay.
- Links opened inside WhatsApp or another app often use a built-in browser
  that forgets cookies. The page shows a hint to open the link in the
  normal browser.
- Without a name, a made-up one is used (`guest-blue-woodpecker`).

## Collecting the files

Everything lies in the storage folder chosen during installation (by
default `var/storage` in the program folder):

```
<storage folder>/
  2026-12-05_summer-party/          one folder per event
    anna-schmidt_7f3a/              one folder per uploader session
      README.md
      IMG_0412.jpg
      IMG_0412.jpg.xmp
      VID_0033.mov
      VID_0033.mov.xmp
    guest-blue-woodpecker_02c9/
      README.md
      …
```

**Move** the folders to your computer with your FTP program (download,
then delete on the server, or use "move" if the program offers it). A file
that is no longer in the storage folder counts as collected: it disappears
from the uploader's view, and the event page counts it as collected. There
is nothing to tick off.

- You can move single files, an uploader folder or a whole event folder.
- Do not put files back and do not rename files on the server; Fotokoha
  would not recognise them.
- Fotokoha never deletes files that have not been collected, not even
  after the link has expired. The event page and the digest show how much
  is still waiting. Collect regularly: uploads you no longer need on the
  server are neither a privacy risk nor in the way of the next event.

### README.md and XMP files

Each uploader folder has a `README.md`, rewritten after every change:

- event, name of the uploader, whether they want to be credited,
- when they agreed and the full text of the declaration they agreed to,
- a table of their files with size, type, time of upload and SHA-256.

Keep it together with the pictures. The originals are stored bit for bit
as they came from the phone, so the SHA-256 lets you show later which file
was handed over under which declaration.

If the person wants to be credited, each file has a sidecar
`<file>.xmp` with creator, rights notice and credit line. Lightroom,
digiKam, darktable and other photo managers read these files when they lie
next to the picture. Nothing is written into the pictures themselves.

### Scan what you collected

Fotokoha only accepts files that really are pictures or videos, and it
never serves or runs an original. It cannot run a virus scanner on shared
webspace, and videos are only checked for their structure. Treat collected
files like any file from the internet: let your computer's virus scanner
look at them before opening.

## The daily digest

On days with new uploads, every admin who has it switched on gets one mail
at 22:00 (club time): per event the new uploaders, number and size of new
files, storage used and how long the link is still valid. Switch it per
account under *Accounts*. When a newer release of Fotokoha is waiting,
the mail says so in its last lines. Whether mail works at all is shown under
*System*, where you can send a test mail.

## Accounts

All admins have the same rights. Under *Accounts* you create and remove
accounts and change your own password; a changed password or a removed
account ends that person's sessions at once. After five failed logins the
login is blocked for a quarter of an hour.

**Forgot the password?** The login page has a link for that. You get a
mail with a link that is valid for one hour and works once. This needs
working mail (see *System*) and the setting `APP_URL`, which the installer
writes.

If the installation sends no mail, another admin can remove the account
and create it again. If nobody can log in any more, open the database in
your hoster's phpMyAdmin and replace the `password_hash` of your row in
the table `admin_users` with a new Argon2id hash. Any computer with PHP
produces one:

```sh
php -r 'echo password_hash("a new long password", PASSWORD_ARGON2ID), "\n";'
```

Then log in and change the password under *Accounts*.

## The System page

- the cron address (see [installation](installation.md#scheduled-work)),
- how mail is sent, with a test mail,
- what the server offers (the installer's check),
- the installed version and the free disk space,
- whether a newer release is waiting, with a link to its changes and
  the ZIP. Fotokoha learns this by asking GitHub about once a day and
  never installs anything itself; updating is described under
  [installation](installation.md#updating). The line also says when the
  check last ran, or that GitHub could not be reached, which is harmless
  and common where a hoster blocks outgoing connections,
- the latest entries of the error log. The complete log is
  `var/log/fotokoha.log` in the program folder; attach it when you report
  a bug.

## Data and privacy

What Fotokoha stores, where and for how long is listed in
[privacy-notice.md](privacy-notice.md), together with a text you can adapt
for your club's privacy notice.

### Deleting what is recorded

The event page lists who uploaded. Two things can be deleted there:

- **The record of one person** (*Delete record*): name, consent, file list
  and previews. Use it when someone asks to be removed.
- **A whole event** (*Delete event*), once it is closed or expired: the
  event and the records of all its uploaders.

Both are only offered when none of the files concerned is left in the
storage folder. Fotokoha never deletes there; collect the files, or
delete them by FTP if they are to be destroyed. After deleting a record,
the `README.md` you collected is the only proof of consent, so decide
first whether you still need it.

## Backups

Fotokoha is a hand-over point, not an archive. Worth backing up are the
database and `.env.local`; the files themselves are safest once collected.
