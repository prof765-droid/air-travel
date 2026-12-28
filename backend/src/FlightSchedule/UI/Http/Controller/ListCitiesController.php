<?php

declare(strict_types=1);

namespace App\FlightSchedule\UI\Http\Controller;

use App\FlightSchedule\Application\ListCities\ListCitiesHandler;
use App\FlightSchedule\UI\Http\Response\CityResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/cities', name: 'list_cities', methods: ['GET'])]
final readonly class ListCitiesController
{
    public function __construct(private ListCitiesHandler $handler)
    {
    }

    public function __invoke(): JsonResponse
    {
        return new JsonResponse(array_map(CityResponse::fromCity(...), $this->handler->handle()));
    }
}
