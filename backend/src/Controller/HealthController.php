<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\HealthStatus;
use App\Service\HealthChecker;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HealthController extends AbstractController
{
    #[Route('/api/health', name: 'api_health', methods: ['GET'])]
    #[OA\Tag(name: 'System')]
    #[OA\Response(response: 200, description: 'Application and database are available.', content: new Model(type: HealthStatus::class))]
    #[OA\Response(response: 503, description: 'The database is not reachable.', content: new Model(type: HealthStatus::class))]
    public function __invoke(HealthChecker $healthChecker): JsonResponse
    {
        $status = $healthChecker->check();

        return $this->json($status, $status->healthy ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE);
    }
}
