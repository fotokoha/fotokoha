<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Twig;

use Fotokoha\Infrastructure\Http\Security\CspNonce;
use Twig\Attribute\AsTwigFunction;

final readonly class CspExtension
{
    public function __construct(private CspNonce $nonce)
    {
    }

    #[AsTwigFunction('csp_nonce')]
    public function nonce(): string
    {
        return $this->nonce->forCurrentRequest();
    }
}
