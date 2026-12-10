<?php

declare(strict_types=1);

namespace App\UI\Api;

use App\Application\Request\Service\RequestStatisticsService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/admin/dashboard', name: 'api_dashboard_')]
#[IsGranted('ROLE_MANAGER')]
final class DashboardApiController extends AbstractController
{
    #[Route('/metrics', name: 'metrics', methods: ['GET'])]
    public function metrics(RequestStatisticsService $statistics): JsonResponse
    {
        return $this->json(['metrics' => $statistics->metrics()]);
    }
}
