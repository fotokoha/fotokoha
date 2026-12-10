# Security

## Reporting a vulnerability

Please do not open a public issue for a security problem. Use
**Security → Report a vulnerability** on the
[GitHub repository](https://github.com/fotokoha/fotokoha/security/advisories/new)
(private vulnerability reporting). You will get an answer within a week.

Fotokoha is maintained by volunteers. There is no bounty, but reporters
are credited in the changelog if they wish.

## Supported versions

Only the latest release gets security fixes. Updating is a matter of
uploading the new ZIP (see [docs/installation.md](docs/installation.md#updating)).

## What Fotokoha protects, and how

Shared webspace cannot run a virus scanner. The protection therefore
rests on two things: only files that really are pictures or videos are
accepted, and an original is never served or executed by the server.

| Risk | Measure |
| --- | --- |
| Malicious code disguised as a picture or video | The type is decided by content, never by file name. Pictures must match their signature and yield valid dimensions; for MP4, MOV, HEIC and HEIF the container structure is walked and must exactly fill the file. Whatever fails is rejected and deleted. |
| Execution of uploaded files | Storage outside the web root, plus a deny-all `.htaccess` in the storage folder. Stored names are reduced to safe characters and the extension follows the detected type. |
| Strangers seeing pictures | No route serves an original. Previews are re-encoded JPEGs and are served only to the session that uploaded the file. |
| Session theft | Random 256-bit token in a cookie (HttpOnly, SameSite=Lax, Secure on HTTPS, limited to the path of that link, expiring with it). The database holds only a hash of the token. |
| Guessed or forwarded link | 128-bit random link token; end date of at most 30 days; rate limits per address and link; limits per file, per uploader and per event. |
| Disk running full | Event limit set by the admin, check of free disk space, removal of unfinished uploads after 24 hours. |
| Attacks on the admin area | Passwords hashed with Argon2id, at least 12 characters; login blocked for 15 minutes after five failures; CSRF tokens on every form; separate firewall for `/admin`; a removed account or changed password ends sessions at once. |
| Forgotten admin password | Reset link by mail with a random 256-bit token, of which only the hash is stored; valid for one hour and once; the link starts with the configured `APP_URL`; the answer is the same whether or not an account exists; limited per sender and per mailbox. |
| Cross-site scripting | Twig auto-escaping; Content Security Policy without `unsafe-inline`, scripts and styles only from the site's own files; names supplied by uploaders are escaped in pages, README and XMP. |
| Cross-site requests | Every state change is a POST with a CSRF token. The upload endpoint demands the `Tus-Resumable` header, which another site cannot send without a preflight that is never granted. |
| Path manipulation | Folder and file names are only ever produced by two value objects that validate them. |
| Probing for ids and links | Unknown, foreign and malformed are all answered as "not found". |
| Forged links in mails | Links in the digest start with the configured `APP_URL`, not with the host name of a request. |
| Take-over of an uploaded but not yet installed copy | The installer only starts after entering a random code from a file outside the web root, which only someone with FTP or SSH access can read. Attempts are limited per address. |
| Secrets | `.env.local` is written with mode 0600 and lies outside the web root; a deny-all `.htaccess` in the program folder covers a domain pointed at the wrong folder. |

Every response carries `X-Content-Type-Options`, `X-Frame-Options`,
`Referrer-Policy`, `Permissions-Policy`, cross-origin policies,
`X-Robots-Tag: noindex, nofollow` and, on HTTPS, HSTS. No resource is
loaded from another host.

The server itself makes one outgoing request: about once a day it asks
the GitHub API for the latest release of Fotokoha, to tell admins that
an update is waiting. Only a version number of the form `1.2.3` is taken
from the answer; the link shown is built by Fotokoha, not read from the
answer. Nothing is downloaded or executed, so a forged answer can at
worst announce an update that does not exist. `UPDATE_CHECK=0` in
`.env.local` switches the request off.

## Known limits

- **No virus scan.** Videos are checked for their structure only; a
  crafted file can pass. Scan collected files on your own computer before
  opening them.
- **The link is the key.** Anyone who has it can upload until it expires.
  There is no PIN. Close the event if a link went astray.
- **Uploaders are not identified.** The name is whatever the person
  typed. The consent record shows what was agreed to and when, not who
  sat at the phone.
- **Rate limits count per IP address.** Behind a shared address (club
  evening, mobile carrier) several people share one budget; the numbers
  are generous for that reason and no substitute for the limits per event.
- **Whoever reads an admin's mail can take over the account** through
  "forgot password", as with any such function. There is no second
  factor.
- **HTTPS is assumed.** Without it, cookies and passwords travel in the
  clear. The installer warns but does not refuse.
- **Apache is assumed** for the `.htaccess` safety nets. On another web
  server, make sure only `public/` is reachable.
- **Files not collected stay on the server**, also after the link has
  expired. This is deliberate; collect regularly.

## For admins

- Point the domain at `public/` and nothing else.
- Use HTTPS and a long password that is used nowhere else.
- Treat the cron address like a password.
- Keep Fotokoha and the PHP version of the webspace up to date.
