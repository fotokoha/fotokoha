<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Controller\Admin;

use Fotokoha\Application\UseCase\Event\ListEventOverviewsHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DashboardController extends AbstractController
{
    #[Route('/admin', name: 'admin_dashboard', methods: ['GET'])]
    public function __invoke(ListEventOverviewsHandler $listOverviews): Response
    {
        return $this->render('admin/dashboard.html.twig', ['overviews' => $listOverviews()]);
    }
}
