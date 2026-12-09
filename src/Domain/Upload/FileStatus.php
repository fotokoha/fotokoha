<?php

declare(strict_types=1);

namespace Fotokoha\Domain\Upload;

enum FileStatus: string
{
    case Stored = 'stored';
    case DeletedByUploader = 'deleted_by_uploader';
    case Collected = 'collected';
}
