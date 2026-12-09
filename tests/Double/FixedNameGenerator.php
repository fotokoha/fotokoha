<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Double;

use Fotokoha\Application\Port\NameGenerator;
use Fotokoha\Domain\Uploader\DisplayName;

final class FixedNameGenerator implements NameGenerator
{
    public function oneOffName(): DisplayName
    {
        return DisplayName::fromString('gast-blauer-specht');
    }
}
