<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Shared;

/**
 * Reduces text to printable ASCII so it is safe in folder and file names on
 * any webspace and FTP client. Deliberately does not use iconv or intl
 * transliteration, whose results differ between servers.
 */
final class Transliteration
{
    private const REPLACEMENTS = [
        'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
        'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ẞ' => 'SS',
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'å' => 'a', 'ā' => 'a', 'æ' => 'ae',
        'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Å' => 'A', 'Ā' => 'A', 'Æ' => 'Ae',
        'ç' => 'c', 'č' => 'c', 'ć' => 'c', 'Ç' => 'C', 'Č' => 'C', 'Ć' => 'C',
        'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ē' => 'e', 'ě' => 'e', 'ę' => 'e',
        'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E', 'Ē' => 'E', 'Ě' => 'E', 'Ę' => 'E',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ī' => 'i', 'ı' => 'i',
        'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I', 'Ī' => 'I', 'İ' => 'I',
        'ñ' => 'n', 'ń' => 'n', 'ň' => 'n', 'Ñ' => 'N', 'Ń' => 'N', 'Ň' => 'N',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ø' => 'o', 'ō' => 'o', 'œ' => 'oe',
        'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ø' => 'O', 'Ō' => 'O', 'Œ' => 'Oe',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ū' => 'u', 'ů' => 'u',
        'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ū' => 'U', 'Ů' => 'U',
        'ý' => 'y', 'ÿ' => 'y', 'Ý' => 'Y',
        'š' => 's', 'ś' => 's', 'ş' => 's', 'Š' => 'S', 'Ś' => 'S', 'Ş' => 'S',
        'ž' => 'z', 'ź' => 'z', 'ż' => 'z', 'Ž' => 'Z', 'Ź' => 'Z', 'Ż' => 'Z',
        'ł' => 'l', 'Ł' => 'L', 'ř' => 'r', 'Ř' => 'R', 'ğ' => 'g', 'Ğ' => 'G',
        'ď' => 'd', 'Ď' => 'D', 'ť' => 't', 'Ť' => 'T', 'đ' => 'd', 'Đ' => 'D',
    ];

    public static function toAscii(string $text): string
    {
        $replaced = strtr($text, self::REPLACEMENTS);

        // Returns null for invalid UTF-8; such input yields an empty result.
        return preg_replace('/[^\x20-\x7E]/u', '', $replaced) ?? '';
    }
}
