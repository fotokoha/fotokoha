<?php

declare(strict_types=1);

namespace Fotokoha\Application\Port;

use Fotokoha\Domain\Uploader\DisplayName;

interface NameGenerator
{
    /**
     * A one-off name for uploaders who do not give one, e.g. "gast-blauer-specht".
     */
    public function oneOffName(): DisplayName;
}
