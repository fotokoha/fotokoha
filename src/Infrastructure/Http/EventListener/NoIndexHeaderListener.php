<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Nothing in Fotokoha belongs in a search engine: upload links are secrets
 * and the rest is the admin area.
 */
#[AsEventListener]
final readonly class NoIndexHeaderListener
{
    public function __invoke(ResponseEvent $event): void
    {
        $event->getResponse()->headers->set('X-Robots-Tag', 'noindex, nofollow');
    }
}
