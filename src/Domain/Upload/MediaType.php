<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Upload;

/**
 * The media formats Fotokoha knows. The type is detected from the file
 * content, never taken from the name the uploader's device sent.
 */
enum MediaType: string
{
    case Jpeg = 'image/jpeg';
    case Png = 'image/png';
    case Heic = 'image/heic';
    case Heif = 'image/heif';
    case Webp = 'image/webp';
    case Gif = 'image/gif';
    case Mp4 = 'video/mp4';
    case Mov = 'video/quicktime';

    public function extension(): string
    {
        return match ($this) {
            self::Jpeg => 'jpg',
            self::Png => 'png',
            self::Heic => 'heic',
            self::Heif => 'heif',
            self::Webp => 'webp',
            self::Gif => 'gif',
            self::Mp4 => 'mp4',
            self::Mov => 'mov',
        };
    }

    public function isVideo(): bool
    {
        return self::Mp4 === $this || self::Mov === $this;
    }

    public function isImage(): bool
    {
        return !$this->isVideo();
    }
}
