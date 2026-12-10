# Privacy: what Fotokoha stores, and a notice to adapt

The club that runs Fotokoha is responsible for the data in it. This page
lists the facts a privacy notice needs and offers a text to start from.

**This is not legal advice.** The template describes what the software
does. Whether it fits your club, which legal basis applies and what else
your notice must contain is for you, or your data protection officer, to
decide.

## What is stored

| Data | Where | How long |
| --- | --- | --- |
| Name the uploader entered, or a made-up guest name | Database; `README.md` and folder name in the storage folder; XMP files if credit is wanted | Database: until an admin deletes the record or the event. Files: until collected or deleted |
| Consent: time, full text of the declaration, whether credit is wanted | Database; `README.md` | as above |
| Uploaded photos and videos, unchanged, including any metadata the phone wrote into them (time, camera, possibly location) | Storage folder outside the web root | Until the admin collects them, or the uploader deletes them while the link is valid |
| Per file: original name, size, type, time of upload, SHA-256 | Database; `README.md` | as above |
| Previews (re-encoded, without the original's metadata) | Preview folder outside the web root | Until the file is collected or deleted |
| Session token of the uploader | Cookie in the browser; only a hash in the database | Cookie: until the link expires |
| Admin accounts: email address, password hash; after "forgot password" the hash of a reset token for one hour | Database | Until the account is removed |
| IP address | Not stored. A keyed hash of it serves as a counter for rate limiting | Minutes to an hour, then pruned |

Also good to know:

- **Cookies:** one for the uploader's session (`fotokoha_uploader`), one
  for the session that carries form protection and the admin login. Both
  are technically necessary; there are no others.
- **No tracking, no third parties:** no analytics, no fonts, scripts or
  pictures from other servers. Every page is marked `noindex`.
- **One request to GitHub:** about once a day the server asks GitHub
  which release of Fotokoha is the latest, so the System page can say
  that an update is waiting. The request comes from the server, not from
  any visitor's browser, and carries nothing about the installation, the
  club or its uploaders; GitHub sees the server's IP address, as with any
  request. `UPDATE_CHECK=0` in `.env.local` switches it off.
- **Mail:** the daily digest and password reset links go to admins only.
  The digest contains names of events, numbers and sizes, and no names
  of uploaders.
- **Logs:** Fotokoha's own error log (`var/log/fotokoha.log`) records
  errors of the program, not visits, and no IP addresses. The web
  server's access logs are kept by the hoster and usually contain IP
  addresses. Ask your hoster how long, and conclude a data
  processing agreement with them.
- **Who can see what:** an uploader sees previews of their own files in
  the browser they used. Admins see events, names and numbers in the
  admin area, and the files by FTP.
- **Deleting on request:** files are deleted in the storage folder by
  FTP. After that, the event page offers *Delete record* for the person:
  name, consent, file list and previews are removed from the database.
  A closed or expired event can be deleted as a whole in the same way.
- **Location data in pictures:** phones often embed where a photo was
  taken. Fotokoha does not remove it, because originals stay unchanged.
  Consider this before publishing pictures.

## Template (English)

Replace everything in square brackets.

> ### Uploading photos and videos
>
> **Who is responsible:** [name and address of the club, contact,
> data protection officer if there is one].
>
> **What for:** We collect photos and videos of our events from members
> and guests in order to [document club life / use them in our club
> magazine / publish a selection on our website, as described in the
> rights declaration you agree to before uploading].
>
> **What we process:** the files you upload, including the information
> your device stored in them (such as time, camera model and possibly the
> place); the name you enter, if any; the time and wording of your
> agreement and whether you want to be credited; file names, sizes and
> checksums. Your IP address is used briefly, as a keyed hash,
> to limit abuse, and is not stored permanently by the upload tool.
>
> **Legal basis:** [your consent, Art. 6(1)(a) GDPR / our legitimate
> interest, Art. 6(1)(f) GDPR – to be decided by the club]. You can
> withdraw consent at any time for the future.
>
> **Cookies:** The upload page sets a technically necessary cookie so
> that you can see, add to and delete your own uploads. It expires when
> the upload link does. There is no tracking.
>
> **Who receives the data:** The files are stored with our hosting
> provider [name, country], who processes them on our behalf, and are
> then moved to [where the club keeps them]. Only [the board / the media
> team] has access. [Recipients of published pictures, if any.]
>
> **How long:** Files stay on the upload server until we have collected
> them, normally within [period] after the event. We keep the collected
> files and the record of your agreement for [period / as long as we use
> the pictures].
>
> **Your rights:** access, rectification, erasure, restriction,
> objection and data portability, and the right to complain to a
> supervisory authority [name]. While the link is valid you can delete
> your uploads yourself; after that, write to [contact].

## Vorlage (Deutsch)

Alles in eckigen Klammern ersetzen. **Keine Rechtsberatung.**

> ### Hochladen von Fotos und Videos
>
> **Verantwortlich:** [Name und Anschrift des Vereins, Kontakt,
> gegebenenfalls Datenschutzbeauftragte].
>
> **Zweck:** Wir sammeln Fotos und Videos unserer Veranstaltungen von
> Mitgliedern und Gästen, um [das Vereinsleben zu dokumentieren / sie in
> der Vereinszeitung zu verwenden / eine Auswahl auf unserer Website zu
> veröffentlichen, wie in der Rechteerklärung beschrieben, der Sie vor
> dem Hochladen zustimmen].
>
> **Was wir verarbeiten:** die hochgeladenen Dateien einschließlich der
> Angaben, die Ihr Gerät darin gespeichert hat (etwa Zeitpunkt,
> Kameramodell und möglicherweise der Ort); den Namen, falls Sie einen
> angeben; Zeitpunkt und Wortlaut Ihrer Zustimmung und ob Sie eine
> Namensnennung wünschen; Dateinamen, Größen und Prüfsummen. Ihre
> IP-Adresse wird kurzzeitig als nicht umkehrbarer Prüfwert
> verwendet, um Missbrauch zu begrenzen, und vom Upload-Werkzeug nicht
> dauerhaft gespeichert.
>
> **Rechtsgrundlage:** [Ihre Einwilligung, Art. 6 Abs. 1 lit. a DSGVO /
> unser berechtigtes Interesse, Art. 6 Abs. 1 lit. f DSGVO – vom Verein
> festzulegen]. Eine Einwilligung können Sie jederzeit für die Zukunft
> widerrufen.
>
> **Cookies:** Die Upload-Seite setzt ein technisch notwendiges Cookie,
> damit Sie Ihre eigenen Uploads sehen, ergänzen und löschen können. Es
> läuft mit dem Upload-Link ab. Es findet kein Tracking statt.
>
> **Empfänger:** Die Dateien liegen bei unserem Hosting-Anbieter [Name,
> Land], der sie in unserem Auftrag verarbeitet, und werden dann nach
> [Ablageort des Vereins] verschoben. Zugriff hat nur [der Vorstand /
> das Medienteam]. [Empfänger veröffentlichter Bilder, falls zutreffend.]
>
> **Speicherdauer:** Die Dateien bleiben auf dem Upload-Server, bis wir
> sie abgeholt haben, in der Regel innerhalb von [Zeitraum] nach der
> Veranstaltung. Die abgeholten Dateien und den Nachweis Ihrer Zustimmung
> bewahren wir [Zeitraum / solange wir die Bilder verwenden] auf.
>
> **Ihre Rechte:** Auskunft, Berichtigung, Löschung, Einschränkung,
> Widerspruch und Datenübertragbarkeit sowie Beschwerde bei der
> Aufsichtsbehörde [Name]. Solange der Link gültig ist, können Sie Ihre
> Uploads selbst löschen; danach wenden Sie sich an [Kontakt].
