# Changelog

Notable changes per release. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/); versions follow
[Semantic Versioning](https://semver.org/).

Entries marked **Update note** need attention when updating.

## Unreleased

First public version. Nothing has been released yet; this section becomes
1.0.0.

Licensed under the GNU Affero General Public License, version 3 or later
(earlier development snapshots said MIT; no release was published under
it).

### Added

- Events with a time-limited upload link (at most 30 days), a storage
  limit and a rights declaration that every uploader agrees to.
- Uploads from the phone's browser: several files at once, in chunks,
  resuming after a lost connection (tus protocol, Uppy). Up to 2 GB per
  file and 10 GB per person and event.
- Accepted by content, not by name: JPEG, PNG, HEIC/HEIF, WebP, GIF, MP4,
  MOV.
- Uploaders see previews of their own files, delete them and add more.
- Storage as `event/uploader/` folders for collection by FTP, with a
  `README.md` (consent, declaration text, file list with SHA-256) and XMP
  sidecars for attribution. Originals stay bit-identical. A file taken
  out of the folder counts as collected.
- Admin area: events, accounts, system page with requirements, cron
  address, test mail and the latest entries of the error log
  (`var/log/fotokoha.log`).
- "Forgot password" for admins: a link by mail, valid for one hour.
- Deleting the record of one uploader, or a closed or expired event with
  all its records, once the files concerned have left the storage folder.
- Daily digest by mail at 22:00 on days with uploads; cleanup of
  unfinished uploads; both by cron URL or, without cron, on the first
  page request after 22:00.
- The installer asks for a code from a file in the program folder, so
  an uploaded but not yet installed copy cannot be taken over.
- Name of the club in the page header and as sender of mails.
- Every page links to an explanation of the name and to the project on
  GitHub.
- Update notice: about once a day the server asks GitHub for the latest
  release; the System page and the digest say when one is waiting.
  Nothing is downloaded or installed. `UPDATE_CHECK=0` switches it off.
- Web installer and database updates at the push of a button; release
  ZIP with all dependencies for webspace without SSH.
- German and English interface following the visitor's browser; club
  language for README files, mails and guest names.
- Rate limiting, strict Content Security Policy and security headers.
