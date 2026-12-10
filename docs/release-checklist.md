# Release checklist

What cannot be tested in CI: real webspace, real phones, real mail. Go
through this list before a major release, once on All-Inkl and once on
Hetzner Webhosting. Tick a box only for what you saw yourself; note the
hoster, tariff, PHP version and date at the top of your copy.

A failure is not a reason to work around it on the server. Open an issue
with the step, what you expected and what happened.

## 0. Before

- [ ] CI is green on the commit to release.
- [ ] `docker compose run --rm php bin/build-release.sh <version>` builds
      the ZIP; it installs in the local webspace container
      (`docker compose --profile webspace up webspace`).
- [ ] `CHANGELOG.md` has an entry for the version.

## 1. Installation

- [ ] Fresh database created in the control panel.
- [ ] Folder uploaded by FTP; (sub)domain points at `public/`; HTTPS on.
- [ ] Opening the site asks for the installation code and shows nothing
      else. `https://<domain>/var/install-code.txt` is not reachable.
- [ ] A wrong code is refused; the code from `var/install-code.txt`
      (read by FTP) opens the installer.
- [ ] Requirements page: everything required is met. Note which optional
      items are missing (Imagick, HEIC).
- [ ] A wrong database password gives a clear message, not an error page.
- [ ] Settings and account pages work; login works afterwards.
- [ ] `/install` now answers "not found"; `var/install-code.txt` is gone.
- [ ] The club's name appears beside the logo.
- [ ] The menu names in `docs/installation.md` still match the control
      panel. Correct them if not.

### Not reachable from the web

Open these addresses in a browser. Each must answer 403 or 404, never
show content:

- [ ] `https://<domain>/.env.local`, `https://<domain>/.env`,
      `https://<domain>/var/storage/`
- [ ] If the hoster gives the program folder its own address (for example
      through the main domain): `<that address>/fotokoha/.env.local`,
      `…/fotokoha/var/storage/`, `…/fotokoha/vendor/autoload.php`

## 2. Admin

- [ ] Create an event: the form suggests a folder, and the folder exists
      in the storage folder right after saving. The share text contains
      an `https://` link.
- [ ] On a phone and on a desktop, the menu stays in view while
      scrolling a long page (the event form); a refused form jumps to
      the first field in error, which is not hidden under the menu.
- [ ] Create a second admin; log in as that admin in another browser.
- [ ] Five wrong passwords block the login; it works again after 15 min.
- [ ] System page: version, free space and the cron address are shown;
      the error log is empty or explains itself.
- [ ] System page, the day after installing: it says when it last
      looked for a newer version, or that GitHub was not reached (then
      note for the hoster's page: outgoing connections are blocked).
- [ ] "Forgot password" on the login page: the mail arrives, its link
      starts with the right domain and sets a new password.
- [ ] The sender of the test mail reads "[Fotokoha] <name of the club>".
- [ ] Test mail arrives (note: inbox or spam?) with the hoster's mail
      function, and with an SMTP mailbox.

## 3. Upload, iPhone (Safari)

- [ ] The link opens; page is in the phone's language (German/English).
- [ ] Consent is required; without the checkbox nothing happens.
- [ ] Pick 20 photos (HEIC) and one short video from the gallery: all
      arrive, progress is shown per file.
- [ ] Previews appear for JPEG; HEIC shows a preview or the placeholder,
      matching what the requirements page said.
- [ ] Delete one file; it disappears.
- [ ] Close the tab, open the link again: "continue" shows the same files.
- [ ] Open the link from inside WhatsApp: the hint about the in-app
      browser appears.
- [ ] Switch the phone to flight mode in the middle of a large upload,
      then back: the upload continues by itself.
- [ ] Lock the screen during an upload for a minute: it continues or
      resumes after unlocking.

## 4. Upload, Android (Chrome)

- [ ] Same steps as for the iPhone.
- [ ] Also try a second browser if the phone has one (Samsung
      Internet, Firefox).

## 5. The large file

- [ ] Upload one video of close to 2 GB over Wi-Fi. It completes; the
      last step ("processing") does not time out. Note how long it took.
- [ ] The SHA-256 in `README.md` equals the hash of the file on the
      device (`shasum -a 256` on a computer copy).
- [ ] A file a little over 2 GB is refused at once with a clear message.
- [ ] A renamed text file (`notes.txt` → `notes.jpg`) is refused.

## 6. Collecting

- [ ] By FTP the storage folder shows `event/uploader/` with originals,
      `README.md` and, with credit wanted, `.xmp` files.
- [ ] README text is in the club's language and lists every file.
- [ ] A downloaded photo opens; Lightroom, digiKam or darktable shows the
      creator from the sidecar.
- [ ] Move one file away: it disappears from the uploader's page and
      counts as collected on the event page.
- [ ] Move a whole uploader folder away: the same for all its files, and
      the folder is not created again.

### Deleting

- [ ] With all files of one person moved away, *Delete record* removes
      the person from the event page; their browser starts anew.
- [ ] A closed event with nothing left to collect can be deleted and
      disappears from the overview; its link answers "not found".

## 7. Scheduled work

- [ ] Cron job set up with the address from the System page; calling the
      address in a browser answers "OK".
- [ ] After a day with uploads, the digest arrives at about 22:00 club
      time, in the club's language, with a link to the right domain.
- [ ] On a day without uploads, no mail.
- [ ] Without cron job (remove it for a day): the mail arrives after the
      first page view past 22:00.

## 8. Expiry and limits

- [ ] Set the event limit low (1 GB) and exceed it: clear refusal.
- [ ] After the link has expired, the page says so (and no upload works);
      files are still in the storage folder.
- [ ] Closing an event has the same effect at once.

## 9. Update

- [ ] Install the previous release, create an event with uploads, then
      upload the new ZIP over it.
- [ ] `.env.local`, storage folder and login survive.
- [ ] If the version changes the database: admin addresses lead to the
      update page, the button applies the change, uploader pages show the
      maintenance notice in between.
- [ ] Pages are styled and the upload still works (no stale cache).

## 10. Browser console

- [ ] On the upload page, the browser console (desktop Chrome and
      Firefox) shows no Content Security Policy violation while adding,
      uploading and deleting files.

## Release

- [ ] Version and date entered in `CHANGELOG.md`.
- [ ] Tag `v<version>` pushed; the release workflow attached the ZIP.
- [ ] The published ZIP installs (step 1 once more, briefly).
