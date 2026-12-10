<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Manifest;

use Fotokoha\Application\Port\ManifestWriter;
use Fotokoha\Domain\Event\Event;
use Fotokoha\Domain\Upload\UploadedFile;
use Fotokoha\Domain\Uploader\UploaderSession;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Writes what the admin finds next to the originals: a README.md per
 * uploader folder and, when attribution is wanted, an XMP sidecar per
 * file. The originals themselves are never touched.
 */
final readonly class FilesystemManifestWriter implements ManifestWriter
{
    private const README = 'README.md';
    private const SIDECAR_SUFFIX = '.xmp';

    public function __construct(
        private string $storageDir,
        private string $timezone,
        private TranslatorInterface $translator,
        private string $clubLocale = 'de',
    ) {
    }

    public function write(Event $event, UploaderSession $session, array $files): void
    {
        $folder = $this->storageDir.'/'.$event->folder()->value.'/'.$session->folder()->value;

        // The admin may have moved the whole folder away; do not bring it back.
        if (!is_dir($folder)) {
            return;
        }

        self::replace($folder.'/'.self::README, $this->readme($event, $session, $files));

        $sidecars = [];

        if ($session->attributionRequested()) {
            foreach ($files as $file) {
                $sidecars[] = $name = $file->storedName()->value().self::SIDECAR_SUFFIX;
                self::replace($folder.'/'.$name, $this->sidecar($event, $session));
            }
        }

        $existingSidecars = glob($folder.'/*'.self::SIDECAR_SUFFIX);

        foreach (false === $existingSidecars ? [] : $existingSidecars as $existing) {
            if (!\in_array(basename($existing), $sidecars, true)) {
                @unlink($existing);
            }
        }
    }

    /**
     * @param list<UploadedFile> $files
     */
    private function readme(Event $event, UploaderSession $session, array $files): string
    {
        $consent = $session->consent();
        $lines = [
            '# '.self::markdown($event->title()).' – '.self::markdown($session->displayName()->value),
            '',
            $this->text('manifest.note'),
            '',
            '- '.$this->text('manifest.event').': '.self::markdown($event->title()).' ('.$event->date()->format('d.m.Y').')',
            '- '.$this->text('manifest.uploader').': '.self::markdown($session->displayName()->value),
            '- '.$this->text('manifest.attribution').': '.$this->text($session->attributionRequested() ? 'manifest.yes' : 'manifest.no'),
            '- '.$this->text('manifest.consent_given').': '.$this->moment($consent->givenAt),
            '',
            '## '.$this->text('manifest.declaration', ['%version%' => $consent->declaration->version]),
            '',
        ];

        foreach (explode("\n", $consent->declaration->text) as $line) {
            $lines[] = rtrim('> '.self::markdown($line));
        }

        $lines[] = '';
        $lines[] = '## '.$this->text('manifest.files', ['%count%' => \count($files)]);
        $lines[] = '';

        if ([] === $files) {
            $lines[] = $this->text('manifest.no_files');
        } else {
            $lines[] = '| '.implode(' | ', array_map($this->text(...), [
                'manifest.column.file', 'manifest.column.original_name', 'manifest.column.bytes',
                'manifest.column.type', 'manifest.column.uploaded_at', 'manifest.column.sha256',
            ])).' |';
            $lines[] = '| --- | --- | ---: | --- | --- | --- |';

            foreach ($files as $file) {
                $lines[] = '| '.implode(' | ', [
                    self::markdown($file->storedName()->value()),
                    self::markdown($file->originalName()->value),
                    $file->size()->bytes,
                    $file->mediaType()->value,
                    $this->moment($file->uploadedAt()),
                    '`'.$file->hash()->value.'`',
                ]).' |';
            }
        }

        return implode("\n", $lines)."\n";
    }

    private function sidecar(Event $event, UploaderSession $session): string
    {
        $name = self::xml($session->displayName()->value);
        $rights = self::xml($this->text('manifest.rights_notice', [
            '%name%' => $session->displayName()->value,
            '%event%' => $event->title(),
            '%version%' => $session->consent()->declaration->version,
            '%at%' => $this->moment($session->consent()->givenAt),
        ]));

        return <<<XMP
            <?xpacket begin="\u{FEFF}" id="W5M0MpCehiHzreSzNTczkc9d"?>
            <x:xmpmeta xmlns:x="adobe:ns:meta/" x:xmptk="Fotokoha">
              <rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">
                <rdf:Description rdf:about=""
                    xmlns:dc="http://purl.org/dc/elements/1.1/"
                    xmlns:photoshop="http://ns.adobe.com/photoshop/1.0/">
                  <dc:creator>
                    <rdf:Seq>
                      <rdf:li>{$name}</rdf:li>
                    </rdf:Seq>
                  </dc:creator>
                  <dc:rights>
                    <rdf:Alt>
                      <rdf:li xml:lang="x-default">{$rights}</rdf:li>
                    </rdf:Alt>
                  </dc:rights>
                  <photoshop:Credit>{$name}</photoshop:Credit>
                </rdf:Description>
              </rdf:RDF>
            </x:xmpmeta>
            <?xpacket end="w"?>

            XMP;
    }

    /**
     * @param array<string, string|int> $parameters
     */
    private function text(string $key, array $parameters = []): string
    {
        // In the club's language, whatever the uploader's browser prefers.
        return $this->translator->trans($key, $parameters, null, $this->clubLocale);
    }

    private function moment(\DateTimeImmutable $moment): string
    {
        return $moment->setTimezone(new \DateTimeZone($this->timezone))->format('d.m.Y H:i:s T');
    }

    /**
     * Names come from uploaders: keep them from being read as Markdown
     * and from breaking table rows.
     */
    private static function markdown(string $text): string
    {
        $singleLine = preg_replace('/\s+/u', ' ', $text) ?? '';

        return preg_replace('/([\\\\`*_{}\[\]<>|#~])/', '\\\\$1', $singleLine) ?? '';
    }

    private static function xml(string $text): string
    {
        return htmlspecialchars($text, \ENT_XML1 | \ENT_QUOTES, 'UTF-8');
    }

    /**
     * Written beside the target and renamed, so an FTP client never
     * fetches a half-written file.
     */
    private static function replace(string $path, string $content): void
    {
        $temporary = $path.'.'.bin2hex(random_bytes(4)).'.tmp';

        if (false === @file_put_contents($temporary, $content) || !@rename($temporary, $path)) {
            @unlink($temporary);

            throw new \RuntimeException(\sprintf('Could not write "%s".', basename($path)));
        }
    }
}
