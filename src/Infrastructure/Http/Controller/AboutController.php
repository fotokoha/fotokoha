<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * What the name means and where the project lives. Linked from the
 * footer of every page, for uploaders and admins alike.
 */
final class AboutController extends AbstractController
{
    public const PROJECT_URL = 'https://github.com/fotokoha/fotokoha';

    #[Route('/about', name: 'about', methods: ['GET'])]
    public function __invoke(): Response
    {
        return $this->render('about.html.twig', ['projectUrl' => self::PROJECT_URL]);
    }
}
